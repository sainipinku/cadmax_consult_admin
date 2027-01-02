<?php

namespace Tests\Feature\Auth;

use App\Models\Member;
use App\Models\ProjectTeamMember;
use App\Services\Auth\AccountActiveStatusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeactivatedAccountEnforcementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Strictly use ephemeral in-memory SQLite (never touch persistent MySQL DBs)
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        AccountActiveStatusService::resetSchemaCache();

        $this->createMinimalSchema();
    }

    protected function createMinimalSchema(): void
    {
        Schema::dropIfExists('construction_project_team_members');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('super_admins');
        Schema::dropIfExists('members');

        Schema::create('super_admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('username')->nullable();
            $table->string('password');
            $table->text('roles')->nullable();
            $table->integer('status')->default(1);
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->integer('status')->default(1);
            $table->boolean('is_calling_team')->default(false);
            $table->text('roles')->nullable();
            $table->text('departments')->nullable();
            $table->text('designation')->nullable();
            $table->string('slug')->nullable();
            $table->string('otp')->nullable();
            $table->timestamp('otp_expire')->nullable();
            $table->timestamp('phone_verify_at')->nullable();
            $table->text('approval_remark')->nullable();
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('construction_project_team_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_role')->nullable();
            $table->string('action_type')->nullable();
            $table->text('description')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('action_time')->nullable();
            $table->timestamps();
        });
    }

    protected function makeMember(array $overrides = []): Member
    {
        return Member::create(array_merge([
            'uuid' => 'mem-' . uniqid(),
            'name' => 'Field Surveyor',
            'username' => 'surveyor_' . uniqid(),
            'email' => 'surveyor_' . uniqid() . '@example.com',
            'phone' => '98765' . random_int(10000, 99999),
            'password' => Hash::make('secret123'),
            'status' => Member::STATUS_ACTIVE,
            'is_calling_team' => false,
            'roles' => [1],
            'slug' => 'surveyor-' . uniqid(),
        ], $overrides));
    }

    public function test_deactivated_member_cannot_login_via_web_verify(): void
    {
        $member = $this->makeMember([
            'email' => 'inactive@example.com',
            'status' => Member::STATUS_PENDING,
        ]);

        $response = $this->post('/verify', [
            'identifier' => $member->email,
            'password' => 'secret123',
        ]);

        $response->assertSessionHasErrors('login');
        $this->assertFalse(Auth::guard('admin')->check());
        $this->assertFalse(Auth::guard('member')->check());
    }

    public function test_rejected_member_cannot_login_via_web_verify(): void
    {
        $member = $this->makeMember([
            'email' => 'rejected@example.com',
            'status' => Member::STATUS_REJECTED,
            'approval_remark' => 'Incomplete KYC',
        ]);

        $response = $this->post('/verify', [
            'identifier' => $member->email,
            'password' => 'secret123',
        ]);

        $response->assertSessionHasErrors('login');
        $this->assertStringContainsString('Incomplete KYC', session('errors')->first('login'));
    }

    public function test_already_logged_in_member_receives_force_logout_signal_on_heartbeat_after_deactivation(): void
    {
        $member = $this->makeMember(['status' => Member::STATUS_ACTIVE]);

        Auth::guard('member')->login($member);

        // Active session succeeds on heartbeat
        $this->getJson('/auth/session-status')
            ->assertOk()
            ->assertJson([
                'authenticated' => true,
                'active' => true,
            ]);

        // Admin deactivates the member while logged in
        $member->update(['status' => Member::STATUS_PENDING]);

        // Heartbeat immediately invalidates session and returns 401 + force_logout popup payload
        $this->getJson('/auth/session-status')
            ->assertStatus(401)
            ->assertJson([
                'force_logout' => true,
                'error_code' => AccountActiveStatusService::CODE_DEACTIVATED,
            ]);

        $this->assertFalse(Auth::guard('member')->check());
    }

    public function test_already_logged_in_member_is_redirected_with_flash_popup_on_web_navigation(): void
    {
        $member = $this->makeMember(['status' => Member::STATUS_ACTIVE]);
        Auth::guard('member')->login($member);

        $member->update(['status' => Member::STATUS_PENDING]);

        $response = $this->get('/login');
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('account_deactivated');
        $this->assertFalse(Auth::guard('member')->check());
    }

    public function test_member_with_all_project_assignments_deactivated_is_blocked_and_forced_out(): void
    {
        $member = $this->makeMember([
            'email' => 'projmember@example.com',
            'status' => Member::STATUS_ACTIVE,
        ]);

        $assignmentA = ProjectTeamMember::create([
            'project_id' => 101,
            'member_id' => $member->id,
            'role_id' => 1,
            'status' => 'active',
        ]);
        $assignmentB = ProjectTeamMember::create([
            'project_id' => 102,
            'member_id' => $member->id,
            'role_id' => 1,
            'status' => 'active',
        ]);

        Auth::guard('member')->login($member);

        // Deactivating only 1 of 2 projects keeps member active
        $assignmentA->update(['status' => 'inactive']);
        $this->getJson('/auth/session-status')
            ->assertOk()
            ->assertJson(['active' => true]);

        // Deactivating the last remaining project assignment immediately triggers forced logout
        $assignmentB->update(['status' => 'inactive']);
        $this->getJson('/auth/session-status')
            ->assertStatus(401)
            ->assertJson([
                'force_logout' => true,
                'error_code' => AccountActiveStatusService::CODE_PROJECT_ACCESS_DEACTIVATED,
            ]);

        $this->assertFalse(Auth::guard('member')->check());

        // Subsequent login attempt is also blocked until reactivated on a project
        $this->post('/verify', [
            'identifier' => $member->email,
            'password' => 'secret123',
        ])->assertSessionHasErrors('login');
    }

    public function test_deactivated_member_cannot_bypass_login_via_api_verify_otp(): void
    {
        $member = $this->makeMember([
            'phone' => '9876543210',
            'status' => Member::STATUS_PENDING,
            'otp' => '123456',
            'otp_expire' => now()->addMinutes(5),
        ]);

        $this->postJson('/api/auth/verify-otp', [
            'phone' => '9876543210',
            'otp' => '123456',
        ])
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'error_code' => AccountActiveStatusService::CODE_DEACTIVATED,
            ]);
    }

    public function test_sanctum_api_token_for_deactivated_member_is_rejected_and_revoked(): void
    {
        $member = $this->makeMember(['status' => Member::STATUS_ACTIVE]);
        $token = $member->createToken('mobile-device')->plainTextToken;

        // Deactivate member after token was issued
        $member->update(['status' => Member::STATUS_PENDING]);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/me')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'force_logout' => true,
                'error_code' => AccountActiveStatusService::CODE_DEACTIVATED,
            ]);

        $this->assertSame(0, $member->tokens()->count());
    }
}
