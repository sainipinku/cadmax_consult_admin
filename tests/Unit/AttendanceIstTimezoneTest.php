<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\MemberDashboardController;
use App\Http\Controllers\Api\Mobile\ConstructionController;
use App\Http\Controllers\SuperAdmin\Construction\AttendanceController;
use App\Models\AttendanceRecord;
use App\Models\CheckInOut;
use App\Models\Member;
use App\Models\Project;
use App\Models\SuperAdmin;
use App\Models\SurveyVisit;
use App\Support\IstTime;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceIstTimezoneTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');

        $this->buildSchema();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buildSchema(): void
    {
        Schema::create('construction_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('super_admins', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->json('roles')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('profile_photo')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('location_captured_at')->nullable();
            $table->integer('status')->default(1);
            $table->json('roles')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->float('accuracy')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('member_id');
            $table->string('employee_id')->nullable();
            $table->string('designation')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('slug');
            $table->boolean('is_system_role')->default(true);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_member_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('construction_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('project_code')->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('client_name')->nullable();
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius_meters')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('active');
            $table->string('current_stage')->default('survey');
            $table->string('client_review_status')->default('pending');
            $table->boolean('is_locked')->default(false);
            $table->integer('revision_iteration_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_project_team_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->date('assigned_from')->nullable();
            $table->date('assigned_to')->nullable();
            $table->string('assignment_scope')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status')->default('active');
            $table->string('assigned_by_type')->nullable();
            $table->unsignedBigInteger('assigned_by_id')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_execution_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('supervisor_member_id')->nullable();
            $table->string('title')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->unsignedBigInteger('assigned_supervisor_member_id')->nullable();
            $table->string('title')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->boolean('is_transferred')->nullable();
            $table->string('status')->default('pending_acceptance');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_drafting_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to_member_id')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('construction_survey_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('status')->default('draft');
            $table->timestamps();
        });

        Schema::create('construction_survey_plan_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('survey_plan_id');
            $table->unsignedBigInteger('member_id');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('construction_execution_task_assignees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('execution_task_id')->nullable();
            $table->unsignedBigInteger('member_id');
            $table->string('assignment_role')->nullable();
            $table->date('assigned_from')->nullable();
            $table->date('assigned_to')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('assigned_by_type')->nullable();
            $table->unsignedBigInteger('assigned_by_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('construction_attendance_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('execution_task_id')->nullable();
            $table->unsignedBigInteger('member_id');
            $table->date('attendance_date')->nullable();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_in_lat', 10, 7)->nullable();
            $table->decimal('check_in_lng', 10, 7)->nullable();
            $table->decimal('check_out_lat', 10, 7)->nullable();
            $table->decimal('check_out_lng', 10, 7)->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();
            $table->decimal('gps_accuracy_meters', 10, 2)->nullable();
            $table->decimal('gps_accuracy_out_meters', 10, 2)->nullable();
            $table->string('check_in_photo')->nullable();
            $table->string('check_out_photo')->nullable();
            $table->string('check_in_photo_path')->nullable();
            $table->string('check_out_photo_path')->nullable();
            $table->string('attendance_type')->default('present');
            $table->string('status')->default('checked_in');
            $table->boolean('is_within_geofence')->nullable();
            $table->decimal('total_distance_meters', 10, 2)->nullable();
            $table->string('review_status')->default('pending');
            $table->text('review_remarks')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by_member_id')->nullable();
            $table->unsignedBigInteger('checked_in_by_member_id')->nullable();
            $table->unsignedBigInteger('checked_out_by_member_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_survey_visits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->unsignedBigInteger('surveyor_member_id')->nullable();
            $table->date('visit_date')->nullable();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_in_lat', 10, 7)->nullable();
            $table->decimal('check_in_lng', 10, 7)->nullable();
            $table->decimal('check_out_lat', 10, 7)->nullable();
            $table->decimal('check_out_lng', 10, 7)->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();
            $table->decimal('gps_accuracy_meters', 10, 2)->nullable();
            $table->decimal('gps_accuracy_out_meters', 10, 2)->nullable();
            $table->string('check_in_photo')->nullable();
            $table->string('check_out_photo')->nullable();
            $table->string('status')->default('checked_in');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('check_in_outs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->date('date');
            $table->string('check_in')->nullable();
            $table->string('check_out')->nullable();
            $table->string('check_in_ip')->nullable();
            $table->string('check_out_ip')->nullable();
            $table->text('check_in_notes')->nullable();
            $table->text('check_out_notes')->nullable();
            $table->integer('total_minutes')->nullable();
            $table->unsignedBigInteger('edited_by')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->string('role')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->unsignedBigInteger('super_admin_id')->nullable();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('channel')->nullable();
            $table->string('module')->nullable();
            $table->string('action')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_code')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('type')->nullable();
            $table->string('category')->nullable();
            $table->string('priority')->nullable();
            $table->json('data')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_ist_time_helper_converts_utc_to_asia_kolkata_and_handles_midnight_rollover(): void
    {
        $utcMorning = Carbon::parse('2026-12-14 06:48:00', 'UTC');

        $this->assertSame('12:18 PM', IstTime::format($utcMorning));
        $this->assertSame('2026-12-14T12:18:00+05:30', IstTime::iso($utcMorning));

        Carbon::setTestNow(Carbon::parse('2026-12-14 20:00:00', 'UTC'));

        $this->assertSame('2026-12-15', IstTime::today());
        $this->assertSame('01:30:00', IstTime::now()->format('H:i:s'));
        $this->assertSame('01:30 AM', IstTime::now()->format('h:i A'));
    }

    public function test_attendance_record_and_survey_visit_serialize_dates_and_formatted_times_in_ist(): void
    {
        $member = Member::create([
            'name' => 'Priyanka Saini',
            'email' => 'priyanka@example.com',
            'status' => 1,
        ]);

        $project = Project::create([
            'project_code' => 'PRJ-00012',
            'name' => 'Chomu Float Side Map Survey',
            'status' => 'active',
        ]);

        $attendance = AttendanceRecord::create([
            'project_id' => $project->id,
            'member_id' => $member->id,
            'attendance_date' => '2026-12-14',
            'check_in_at' => Carbon::parse('2026-12-14 06:48:00', 'UTC'),
            'check_out_at' => Carbon::parse('2026-12-14 13:05:00', 'UTC'),
            'attendance_type' => 'present',
            'status' => 'checked_out',
            'review_status' => 'pending',
        ]);

        $attendanceArray = $attendance->fresh()->toArray();
        $this->assertSame('12:18 PM', $attendanceArray['check_in_formatted']);
        $this->assertSame('06:35 PM', $attendanceArray['check_out_formatted']);
        $this->assertSame('2026-12-14T12:18:00+05:30', $attendanceArray['check_in_at']);
        $this->assertSame('2026-12-14T18:35:00+05:30', $attendanceArray['check_out_at']);

        $visit = SurveyVisit::create([
            'project_id' => $project->id,
            'member_id' => $member->id,
            'visit_date' => '2026-12-14',
            'check_in_at' => Carbon::parse('2026-12-14 06:48:00', 'UTC'),
            'status' => 'checked_in',
        ]);

        $visitArray = $visit->fresh()->toArray();
        $this->assertSame('2026-12-14T12:18:00+05:30', $visitArray['check_in_at']);
    }

    public function test_super_admin_attendance_controller_renders_and_exports_ist_times(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 07:26:00', 'UTC'));

        $company = \App\Models\Company::create(['name' => 'Test Corp']);
        $sa = SuperAdmin::create([
            'company_id' => $company->id,
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'roles' => ['super_admin'],
            'status' => 1,
        ]);
        $this->actingAs($sa, 'superadmin');

        $member = Member::create([
            'created_by' => $sa->id,
            'name' => 'Priyanka Saini',
            'email' => 'priyanka@example.com',
            'status' => 1,
        ]);

        $project = Project::create([
            'company_id' => $company->id,
            'project_code' => 'PRJ-00012',
            'name' => 'Chomu Float Side Map Survey',
            'status' => 'active',
        ]);

        $record = AttendanceRecord::create([
            'project_id' => $project->id,
            'member_id' => $member->id,
            'attendance_date' => '2026-12-14',
            'check_in_at' => Carbon::parse('2026-12-14 06:48:00', 'UTC'),
            'attendance_type' => 'present',
            'status' => 'checked_in',
            'review_status' => 'pending',
        ]);

        /** @var AttendanceController $controller */
        $controller = app(AttendanceController::class);

        $indexRequest = Request::create('/super-admin/construction/attendance', 'GET', ['date' => 'all']);
        $indexRequest->setUserResolver(fn () => $sa);
        $indexInertia = $controller->index($indexRequest);
        $ref = new \ReflectionClass($indexInertia);
        $propsProp = $ref->getProperty('props');
        $propsProp->setAccessible(true);
        $props = $propsProp->getValue($indexInertia);

        $firstRow = collect($props['attendanceRecords'])->first();
        $this->assertNotNull($firstRow);
        $this->assertSame('12:18 PM', $firstRow['check_in_formatted']);
        $this->assertSame('2026-12-14T12:18:00+05:30', $firstRow['check_in_at']);

        $showRequest = Request::create('/super-admin/construction/attendance/' . $record->id, 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $showRequest->setUserResolver(fn () => $sa);
        $showJson = $controller->show($record, $showRequest)->getData(true);
        $this->assertTrue($showJson['success']);
        $this->assertSame('14 Dec 2026, 12:18 PM', $showJson['data']['check_in']['formatted']);
        $this->assertSame('2026-12-14T12:18:00+05:30', $showJson['data']['check_in']['timestamp']);

        $exportRequest = Request::create('/super-admin/construction/attendance/export', 'GET', ['date' => 'all']);
        $exportRequest->setUserResolver(fn () => $sa);
        $exportResponse = $controller->export($exportRequest);
        ob_start();
        $exportResponse->sendContent();
        $csvOutput = ob_get_clean();

        $this->assertStringContainsString('2026-12-14 12:18:00', $csvOutput);
        $this->assertStringNotContainsString('2026-12-14 06:48:00', $csvOutput);
    }

    public function test_member_dashboard_and_mobile_controllers_save_and_return_ist_times(): void
    {
        $member = Member::create([
            'name' => 'Field Surveyor',
            'email' => 'surveyor@example.com',
            'status' => 1,
        ]);

        $project = Project::create([
            'project_code' => 'PRJ-00099',
            'name' => 'IST Verification Site',
            'latitude' => 26.97445,
            'longitude' => 75.76682,
            'geofence_radius_meters' => 500,
            'status' => 'active',
        ]);

        \App\Models\ProjectTeamMember::create([
            'project_id' => $project->id,
            'member_id' => $member->id,
            'status' => 'active',
        ]);

        // Freeze UTC time at 20:00 (which is 01:30 AM NEXT DAY in Asia/Kolkata)
        Carbon::setTestNow(Carbon::parse('2026-12-14 20:00:00', 'UTC'));

        /** @var MemberDashboardController $memberController */
        $memberController = app(MemberDashboardController::class);

        $dashCheckInReq = Request::create('/api/member/check-in', 'POST', ['notes' => 'Morning shift']);
        $dashCheckInReq->setUserResolver(fn () => $member);
        $dashCheckInJson = $memberController->checkIn($dashCheckInReq)->getData(true);

        $this->assertTrue($dashCheckInJson['success']);
        $this->assertContains('01:30 AM', array_values(array_filter(array_map('strval', \Illuminate\Support\Arr::dot($dashCheckInJson)))), json_encode($dashCheckInJson));

        $savedAttendance = AttendanceRecord::where('member_id', $member->id)->first();
        $this->assertNotNull($savedAttendance);
        $this->assertSame('2026-12-15', $savedAttendance->attendance_date->toDateString());
        $this->assertSame('01:30 AM', $savedAttendance->check_in_formatted);

        // Checkout 45 minutes later in IST (2026-12-15 02:15:00 IST)
        Carbon::setTestNow(Carbon::parse('2026-12-14 20:45:00', 'UTC'));

        $dashCheckOutReq = Request::create('/api/member/check-out', 'POST', ['notes' => 'Done']);
        $dashCheckOutReq->setUserResolver(fn () => $member);
        $dashCheckOutJson = $memberController->checkOut($dashCheckOutReq)->getData(true);

        $this->assertTrue($dashCheckOutJson['success']);
        $this->assertContains('02:15 AM', array_values(array_filter(array_map('strval', \Illuminate\Support\Arr::dot($dashCheckOutJson)))), json_encode($dashCheckOutJson));
        $this->assertSame('02:15 AM', $savedAttendance->fresh()->check_out_formatted);
        $this->assertSame('2026-12-15T01:30:00+05:30', $savedAttendance->fresh()->toArray()['check_in_at']);
        $this->assertSame('2026-12-15T02:15:00+05:30', $savedAttendance->fresh()->toArray()['check_out_at']);

        // Mobile construction attendance check-in & check-out
        $mobileMember = Member::create([
            'name' => 'Mobile Surveyor',
            'email' => 'mobile-surveyor@example.com',
            'status' => 1,
        ]);

        \App\Models\ProjectTeamMember::create([
            'project_id' => $project->id,
            'member_id' => $mobileMember->id,
            'status' => 'active',
        ]);

        /** @var ConstructionController $mobileController */
        $mobileController = app(ConstructionController::class);
        $executionService = app(\App\Services\Construction\ConstructionExecutionService::class);

        Carbon::setTestNow(Carbon::parse('2026-12-15 06:48:00', 'UTC'));
        $mobileInReq = Request::create('/api/mobile/construction/attendance/check-in', 'POST', [
            'project_id' => $project->id,
            'latitude' => 26.97445,
            'longitude' => 75.76682,
        ]);
        $mobileInReq->setUserResolver(fn () => $mobileMember);
        $mobileInJson = $mobileController->attendanceCheckIn($mobileInReq, $executionService)->getData(true);

        $this->assertTrue($mobileInJson['success']);
        $this->assertSame('12:18 PM', $mobileInJson['check_in_time_formatted'] ?? ($mobileInJson['data']['check_in_time_formatted'] ?? ($mobileInJson['data']['check_in_formatted'] ?? json_encode($mobileInJson))));
        $mobileAttendance = AttendanceRecord::where('member_id', $mobileMember->id)->first();
        $this->assertNotNull($mobileAttendance);
        $this->assertSame('2026-12-15', $mobileAttendance->attendance_date->toDateString());
        $this->assertSame('12:18 PM', $mobileAttendance->check_in_formatted);

        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00', 'UTC'));
        $mobileOutReq = Request::create('/api/mobile/construction/attendance/check-out', 'POST', [
            'project_id' => $project->id,
            'latitude' => 26.97445,
            'longitude' => 75.76682,
        ]);
        $mobileOutReq->setUserResolver(fn () => $mobileMember);
        $mobileOutJson = $mobileController->attendanceCheckOut($mobileOutReq, $executionService)->getData(true);

        $this->assertTrue($mobileOutJson['success']);
        $this->assertSame('02:30 PM', $mobileOutJson['check_out_time_formatted'] ?? ($mobileOutJson['data']['check_out_time_formatted'] ?? ($mobileOutJson['data']['check_out_formatted'] ?? json_encode($mobileOutJson))));
        $this->assertSame('02:30 PM', $mobileAttendance->fresh()->check_out_formatted);
    }
}
