<?php

namespace Tests\Feature\Performance;

use App\Models\ActionApprovalRequest;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuperAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InertiaAndEndpointOptimizationFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdminWithCompany(): array
    {
        $company = Company::create(['name' => 'PerfTest Co', 'status' => 'active']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Perf SuperAdmin',
            'email' => 'perf_sa@example.com',
            'phone' => '9812345670',
            'whatsapp_phone' => '9812345670',
            'password' => 'password',
            'status' => 1,
            'company_id' => $company->id,
            'is_project_owner' => 1,
        ]);

        return [$company, $sa];
    }

    public function test_guest_routes_short_circuit_auth_and_approval_queries_in_handle_inertia_requests(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->get('/login');
        $response->assertOk();

        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $heavyTables = array_filter($queries, function (string $sql): bool {
            $lower = strtolower($sql);
            return str_contains($lower, 'action_approval_requests')
                || str_contains($lower, 'construction_drawing_approvals')
                || str_contains($lower, 'construction_permissions')
                || str_contains($lower, 'construction_roles');
        });

        $this->assertCount(0, $heavyTables, 'Guest Inertia requests must skip auth/permission/approval queries: ' . json_encode($heavyTables));
    }

    public function test_delete_approval_map_only_tracks_pending_requests_and_invalidates_on_save(): void
    {
        Cache::flush();
        [$company, $sa] = $this->createSuperAdminWithCompany();
        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'Perf Proj',
            'status' => 'active',
            'slug' => 'perf-proj-' . Str::random(4),
            'project_code' => 'PRJ-P-' . rand(100, 999),
        ]);

        // Rejected historical request should NOT be kept in global middleware active map
        ActionApprovalRequest::create([
            'uuid' => (string) Str::uuid(),
            'action' => 'delete',
            'resource_type' => 'project',
            'resource_id' => (string) $project->id,
            'resource_name' => 'Old Rejected Project',
            'requester_id' => (string) $sa->id,
            'requester_type' => SuperAdmin::class,
            'requester_name' => $sa->name,
            'requester_email' => $sa->email,
            'status' => ActionApprovalRequest::STATUS_REJECTED,
        ]);

        $res1 = $this->actingAs($sa, 'superadmin')->get(route('super.construction.dashboard'));
        $res1->assertOk();
        $initialMap = $res1->viewData('page')['props']['delete_approval_requests'] ?? [];
        $this->assertArrayNotHasKey('project_' . $project->id, $initialMap);

        // Create a pending approval request afterwards -> cache must invalidate automatically via observer
        ActionApprovalRequest::create([
            'uuid' => (string) Str::uuid(),
            'action' => 'delete',
            'resource_type' => 'project',
            'resource_id' => (string) ($project->id + 99),
            'resource_name' => 'Pending Delete Project',
            'requester_id' => (string) $sa->id,
            'requester_type' => SuperAdmin::class,
            'requester_name' => $sa->name,
            'requester_email' => $sa->email,
            'status' => ActionApprovalRequest::STATUS_PENDING,
        ]);

        $res2 = $this->actingAs($sa, 'superadmin')->get(route('super.construction.dashboard'));
        $res2->assertOk();
        $shared = $res2->viewData('page')['props']['delete_approval_requests'] ?? [];
        $expectedKey = 'project_' . ($project->id + 99);
        $this->assertArrayHasKey($expectedKey, $shared, 'Pending delete approval must appear immediately after commit');
        $this->assertSame(ActionApprovalRequest::STATUS_PENDING, $shared[$expectedKey]['status']);
    }

    public function test_roles_list_get_does_not_repeat_first_or_create_writes_when_already_synced(): void
    {
        [$company, $sa] = $this->createSuperAdminWithCompany();

        $cRole = ConstructionRole::firstOrCreate(
            ['slug' => 'surveyor', 'company_id' => null],
            ['name' => 'Surveyor', 'status' => 'active', 'is_system_role' => true]
        );
        Role::firstOrCreate(
            ['slug' => 'surveyor'],
            ['name' => 'Surveyor', 'status' => 1, 'is_default' => 1, 'super_admin_id' => null, 'created_by' => 1]
        );
        Permission::firstOrCreate(['slug' => 'role.view'], ['name' => 'View Roles', 'module' => 'role']);

        // Warm once
        $this->actingAs($sa, 'superadmin')->get(route('super.role.list'))->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($sa, 'superadmin')->get(route('super.role.list'))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $writeQueries = array_filter($queries, function ($q) {
            $sql = strtolower(ltrim((string) ($q['query'] ?? '')));
            return str_starts_with($sql, 'insert') || str_starts_with($sql, 'update') || str_starts_with($sql, 'delete');
        });

        $this->assertCount(0, $writeQueries, 'GET /super/role/list must not execute DB writes once roles are synced.');
    }

    public function test_admin_dashboard_stats_api_consolidates_queries_and_invalidates_on_project_create(): void
    {
        Cache::flush();
        $baseTotalProjects = Project::count();
        $baseCompletedProjects = Project::where('status', 'completed')->count();
        [$company, $sa] = $this->createSuperAdminWithCompany();
        Project::create([
            'company_id' => $company->id,
            'name' => 'Initial Proj',
            'status' => 'active',
            'slug' => 'init-proj-' . Str::random(4),
            'project_code' => 'PRJ-IN-' . rand(100, 999),
        ]);

        $this->actingAs($sa, 'superadmin');
        \Laravel\Sanctum\Sanctum::actingAs($sa);
        $res1 = $this->getJson('/api/admin/dashboard');
        $res1->assertOk();
        $this->assertSame($baseTotalProjects + 1, (int) $res1->json('stats.total_projects'));

        // Warmed steady-state call must hit dashboard stats cache without repeating count(*) aggregation
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resCached = $this->getJson('/api/admin/dashboard');
        $cachedQueries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $resCached->assertOk();
        $projectCountQueries = array_filter($cachedQueries, fn (string $q): bool => str_contains(strtolower($q), 'count(*)') && str_contains(strtolower($q), 'construction_projects'));
        $this->assertCount(0, $projectCountQueries, 'Cached /api/admin/dashboard should not repeat construction_projects COUNT(*) queries');

        // Creating a second project must invalidate dashboard stats cache immediately
        Project::create([
            'company_id' => $company->id,
            'name' => 'Second Proj',
            'status' => 'completed',
            'slug' => 'sec-proj-' . Str::random(4),
            'project_code' => 'PRJ-SC-' . rand(100, 999),
        ]);

        $res2 = $this->getJson('/api/admin/dashboard');
        $res2->assertOk();
        $this->assertSame($baseTotalProjects + 2, (int) $res2->json('stats.total_projects'));
        $this->assertSame($baseCompletedProjects + 1, (int) $res2->json('stats.completed_projects'));
    }

    public function test_construction_vehicles_and_equipment_get_routes_perform_zero_db_writes(): void
    {
        [$company, $sa] = $this->createSuperAdminWithCompany();
        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'Fleet Read Proj',
            'status' => 'active',
            'slug' => 'fleet-read-' . Str::random(4),
            'project_code' => 'PRJ-FR-' . rand(100, 999),
        ]);

        // Ensure routes execute no UPDATE/INSERT/DELETE (e.g. expirePastAssignments / mirror writes)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($sa, 'superadmin')->get(route('super.construction.vehicles.index'))->assertOk();
        $this->actingAs($sa, 'superadmin')->get(route('super.construction.equipment.index'))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $writeQueries = array_filter($queries, function ($q) {
            $sql = strtolower(ltrim((string) ($q['query'] ?? '')));
            return str_starts_with($sql, 'insert') || str_starts_with($sql, 'update') || str_starts_with($sql, 'delete');
        });

        $this->assertCount(0, $writeQueries, 'Vehicles & Equipment GET index routes must execute zero DB writes: ' . json_encode(array_column($writeQueries, 'query')));
    }
}
