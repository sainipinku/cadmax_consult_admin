<?php

namespace Tests\Unit\Construction;

use App\Http\Controllers\Admin\Construction\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Member\CheckInOutController;
use App\Http\Controllers\Member\Construction\AttendanceController as MemberAttendanceController;
use App\Http\Controllers\SuperAdmin\Construction\AttendanceController as SuperAttendanceController;
use App\Models\AttendanceRecord;
use App\Models\CheckInOut;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Employee;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use App\Support\IstTime;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceLogsFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);

        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $schema = Schema::connection('sqlite');

        $schema->create('construction_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('status')->default('active');
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('super_admins', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->tinyInteger('is_project_owner')->default(0);
            $table->json('roles')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('username')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        $schema->create('roles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->string('slug')->unique();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->boolean('is_default')->default(0);
            $table->unsignedBigInteger('super_admin_id')->nullable();
            $table->unsignedBigInteger('created_by')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('company_name')->nullable();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->integer('status')->default(1);
            $table->json('roles')->nullable();
            $table->string('slug')->nullable();
            $table->json('departments')->nullable();
            $table->json('designation')->nullable();
            $table->string('image')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('employees', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('member_id');
            $table->string('employee_id')->nullable();
            $table->string('department')->nullable();
            $table->string('designation')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->string('status')->default('active');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_system_role')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('module')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->string('surface')->default('both');
            $table->timestamps();
            $table->unique(['role_id', 'permission_id']);
        });

        $schema->create('construction_member_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        $schema->create('construction_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('project_code')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('active');
            $table->string('current_stage')->default('budget_pending');
            $table->string('client_review_status')->default('pending');
            $table->boolean('is_locked')->default(false);
            $table->unsignedInteger('revision_iteration_count')->default(0);
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_project_team_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('assignment_scope')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        $schema->create('construction_execution_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('supervisor_member_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_execution_task_assignees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->timestamps();
        });

        $schema->create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->timestamps();
        });

        $schema->create('tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->unsignedBigInteger('assigned_supervisor_member_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_survey_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_survey_plan_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('survey_plan_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_drafting_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to_member_id')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_drawing_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('assigned_to_type')->nullable();
            $table->unsignedBigInteger('assigned_to_id')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_vehicle_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('driver_member_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        $schema->create('construction_equipment_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to_member_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        $schema->create('construction_attendance_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('execution_task_id')->nullable();
            $table->unsignedBigInteger('member_id');
            $table->date('attendance_date');
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();
            $table->decimal('gps_accuracy_meters', 10, 2)->nullable();
            $table->string('attendance_type')->default('present');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('reviewed_by_member_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        $schema->create('check_in_outs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->date('date');
            $table->timestamp('check_in')->nullable();
            $table->timestamp('check_out')->nullable();
            $table->string('check_in_ip', 45)->nullable();
            $table->string('check_out_ip', 45)->nullable();
            $table->text('check_in_notes')->nullable();
            $table->text('check_out_notes')->nullable();
            $table->integer('total_minutes')->nullable();
            $table->string('role')->nullable();
            $table->timestamps();
        });

        ReferenceCatalogCache::forgetSystemRoles();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
    }

    private function extractProps($inertiaResponse): array
    {
        $ref = new \ReflectionProperty($inertiaResponse, 'props');
        $ref->setAccessible(true);

        return $ref->getValue($inertiaResponse);
    }

    private function extractComponent($inertiaResponse): string
    {
        $ref = new \ReflectionProperty($inertiaResponse, 'component');
        $ref->setAccessible(true);

        return $ref->getValue($inertiaResponse);
    }

    private function seedPermission(string $slug): Permission
    {
        return Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'module' => 'Attendance & HR']
        );
    }

    private function seedRoleWithPermissions(string $slug, string $name, ?int $companyId, array $permissionSlugs): ConstructionRole
    {
        $role = ConstructionRole::create([
            'company_id' => $companyId,
            'name' => $name,
            'slug' => $slug,
            'status' => 'active',
            'is_system' => true,
        ]);

        foreach ($permissionSlugs as $permSlug) {
            $perm = $this->seedPermission($permSlug);
            DB::table('construction_role_permissions')->insert([
                'role_id' => $role->id,
                'permission_id' => $perm->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();

        return $role;
    }

    public function test_product_super_admin_sees_all_companies_submitted_pending_and_searches_by_phone_and_employee_code(): void
    {
        $goRun = Company::create(['name' => 'GoRun', 'status' => 'active']);
        $buildCorp = Company::create(['name' => 'BuildCorp', 'status' => 'active']);

        $owner = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => null,
            'roles' => ['super_admin'],
            'name' => 'Super Admin',
            'email' => 'superadmin@gmail.com',
            'password' => Hash::make('secret'),
            'status' => 1,
        ]);
        $owner->forceFill(['is_project_owner' => 1])->save();

        $goRunSa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $goRun->id,
            'roles' => ['super_admin'],
            'name' => 'GoRun',
            'email' => 'gorun@gmail.com',
            'password' => Hash::make('secret'),
            'status' => 1,
        ]);

        $buildCorpSa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $buildCorp->id,
            'roles' => ['super_admin'],
            'name' => 'BuildCorp',
            'email' => 'buildcorp@gmail.com',
            'password' => Hash::make('secret'),
            'status' => 1,
        ]);

        $prj1 = Project::create(['company_id' => $goRun->id, 'name' => 'home construction', 'project_code' => 'PRJ-00013', 'status' => 'active']);
        $prj2 = Project::create(['company_id' => $buildCorp->id, 'name' => 'tower block', 'project_code' => 'PRJ-00020', 'status' => 'active']);

        $ram = Member::create([
            'created_by' => $goRunSa->id,
            'company_name' => 'GoRun',
            'name' => 'Ram ji',
            'email' => 'ram@gorun.test',
            'phone' => '9876543211',
            'password' => Hash::make('secret'),
            'status' => 1,
            'roles' => [1],
        ]);
        Employee::create(['uuid' => (string) Str::uuid(), 'member_id' => $ram->id, 'employee_id' => 'EMP-003542']);

        $amit = Member::create([
            'created_by' => $buildCorpSa->id,
            'company_name' => 'BuildCorp',
            'name' => 'Amit Verma',
            'email' => 'amit@buildcorp.test',
            'phone' => '9123456789',
            'password' => Hash::make('secret'),
            'status' => 1,
            'roles' => [1],
        ]);
        Employee::create(['uuid' => (string) Str::uuid(), 'member_id' => $amit->id, 'employee_id' => 'EMP-009999']);

        // Mobile check-in saved with status 'submitted'
        $submittedRec = AttendanceRecord::create([
            'project_id' => $prj1->id,
            'member_id' => $ram->id,
            'attendance_date' => '2026-12-19',
            'check_in_at' => Carbon::parse('2026-12-19 09:30:00', 'UTC'),
            'check_out_at' => Carbon::parse('2026-12-19 15:28:00', 'UTC'),
            'status' => 'submitted',
        ]);

        AttendanceRecord::create([
            'project_id' => $prj2->id,
            'member_id' => $amit->id,
            'attendance_date' => IstTime::today(),
            'check_in_at' => Carbon::now('UTC')->subHours(2),
            'status' => 'pending',
        ]);

        Auth::guard('superadmin')->setUser($owner);
        $ctrl = app(SuperAttendanceController::class);

        $allResp = $ctrl->index(Request::create('/super/construction/attendance', 'GET'));
        $props = $this->extractProps($allResp);

        $this->assertTrue($props['isProjectOwner']);
        $this->assertSame('super', $props['variant']);
        $this->assertCount(2, $props['projects']);
        $this->assertCount(2, $props['attendanceRecords']);
        $this->assertSame(2, $props['kpis']['pendingApproval']);
        $this->assertSame(1, $props['kpis']['presentToday']);
        $this->assertSame('pending', collect($props['attendanceRecords'])->firstWhere('id', $submittedRec->id)['status']);

        // Pending filter includes both 'submitted' and 'pending'
        $pendingProps = $this->extractProps($ctrl->index(Request::create('/super/construction/attendance', 'GET', ['status' => 'pending'])));
        $this->assertCount(2, $pendingProps['attendanceRecords']);

        // Search by phone (must NOT fail on missing 'mobile' column)
        $phoneProps = $this->extractProps($ctrl->index(Request::create('/super/construction/attendance', 'GET', ['search' => '9876543211'])));
        $this->assertCount(1, $phoneProps['attendanceRecords']);
        $this->assertSame('Ram ji', $phoneProps['attendanceRecords'][0]['employee']['name']);

        // Search by employee code EMP-003542
        $empCodeProps = $this->extractProps($ctrl->index(Request::create('/super/construction/attendance', 'GET', ['search' => 'EMP-003542'])));
        $this->assertCount(1, $empCodeProps['attendanceRecords']);
        $this->assertSame('Ram ji', $empCodeProps['attendanceRecords'][0]['employee']['name']);

        // Company filter scopes to GoRun
        $companyProps = $this->extractProps($ctrl->index(Request::create('/super/construction/attendance', 'GET', ['company_id' => $goRun->id])));
        $this->assertCount(1, $companyProps['projects']);
        $this->assertCount(1, $companyProps['attendanceRecords']);
        $this->assertSame('GoRun', $companyProps['attendanceRecords'][0]['company_name']);

        // Product owner can view details and review GoRun record
        $showResp = $ctrl->show($submittedRec, Request::create("/super/construction/attendance/{$submittedRec->id}", 'GET'));
        $this->assertSame(200, $showResp->getStatusCode());
        $this->assertSame('pending', $showResp->getData(true)['data']['status']);
    }

    public function test_company_super_admin_and_senior_survey_men_are_isolated_and_admin_variant_is_set(): void
    {
        $goRun = Company::create(['name' => 'GoRun', 'status' => 'active']);
        $buildCorp = Company::create(['name' => 'BuildCorp', 'status' => 'active']);

        // Root product owner occupies ID 1 in production
        SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => null,
            'roles' => ['super_admin'],
            'name' => 'Super Admin',
            'email' => 'superadmin@gmail.com',
            'password' => Hash::make('secret'),
            'status' => 1,
        ])->forceFill(['is_project_owner' => 1])->save();

        $goRunSa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $goRun->id,
            'roles' => ['super_admin'],
            'name' => 'GoRun',
            'email' => 'gorun@gmail.com',
            'password' => Hash::make('secret'),
            'status' => 1,
        ]);

        $buildCorpSa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $buildCorp->id,
            'roles' => ['super_admin'],
            'name' => 'BuildCorp',
            'email' => 'buildcorp@gmail.com',
            'password' => Hash::make('secret'),
            'status' => 1,
        ]);

        $goRunPrj1 = Project::create(['company_id' => $goRun->id, 'name' => 'GoRun A', 'project_code' => 'PRJ-A', 'status' => 'active']);
        $goRunPrj2 = Project::create(['company_id' => $goRun->id, 'name' => 'GoRun B', 'project_code' => 'PRJ-B', 'status' => 'active']);
        $otherPrj = Project::create(['company_id' => $buildCorp->id, 'name' => 'Other', 'project_code' => 'PRJ-O', 'status' => 'active']);

        $seniorRole = $this->seedRoleWithPermissions('senior_survey_men', 'Senior Survey Men', $goRun->id, [
            'attendance.view', 'attendance.details', 'attendance.review', 'attendance.export', 'attendance.manage',
        ]);

        $ajay = Member::create([
            'created_by' => $goRunSa->id, 'company_name' => 'GoRun', 'name' => 'Ajay Saini',
            'email' => 'ajay@gmail.com', 'password' => Hash::make('secret'), 'status' => 1, 'roles' => [1],
        ]);
        $vikas = Member::create([
            'created_by' => $goRunSa->id, 'company_name' => 'GoRun', 'name' => 'vikas saini',
            'email' => 'vikas@gmail.com', 'password' => Hash::make('secret'), 'status' => 1, 'roles' => [1],
        ]);
        $worker = Member::create([
            'created_by' => $goRunSa->id, 'company_name' => 'GoRun', 'name' => 'Field Worker',
            'email' => 'worker@gmail.com', 'password' => Hash::make('secret'), 'status' => 1, 'roles' => [1],
        ]);
        $otherWorker = Member::create([
            'created_by' => $buildCorpSa->id, 'company_name' => 'BuildCorp', 'name' => 'Other Worker',
            'email' => 'other@buildcorp.test', 'password' => Hash::make('secret'), 'status' => 1, 'roles' => [1],
        ]);

        MemberRoleAssignment::create(['member_id' => $ajay->id, 'role_id' => $seniorRole->id, 'project_id' => null, 'status' => 1]);
        MemberRoleAssignment::create(['member_id' => $vikas->id, 'role_id' => $seniorRole->id, 'project_id' => null, 'status' => 1]);

        // Only GoRun A is assigned to Ajay (2 Senior Survey Men in company => project-scoped!)
        ProjectTeamMember::create(['project_id' => $goRunPrj1->id, 'member_id' => $ajay->id, 'role_id' => $seniorRole->id, 'assignment_scope' => 'senior_survey_men', 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $goRunPrj2->id, 'member_id' => $vikas->id, 'role_id' => $seniorRole->id, 'assignment_scope' => 'senior_survey_men', 'status' => 'active']);

        AttendanceRecord::create(['project_id' => $goRunPrj1->id, 'member_id' => $worker->id, 'attendance_date' => '2026-12-19', 'check_in_at' => Carbon::now(), 'status' => 'pending']);
        AttendanceRecord::create(['project_id' => $goRunPrj2->id, 'member_id' => $worker->id, 'attendance_date' => '2026-12-19', 'check_in_at' => Carbon::now(), 'status' => 'pending']);
        AttendanceRecord::create(['project_id' => $otherPrj->id, 'member_id' => $otherWorker->id, 'attendance_date' => '2026-12-19', 'check_in_at' => Carbon::now(), 'status' => 'pending']);

        // GoRun Super Admin sees both GoRun projects, NOT BuildCorp
        Auth::guard('superadmin')->setUser($goRunSa);
        $saProps = $this->extractProps(app(SuperAttendanceController::class)->index(Request::create('/super/construction/attendance', 'GET')));
        $this->assertFalse($saProps['isProjectOwner']);
        $this->assertCount(2, $saProps['attendanceRecords']);

        // Ajay Saini on /admin/construction/attendance gets variant 'admin' & only assigned GoRun A
        Auth::guard('superadmin')->logout();
        Auth::guard('admin')->setUser($ajay);
        session(['active_role' => 'senior_survey_men']);

        $adminResp = app(AdminAttendanceController::class)->index(Request::create('/admin/construction/attendance', 'GET'));
        $adminProps = $this->extractProps($adminResp);
        $this->assertSame('Admin/Construction/Attendance/Index', $this->extractComponent($adminResp));
        $this->assertSame('admin', $adminProps['variant']);
        $this->assertCount(1, $adminProps['attendanceRecords']);
        $this->assertSame($goRunPrj1->id, $adminProps['attendanceRecords'][0]['project_id']);
    }

    public function test_member_account_sees_company_logs_and_surveyor_sees_only_own_logs_without_review(): void
    {
        $company = Company::create(['name' => 'GoRun', 'status' => 'active']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => ['super_admin'],
            'name' => 'GoRun',
            'email' => 'gorun@gmail.com',
            'password' => Hash::make('secret'),
            'status' => 1,
        ]);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Site 1', 'project_code' => 'PRJ-01', 'status' => 'active']);

        $accountRole = $this->seedRoleWithPermissions('account', 'Account', $company->id, ['attendance.view', 'attendance.details']);
        $surveyorRole = $this->seedRoleWithPermissions('surveyor', 'Surveyor', $company->id, ['attendance.mark']);

        $accountMember = Member::create([
            'created_by' => $sa->id, 'company_name' => 'GoRun', 'name' => 'Accountant',
            'email' => 'acc@gorun.test', 'password' => Hash::make('secret'), 'status' => 1, 'roles' => [1],
        ]);
        $surveyorA = Member::create([
            'created_by' => $sa->id, 'company_name' => 'GoRun', 'name' => 'Surveyor A',
            'email' => 'sa@gorun.test', 'password' => Hash::make('secret'), 'status' => 1, 'roles' => [1],
        ]);
        $surveyorB = Member::create([
            'created_by' => $sa->id, 'company_name' => 'GoRun', 'name' => 'Surveyor B',
            'email' => 'sb@gorun.test', 'password' => Hash::make('secret'), 'status' => 1, 'roles' => [1],
        ]);

        MemberRoleAssignment::create(['member_id' => $accountMember->id, 'role_id' => $accountRole->id, 'project_id' => null, 'status' => 1]);
        MemberRoleAssignment::create(['member_id' => $surveyorA->id, 'role_id' => $surveyorRole->id, 'project_id' => null, 'status' => 1]);
        MemberRoleAssignment::create(['member_id' => $surveyorB->id, 'role_id' => $surveyorRole->id, 'project_id' => null, 'status' => 1]);

        AttendanceRecord::create(['project_id' => $project->id, 'member_id' => $surveyorA->id, 'attendance_date' => '2026-12-19', 'check_in_at' => Carbon::now(), 'status' => 'pending']);
        AttendanceRecord::create(['project_id' => $project->id, 'member_id' => $surveyorB->id, 'attendance_date' => '2026-12-19', 'check_in_at' => Carbon::now(), 'status' => 'pending']);

        // Account sees company attendance logs in member variant
        Auth::guard('member')->setUser($accountMember);
        session(['active_role' => 'account']);
        $accResp = app(MemberAttendanceController::class)->index(Request::create('/member/construction/attendance', 'GET'));
        $accProps = $this->extractProps($accResp);
        $this->assertSame('Member/Construction/Attendance/Index', $this->extractComponent($accResp));
        $this->assertSame('member', $accProps['variant']);
        $this->assertCount(2, $accProps['attendanceRecords']);
        $this->assertFalse($accProps['canReview']);

        // Surveyor A (attendance.mark only) sees ONLY own record & cannot review
        Auth::guard('member')->setUser($surveyorA);
        session(['active_role' => 'surveyor']);
        $survResp = app(MemberAttendanceController::class)->index(Request::create('/member/construction/attendance', 'GET'));
        $survProps = $this->extractProps($survResp);
        $this->assertCount(1, $survProps['attendanceRecords']);
        $this->assertSame($surveyorA->id, $survProps['attendanceRecords'][0]['member_id']);
        $this->assertFalse($survProps['canReview']);
    }

    public function test_web_checkin_syncs_and_historical_unlinked_check_in_outs_appear_without_duplicates(): void
    {
        $company = Company::create(['name' => 'GoRun', 'status' => 'active']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => ['super_admin'],
            'name' => 'GoRun',
            'email' => 'gorun@gmail.com',
            'password' => Hash::make('secret'),
            'status' => 1,
        ]);
        $project = Project::create(['company_id' => $company->id, 'name' => 'GoRun HQ', 'project_code' => 'PRJ-HQ', 'status' => 'active']);

        $member = Member::create([
            'created_by' => $sa->id, 'company_name' => 'GoRun', 'name' => 'Web User',
            'email' => 'webuser@gorun.test', 'password' => Hash::make('secret'), 'status' => 1, 'roles' => [1],
        ]);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $member->id, 'status' => 'active']);

        // Historical unlinked check_in_outs row (no AttendanceRecord for 2026-12-10)
        CheckInOut::create([
            'member_id' => $member->id,
            'date' => '2026-12-10',
            'check_in' => Carbon::parse('2026-12-10 09:00:00', 'UTC'),
            'check_out' => Carbon::parse('2026-12-10 17:00:00', 'UTC'),
            'role' => 'member',
        ]);

        // Duplicate date: already exists in BOTH check_in_outs and AttendanceRecord for 2026-12-11
        CheckInOut::create([
            'member_id' => $member->id,
            'date' => '2026-12-11',
            'check_in' => Carbon::parse('2026-12-11 09:00:00', 'UTC'),
            'role' => 'member',
        ]);
        AttendanceRecord::create([
            'project_id' => $project->id,
            'member_id' => $member->id,
            'attendance_date' => '2026-12-11',
            'check_in_at' => Carbon::parse('2026-12-11 09:00:00', 'UTC'),
            'status' => 'pending',
        ]);

        // New web check-in today syncs to AttendanceRecord
        Auth::guard('member')->setUser($member);
        app(CheckInOutController::class)->checkIn(Request::create('/member/checkin', 'POST', ['notes' => 'Morning web check-in']));

        $todayRecord = AttendanceRecord::where('member_id', $member->id)
            ->whereDate('attendance_date', Carbon::today()->toDateString())
            ->first();
        $this->assertNotNull($todayRecord);
        $this->assertSame($project->id, (int) $todayRecord->project_id);
        $this->assertSame('pending', $todayRecord->status);

        // Company Super Admin sees: today's synced record + 2026-12-11 AttendanceRecord (no dup) + 2026-12-10 unlinked WEB record = 3 rows
        Auth::guard('member')->logout();
        Auth::guard('superadmin')->setUser($sa);
        $props = $this->extractProps(app(SuperAttendanceController::class)->index(Request::create('/super/construction/attendance', 'GET')));
        $rows = collect($props['attendanceRecords']);

        $this->assertCount(3, $rows);
        $unlinkedRow = $rows->firstWhere('attendance_date', '2026-12-10');
        $this->assertNotNull($unlinkedRow);
        $this->assertTrue($unlinkedRow['is_readonly']);
        $this->assertSame('WEB', $unlinkedRow['project_code']);
        $this->assertSame(1, $rows->where('attendance_date', '2026-12-11')->count());
    }
}
