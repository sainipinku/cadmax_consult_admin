<?php

namespace Tests\Unit\Performance;

use App\Http\Controllers\Concerns\ResolvesProjectDynamicTasks;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\ExecutionTask;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Models\SurveyPlan;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ModelSerializationOptimizationUnitTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_serialization_uses_reference_cache_and_memoization_without_repeating_lookup_queries(): void
    {
        $company = Company::create(['name' => 'Speed Co', 'status' => 'active']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'SA Speed',
            'email' => 'sa_speed@example.com',
            'phone' => '9876543210',
            'whatsapp_phone' => '9876543210',
            'password' => 'password',
            'status' => 1,
            'company_id' => $company->id,
        ]);

        $dept = Department::create(['name' => 'Survey Dept', 'slug' => 'survey-dept', 'status' => 1, 'created_by' => $sa->id]);
        $desig = Designation::create(['name' => 'Senior Surveyor', 'slug' => 'senior-surveyor', 'department_id' => $dept->id, 'status' => 1, 'created_by' => $sa->id]);
        $sysRole = Role::firstOrCreate(['slug' => 'surveyor'], ['name' => 'Surveyor', 'status' => 1, 'is_default' => 1, 'created_by' => 1]);
        $cRole = ConstructionRole::create([
            'company_id' => null,
            'name' => 'Surveyor',
            'slug' => 'surveyor',
            'status' => 'active',
            'is_system_role' => true,
        ]);

        $members = collect();
        for ($i = 1; $i <= 5; $i++) {
            $m = Member::create([
                'uuid' => (string) Str::uuid(),
                'name' => "Speed Member {$i}",
                'username' => "speed_member_{$i}_" . Str::random(4),
                'slug' => "speed-member-{$i}-" . Str::random(4),
                'email' => "speed_m_{$i}@example.com",
                'phone' => '987650000' . $i,
                'password' => 'password',
                'status' => 1,
                'created_by' => $sa->id,
                'departments' => [$dept->id],
                'designation' => [$desig->id],
                'roles' => [$sysRole->id],
            ]);
            Employee::create([
                'uuid' => (string) Str::uuid(),
                'member_id' => $m->id,
                'employee_id' => 'EMP-00' . $i,
            ]);
            MemberRoleAssignment::create([
                'member_id' => $m->id,
                'role_id' => $cRole->id,
                'status' => 1,
            ]);
            $members->push($m);
        }

        // Eager load employee + roleAssignments just as optimized controllers do
        $loaded = Member::with(['employee', 'roleAssignments.role'])
            ->whereIn('id', $members->pluck('id'))
            ->get();

        // Warm reference dictionary cache first, then measure steady-state serialization cost
        $loaded->first()->toArray();

        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach ($loaded as $m) {
            $arr = $m->toArray();
            $this->assertArrayHasKey('role_badges', $arr);
            $this->assertArrayHasKey('department_names', $arr);
            $this->assertArrayHasKey('designation_names', $arr);
            $this->assertArrayHasKey('employee_code', $arr);
            // Access twice to prove instance memoization
            $m->toArray();
        }

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Steady-state re-serialization of 5 loaded members must trigger 0 extra DB queries
        $this->assertCount(0, $queries, 'Loaded Member serialization must not re-query DB tables: ' . json_encode(array_column($queries, 'query')));
    }

    public function test_member_role_cache_invalidates_immediately_when_role_assignment_is_created(): void
    {
        $driverCRole = ConstructionRole::firstOrCreate(
            ['slug' => 'vehicle_driver'],
            ['name' => 'Vehicle Driver', 'status' => 'active', 'is_system_role' => true]
        );
        Role::firstOrCreate(['slug' => 'member'], ['id' => 1, 'name' => 'Member', 'status' => 1, 'is_default' => 1, 'created_by' => 1]);

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Cache Inval Driver',
            'username' => 'cache_inval_' . Str::random(5),
            'slug' => 'cache-inval-' . Str::random(5),
            'email' => 'cache_inval_' . Str::random(5) . '@example.com',
            'phone' => '9811122233',
            'password' => 'password',
            'status' => 1,
            'roles' => ['member'],
            'created_by' => 1,
        ]);

        // Populate instance memoization before assigning driver role
        $this->assertFalse($member->isDriver());
        $this->assertNotContains('vehicle_driver', $member->assigned_roles);

        MemberRoleAssignment::create([
            'member_id' => $member->id,
            'role_id' => $driverCRole->id,
            'status' => 1,
        ]);

        $this->assertTrue($member->isDriver(), 'Observer must clear cached role state on same instance immediately');
        $this->assertContains('vehicle_driver', $member->assigned_roles);
    }

    public function test_task_creator_uses_preloaded_morph_relation_without_n_plus_1_queries(): void
    {
        $company = Company::create(['name' => 'Task Morph Co', 'status' => 'active']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Task SA',
            'email' => 'task_sa@example.com',
            'phone' => '9800011122',
            'whatsapp_phone' => '9800011122',
            'password' => 'password',
            'status' => 1,
            'company_id' => $company->id,
        ]);
        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'Task Morph Project',
            'status' => 'active',
            'slug' => 'task-morph-' . Str::random(4),
            'project_code' => 'PRJ-TM-' . rand(100, 999),
        ]);

        for ($i = 1; $i <= 4; $i++) {
            Task::create([
                'project_id' => $project->id,
                'title' => "Morph Task {$i}",
                'status' => 'pending',
                'created_by_type' => SuperAdmin::class,
                'created_by_id' => $sa->id,
            ]);
        }

        $tasks = Task::with('createdByMorph')->where('project_id', $project->id)->get();

        DB::flushQueryLog();
        DB::enableQueryLog();
        foreach ($tasks as $task) {
            $creator = $task->creator;
            $this->assertNotNull($creator);
            $this->assertSame('Task SA', $creator->name);
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'Task::creator must reuse preloaded createdByMorph relation without firing N+1 queries.');
    }

    public function test_survey_submission_preload_eliminates_per_row_checklist_queries(): void
    {
        $company = Company::create(['name' => 'Sub Preload Co', 'status' => 'active']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Sub SA',
            'email' => 'sub_sa@example.com',
            'phone' => '9800033344',
            'whatsapp_phone' => '9800033344',
            'password' => 'password',
            'status' => 1,
            'company_id' => $company->id,
        ]);
        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Reviewer Member',
            'username' => 'rev_m_' . Str::random(4),
            'slug' => 'rev-m-' . Str::random(4),
            'email' => 'rev_m@example.com',
            'phone' => '9800055566',
            'password' => 'password',
            'status' => 1,
            'created_by' => $sa->id,
        ]);
        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'Sub Preload Proj',
            'status' => 'active',
            'slug' => 'sub-proj-' . Str::random(4),
            'project_code' => 'PRJ-SP-' . rand(100, 999),
        ]);
        $plan = SurveyPlan::create([
            'project_id' => $project->id,
            'title' => 'Survey Plan 1',
            'survey_code' => 'SP-001',
            'status' => SurveyPlan::STATUS_PLANNED,
        ]);

        for ($i = 1; $i <= 3; $i++) {
            $execTask = ExecutionTask::create([
                'project_id' => $project->id,
                'title' => "Exec Task {$i}",
                'task_code' => "ET-00{$i}",
                'status' => 'planned',
            ]);
            TaskChecklist::create([
                'execution_task_id' => $execTask->id,
                'item_title' => "Checklist {$i}",
                'day_number' => 1,
                'is_completed' => true,
                'status' => 'completed',
            ]);
            $visit = SurveyVisit::create([
                'project_id' => $project->id,
                'survey_plan_id' => $plan->id,
                'task_id' => $execTask->id,
                'checked_in_by_member_id' => $member->id,
                'visit_date' => now()->toDateString(),
            ]);
            SurveySubmission::create([
                'project_id' => $project->id,
                'survey_visit_id' => $visit->id,
                'submitted_by_member_id' => $member->id,
                'reviewed_by_member_id' => $member->id,
                'status' => SurveySubmission::STATUS_APPROVED,
            ]);
        }

        $submissions = SurveySubmission::with(['surveyVisit', 'reviewedBy:id,name'])
            ->where('project_id', $project->id)
            ->get();
        SurveySubmission::preloadSubmissionChecklists($submissions);

        DB::flushQueryLog();
        DB::enableQueryLog();
        foreach ($submissions as $sub) {
            $details = $sub->submission_details;
            $this->assertSame(1, $details['checklist_total_count']);
            $this->assertSame('Reviewer Member', $details['reviewed_by']);
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'SurveySubmission::submission_details triggered unexpected queries: ' . json_encode(array_column($queries, 'query')));
    }

    public function test_vehicle_image_serialization_with_eager_images_fires_zero_extra_queries(): void
    {
        $company = Company::create(['name' => 'Fleet Speed Co', 'status' => 'active']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Fleet SA',
            'email' => 'fleet_sa@example.com',
            'phone' => '9800077788',
            'whatsapp_phone' => '9800077788',
            'password' => 'password',
            'status' => 1,
            'company_id' => $company->id,
        ]);

        for ($i = 1; $i <= 3; $i++) {
            $v = Vehicle::create([
                'vehicle_name' => "Truck {$i}",
                'vehicle_number' => "RJ14AB000{$i}",
                'vehicle_type' => 'Truck',
                'status' => 0,
                'created_by' => $sa->id,
                'company_id' => $company->id,
            ]);
            VehicleImage::create([
                'vehicle_id' => $v->id,
                'image_path' => "vehicles/truck_{$i}.jpg",
                'sort_order' => 1,
            ]);
        }

        $vehicles = Vehicle::with('images')->where('company_id', $company->id)->get();

        DB::flushQueryLog();
        DB::enableQueryLog();
        foreach ($vehicles as $vehicle) {
            $arr = $vehicle->toArray();
            $this->assertStringContainsString('vehicles/truck_', $arr['vehicle_image_url']);
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries);
    }

    public function test_dynamic_task_resolution_performs_zero_database_writes_during_read(): void
    {
        $company = Company::create(['name' => 'DynTask Co', 'status' => 'active']);
        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'DynTask Proj',
            'status' => 'active',
            'slug' => 'dyntask-' . Str::random(4),
            'project_code' => 'PRJ-DT-' . rand(100, 999),
        ]);
        Task::create([
            'project_id' => $project->id,
            'task_code' => 'TSK-DT-1',
            'title' => 'Unified Unmirrored Task',
            'status' => 'planned',
            'priority' => 'high',
        ]);

        $resolver = new class {
            use ResolvesProjectDynamicTasks;
        };

        DB::flushQueryLog();
        DB::enableQueryLog();
        $tasks = $resolver->getDynamicTasksForProjects([$project->id]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertTrue($tasks->contains(fn ($t) => ($t['title'] ?? '') === 'Unified Unmirrored Task'));

        $writeQueries = array_filter($queries, function ($q) {
            $sql = strtolower(ltrim((string) ($q['query'] ?? '')));
            return str_starts_with($sql, 'insert') || str_starts_with($sql, 'update') || str_starts_with($sql, 'delete');
        });
        $this->assertCount(0, $writeQueries, 'GET getDynamicTasksForProjects must not perform DB writes: ' . json_encode(array_column($writeQueries, 'query')));
    }

    public function test_composite_performance_indexes_migration_exists(): void
    {
        $files = glob(database_path('migrations/*_add_performance_composite_indexes.php'));
        $this->assertNotEmpty($files, 'Composite performance index migration file must exist');

        $content = file_get_contents($files[0]);
        $this->assertStringContainsString('cptm_member_status_proj_idx', $content);
        $this->assertStringContainsString('cmra_member_status_proj_idx', $content);
        $this->assertStringContainsString('cp_company_stage_del_idx', $content);
        $this->assertStringContainsString('cal_project_created_idx', $content);
        $this->assertStringContainsString('car_member_att_date_idx', $content);
    }
}
