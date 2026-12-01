<?php

namespace Tests\Feature\Construction;

use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\DraftingJob;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Models\SurveyPlan;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Services\Construction\CompanyRoleProvisioningService;
use Database\Seeders\Construction\FoundationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SuperAdminPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceCheckInInvalidProjectFallbackFeatureTest extends TestCase
{
    use DatabaseTransactions;

    private function createCompanyWithMember(string $suffix, string $roleSlug = 'draft_person', bool $createProject = true): array
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(FoundationSeeder::class);

        $company = Company::create([
            'name' => "CheckIn Fix Co {$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => ['super_admin'],
            'name' => "SA {$suffix}",
            'email' => "sa-ci-{$suffix}-" . Str::lower(Str::random(5)) . '@example.com',
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
            'status' => 1,
        ]);

        app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($company->id);
        app(CompanyRoleProvisioningService::class)->syncAllSuperAdminAndAdminPermissions();

        $sysRole = Role::firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => Str::headline($roleSlug), 'status' => 1, 'is_default' => 1, 'created_by' => 1]
        );
        $cRole = ConstructionRole::where('company_id', $company->id)->where('slug', $roleSlug)->firstOrFail();

        $token = Str::lower(Str::random(6));
        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => "Member {$suffix} {$token}",
            'username' => "mem_{$suffix}_{$token}",
            'slug' => "mem-{$suffix}-{$token}",
            'email' => "mem-{$suffix}-{$token}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
            'status' => 1,
            'roles' => [$sysRole->id],
        ]);

        MemberRoleAssignment::create([
            'member_id' => $member->id,
            'role_id' => $cRole->id,
            'project_id' => null,
            'status' => 1,
        ]);

        $project = null;
        $draftingJob = null;

        if ($createProject) {
            $client = Client::create([
                'company_id' => $company->id,
                'client_code' => 'CL-' . Str::upper(Str::random(6)),
                'name' => "Client {$suffix}",
                'status' => 'active',
            ]);

            $project = Project::create([
                'company_id' => $company->id,
                'client_id' => $client->id,
                'project_code' => 'PRJ-' . Str::upper(Str::random(6)),
                'name' => "Valid Project {$suffix}",
                'slug' => 'valid-proj-' . Str::lower(Str::random(6)),
                'status' => 'active',
            ]);

            $task = Task::create([
                'project_id' => $project->id,
                'member_id' => $member->id,
                'task_code' => 'TSK-' . Str::upper(Str::random(4)),
                'title' => 'CAD Task',
                'status' => 'in_progress',
            ]);

            $plan = SurveyPlan::create([
                'project_id' => $project->id,
                'survey_code' => 'SP-' . Str::upper(Str::random(4)),
                'title' => 'Survey Plan',
                'status' => 1,
            ]);

            $visit = SurveyVisit::create([
                'project_id' => $project->id,
                'survey_plan_id' => $plan->id,
                'task_id' => $task->id,
                'member_id' => $member->id,
                'checked_in_by_member_id' => $member->id,
                'status' => 1,
            ]);

            $submission = SurveySubmission::create([
                'project_id' => $project->id,
                'survey_visit_id' => $visit->id,
                'submitted_by_member_id' => $member->id,
                'status' => SurveySubmission::STATUS_APPROVED,
            ]);

            $draftingJob = DraftingJob::create([
                'project_id' => $project->id,
                'survey_submission_id' => $submission->id,
                'assigned_to_member_id' => $member->id,
                'assigned_at' => now(),
                'status' => 'in_progress',
            ]);
        }

        return compact('company', 'superAdmin', 'member', 'cRole', 'project', 'draftingJob');
    }

    public function test_check_in_recovers_when_client_sends_nonexistent_project_id_and_invalid_execution_task_id(): void
    {
        $f = $this->createCompanyWithMember('A');
        Sanctum::actingAs($f['member'], ['*']);

        $response = $this->postJson('/api/attendance/check-in', [
            'project_id' => 999999,
            'execution_task_id' => 888888,
            'latitude' => 26.9833103,
            'longitude' => 75.7668447,
            'attendance_type' => 'present',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('attendance.project_id', $f['project']->id);
        $response->assertJsonPath('attendance.execution_task_id', null);

        $this->assertDatabaseHas('construction_attendance_records', [
            'member_id' => $f['member']->id,
            'project_id' => $f['project']->id,
            'execution_task_id' => null,
            'status' => 'submitted',
        ]);
    }

    public function test_check_in_skips_orphaned_and_deleted_project_id_in_member_role_assignment(): void
    {
        $f = $this->createCompanyWithMember('B');

        $deletedProject = Project::create([
            'company_id' => $f['company']->id,
            'client_id' => $f['project']->client_id,
            'project_code' => 'PRJ-DEL-' . Str::upper(Str::random(4)),
            'name' => 'Deleted Project',
            'slug' => 'deleted-proj-' . Str::lower(Str::random(5)),
            'status' => 'active',
        ]);

        MemberRoleAssignment::create([
            'member_id' => $f['member']->id,
            'role_id' => $f['cRole']->id,
            'project_id' => $deletedProject->id,
            'status' => 1,
        ]);
        $deletedProject->delete();

        // Also simulate a completely nonexistent orphaned project_id in role assignments
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            MemberRoleAssignment::create([
                'member_id' => $f['member']->id,
                'role_id' => $f['cRole']->id,
                'project_id' => 999998,
                'status' => 1,
            ]);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        Sanctum::actingAs($f['member'], ['*']);

        $response = $this->postJson('/api/member/attendance/check-in', [
            'latitude' => 26.9833103,
            'longitude' => 75.7668447,
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('attendance.project_id', $f['project']->id);
    }

    public function test_check_in_returns_clean_422_without_cross_company_leak_when_company_has_no_projects(): void
    {
        $companyWithProject = $this->createCompanyWithMember('C1', 'draft_person', true);
        $companyWithoutProject = $this->createCompanyWithMember('C2', 'draft_person', false);

        Sanctum::actingAs($companyWithoutProject['member'], ['*']);

        $response = $this->postJson('/api/attendance/check-in', [
            'project_id' => 1,
            'latitude' => 26.9833103,
            'longitude' => 75.7668447,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('error_code', 'NO_ACTIVE_PROJECT_FOR_CHECKIN');

        $this->assertDatabaseMissing('construction_attendance_records', [
            'member_id' => $companyWithoutProject['member']->id,
            'project_id' => $companyWithProject['project']->id,
        ]);
    }

    public function test_check_in_denies_explicit_foreign_company_project_id(): void
    {
        $companyA = $this->createCompanyWithMember('D1', 'draft_person', true);
        $companyB = $this->createCompanyWithMember('D2', 'draft_person', true);

        Sanctum::actingAs($companyA['member'], ['*']);

        $response = $this->postJson('/api/attendance/check-in', [
            'project_id' => $companyB['project']->id,
            'latitude' => 26.9833103,
            'longitude' => 75.7668447,
        ]);

        $response->assertStatus(403);
        $response->assertJsonPath('success', false);

        $this->assertDatabaseMissing('construction_attendance_records', [
            'member_id' => $companyA['member']->id,
            'project_id' => $companyB['project']->id,
        ]);
    }

    public function test_mobile_construction_attendance_check_in_recovers_from_stale_project_id(): void
    {
        $f = $this->createCompanyWithMember('E', 'project_admin', true);
        Sanctum::actingAs($f['member'], ['*']);

        $response = $this->postJson('/api/construction/mobile/construction/attendance/check-in', [
            'project_id' => 999997,
            'execution_task_id' => 777777,
            'check_in_latitude' => 26.9833103,
            'check_in_longitude' => 75.7668447,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('attendance.project_id', $f['project']->id);
        $response->assertJsonPath('attendance.execution_task_id', null);
    }
}
