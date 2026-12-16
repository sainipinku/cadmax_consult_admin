<?php

namespace Tests\Unit\Notifications;

use App\Jobs\SendNotificationEmailJob;
use App\Jobs\SendPushNotificationJob;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\FcmToken;
use App\Models\Member;
use App\Models\MemberNotificationPreference;
use App\Models\Notification;
use App\Models\NotificationCooldown;
use App\Models\NotificationDispatchLog;
use App\Models\NotificationRule;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Services\FirebaseNotificationService;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\NotificationPreferenceService;
use App\Services\Notifications\NotificationRuleService;
use App\Services\Notifications\RecipientResolverService;
use App\Support\NotificationEventCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class Step1CoreNotificationEngineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');

        $this->buildInMemorySchema();
    }

    private function buildInMemorySchema(): void
    {
        Schema::create('construction_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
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
            $table->string('phone')->nullable();
            $table->string('whatsapp_phone')->nullable();
            $table->integer('status')->default(1);
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('slug')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->integer('status')->default(1);
            $table->json('roles')->nullable();
            $table->string('fcm_token')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('guard')->default('member');
            $table->string('device_id')->nullable();
            $table->text('token');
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
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('project_code')->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius_meters')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('active');
            $table->string('current_stage')->default('survey');
            $table->string('client_review_status')->default('pending');
            $table->boolean('is_locked')->default(false);
            $table->integer('revision_iteration_count')->default(0);
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_project_team_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('model');
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('task_id')->nullable();
            $table->string('sender_type')->nullable();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('type');
            $table->string('category', 64)->nullable();
            $table->string('priority', 24)->default('normal');
            $table->string('event_key', 100)->nullable();
            $table->string('status')->default('unread');
            $table->timestamp('viewed_at')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Run the new Step 1 migrations on SQLite in-memory
        foreach ([
            '2026_12_15_000002_create_notification_rules_table.php',
            '2026_12_15_000003_create_member_notification_preferences_table.php',
            '2026_12_15_000004_create_notification_dispatch_logs_and_cooldowns_tables.php',
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }
    }

    public function test_event_catalog_covers_all_sections_categories_and_sample_copy(): void
    {
        $all = NotificationEventCatalog::all();

        $this->assertGreaterThanOrEqual(65, count($all));
        $sections = array_unique(array_column($all, 'section'));
        sort($sections);
        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'], $sections);

        $copy = NotificationEventCatalog::renderCopy('outside_assigned_location', [
            'actor_name' => 'Team 03',
            'last_update_time' => '10:42 AM',
        ]);
        $this->assertSame('Location Alert', $copy['title']);
        $this->assertSame('Location Alert: Team 03 is outside the configured site boundary. Last update: 10:42 AM.', $copy['body']);
        $this->assertTrue(NotificationEventCatalog::isPolicyLocked('outside_assigned_location'));
        $this->assertFalse(NotificationEventCatalog::isPolicyLocked('task_details_updated'));
    }

    public function test_rule_service_resolves_project_over_company_over_defaults(): void
    {
        $company = Company::create(['name' => 'Survey Corp']);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Jaipur Highway']);

        $ruleService = app(NotificationRuleService::class);
        $ruleService->upsertRule($company->id, null, [
            'geofence_radius_meters' => 400,
            'daily_report_cutoff_time' => '18:30',
        ]);
        $ruleService->upsertRule($company->id, $project->id, [
            'geofence_radius_meters' => 150,
        ]);

        $effectiveCompany = $ruleService->resolveEffective($company->id, null);
        $effectiveProject = $ruleService->resolveEffective($company->id, $project->id);

        $this->assertSame(400, $effectiveCompany['geofence_radius_meters']);
        $this->assertSame('18:30', $effectiveCompany['daily_report_cutoff_time']);
        $this->assertSame(150, $effectiveProject['geofence_radius_meters']);
        $this->assertSame('18:30', $effectiveProject['daily_report_cutoff_time']);
        $this->assertSame(150, $project->fresh()->geofence_radius_meters);
    }

    public function test_preferences_allow_muting_normal_events_but_lock_critical_events(): void
    {
        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Surveyor One',
            'email' => 'surveyor1@example.com',
            'status' => 1,
            'password' => Hash::make('Secret@123'),
        ]);

        $prefService = app(NotificationPreferenceService::class);

        $result = $prefService->updatePreferences($member, [
            ['event_key' => 'task_details_updated', 'push_enabled' => false, 'email_enabled' => false],
            ['event_key' => 'gps_signal_lost', 'push_enabled' => false, 'in_app_enabled' => false],
        ]);

        $this->assertContains('gps_signal_lost', $result['skipped_policy_locked']);

        $normalChannels = $prefService->resolveChannelsForRecipient($member, 'task_details_updated');
        $this->assertFalse($normalChannels['push']);
        $this->assertTrue($normalChannels['in_app']);

        $lockedChannels = $prefService->resolveChannelsForRecipient($member, 'gps_signal_lost');
        $this->assertTrue($lockedChannels['push']);
        $this->assertTrue($lockedChannels['in_app']);
        $this->assertTrue($lockedChannels['policy_locked']);
    }

    public function test_recipient_resolver_maps_supervisors_and_admins_for_project(): void
    {
        $company = Company::create(['name' => 'Geo Corp']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => 'Owner SA',
            'email' => 'owner@example.com',
        ]);

        $managerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Manager', 'slug' => 'manager']);
        $surveyorRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Surveyor', 'slug' => 'surveyor']);
        $adminRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Admin', 'slug' => 'admin']);

        $supervisor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Sup A', 'status' => 1]);
        $surveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Surv B', 'status' => 1]);
        $admin = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Adm C', 'status' => 1, 'roles' => ['admin']]);

        $project = Project::create(['company_id' => $company->id, 'name' => 'Metro Line']);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $surveyor->id, 'role_id' => $surveyorRole->id, 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $admin->id, 'role_id' => $adminRole->id, 'status' => 'active']);

        $resolver = app(RecipientResolverService::class);
        $supervisors = $resolver->resolveSupervisors($project);
        $admins = $resolver->resolveAdmins($project);

        $this->assertSame([$supervisor->id], $supervisors->pluck('id')->all());
        $this->assertTrue($admins->contains(fn ($r) => $r instanceof Member && $r->id === $admin->id));
        $this->assertTrue($admins->contains(fn ($r) => $r instanceof SuperAdmin && $r->id === $sa->id));
    }

    public function test_dispatcher_persists_in_app_queues_push_email_and_respects_cooldown(): void
    {
        $supervisor = Member::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Supervisor X',
            'email' => 'supx@example.com',
            'status' => 1,
        ]);

        Queue::fake();
        $dispatcher = app(NotificationDispatcherService::class);

        $first = $dispatcher->dispatch(
            'gps_signal_lost',
            [$supervisor],
            ['project_id' => 10, 'project_name' => 'Jaipur Highway', 'actor_name' => 'Team 01', 'minutes' => 15],
            null,
            ['dedupe_key' => 'gps_lost:project:10:member:5', 'until_resolved' => true]
        );

        $this->assertCount(1, $first);
        $record = Notification::where('event_key', 'gps_signal_lost')->first();
        $this->assertNotNull($record);
        $this->assertSame('location_gps', $record->category);
        $this->assertSame('critical', $record->priority);
        $this->assertSame('gps_signal_lost', $record->event_key);
        $this->assertSame(10, $record->project_id);

        Queue::assertPushed(SendPushNotificationJob::class, 1);
        Queue::assertPushed(SendNotificationEmailJob::class, 1);

        // Second identical unresolved event should be suppressed
        $second = $dispatcher->dispatch(
            'gps_signal_lost',
            [$supervisor],
            ['project_id' => 10, 'project_name' => 'Jaipur Highway', 'actor_name' => 'Team 01', 'minutes' => 15],
            null,
            ['dedupe_key' => 'gps_lost:project:10:member:5', 'until_resolved' => true]
        );
        $this->assertCount(0, $second);

        // Resolving cooldown allows future dispatch
        $dispatcher->resolveCooldown('gps_lost:project:10:member:5');
        // Clear in-memory test instance or dispatch new fresh instance
        $third = $dispatcher->dispatch(
            'gps_signal_lost',
            [$supervisor],
            ['project_id' => 10, 'project_name' => 'Jaipur Highway', 'actor_name' => 'Team 01', 'minutes' => 15],
            null,
            ['dedupe_key' => 'gps_lost:project:10:member:5', 'until_resolved' => true]
        );
        $this->assertCount(1, $third);
    }

    public function test_push_job_retains_in_app_notification_and_logs_failure_on_fcm_error(): void
    {
        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Field User',
            'email' => 'field@example.com',
            'status' => 1,
        ]);

        FcmToken::create([
            'user_id' => $member->id,
            'guard' => 'member',
            'device_id' => 'd1',
            'token' => 'tok-123',
        ]);

        $notif = Notification::create([
            'model' => 'member',
            'listing_id' => $member->id,
            'type' => 'task_assigned',
            'category' => 'task_project',
            'priority' => 'important',
            'event_key' => 'task_assigned',
            'status' => 'unread',
            'data' => ['title' => 'New Task Assigned', 'message' => 'Test'],
        ]);

        $log = NotificationDispatchLog::create([
            'uuid' => (string) Str::uuid(),
            'notification_id' => $notif->id,
            'event_key' => 'task_assigned',
            'category' => 'task_project',
            'priority' => 'important',
            'recipient_model' => 'member',
            'recipient_id' => $member->id,
            'channel' => NotificationDispatchLog::CHANNEL_FCM,
            'status' => NotificationDispatchLog::STATUS_QUEUED,
        ]);

        $firebaseMock = Mockery::mock(FirebaseNotificationService::class);
        $firebaseMock->shouldReceive('sendToRecipient')
            ->once()
            ->andReturn(['sent' => 0, 'failed' => 1, 'pruned' => 0]);

        $job = new SendPushNotificationJob('member', $member->id, 'New Task Assigned', 'Test', [], $log->id);

        try {
            $job->handle($firebaseMock);
            $this->fail('Expected RuntimeException so queue worker retries.');
        } catch (\RuntimeException $e) {
            $this->assertSame('FCM push failed; retrying.', $e->getMessage());
        }

        $this->assertSame(NotificationDispatchLog::STATUS_RETRYING, $log->fresh()->status);
        $this->assertNotNull(Notification::find($notif->id));
    }
}
