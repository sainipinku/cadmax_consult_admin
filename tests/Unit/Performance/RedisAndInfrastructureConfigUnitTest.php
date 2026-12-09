<?php

namespace Tests\Unit\Performance;

use App\Http\Controllers\Api\AdminEmployeeLocationController;
use App\Models\EmployeeLocation;
use Tests\TestCase;

class RedisAndInfrastructureConfigUnitTest extends TestCase
{
    public function test_env_configures_predis_and_multi_db_redis_while_preserving_local_debug(): void
    {
        $env = file_get_contents(base_path('.env'));
        $this->assertNotFalse($env);

        $this->assertMatchesRegularExpression('/^APP_DEBUG=true$/m', $env);
        $this->assertMatchesRegularExpression('/^REDIS_CLIENT=predis$/m', $env);
        $this->assertMatchesRegularExpression('/^CACHE_STORE=redis$/m', $env);
        $this->assertMatchesRegularExpression('/^SESSION_DRIVER=redis$/m', $env);
        $this->assertMatchesRegularExpression('/^QUEUE_CONNECTION=redis$/m', $env);
        $this->assertMatchesRegularExpression('/^REDIS_DB=0$/m', $env);
        $this->assertMatchesRegularExpression('/^REDIS_CACHE_DB=1$/m', $env);
        $this->assertMatchesRegularExpression('/^REDIS_SESSION_DB=2$/m', $env);
    }

    public function test_database_and_session_configs_isolate_session_and_cache_redis_databases(): void
    {
        $dbConfig = file_get_contents(config_path('database.php'));
        $sessionConfig = file_get_contents(config_path('session.php'));

        $this->assertStringContainsString("'session' => [", $dbConfig);
        $this->assertStringContainsString("REDIS_SESSION_DB", $dbConfig);
        $this->assertStringContainsString("SESSION_CONNECTION", $sessionConfig);
        $this->assertStringContainsString("'session'", $sessionConfig);
    }

    public function test_vite_config_separates_vendor_manual_chunks(): void
    {
        $vite = file_get_contents(base_path('vite.config.js'));

        $this->assertStringContainsString('manualChunks', $vite);
        $this->assertStringContainsString('rollupOptions', $vite);
    }

    public function test_runtime_schema_introspection_and_sync_prune_are_removed_from_hot_paths(): void
    {
        $empLocCode = file_get_contents(app_path('Models/EmployeeLocation.php'));
        $apiLocCode = file_get_contents(app_path('Http/Controllers/Api/AdminEmployeeLocationController.php'));
        $actorTraitCode = file_get_contents(app_path('Http/Controllers/Concerns/ResolvesConstructionActor.php'));
        $taskServiceCode = file_get_contents(app_path('Services/Construction/TaskManagementService.php'));

        $this->assertStringNotContainsString('Schema::has', $empLocCode);
        $this->assertStringNotContainsString('Schema::has', $apiLocCode);
        $this->assertStringNotContainsString('Schema::has', $actorTraitCode);
        $this->assertStringNotContainsString('Schema::has', $taskServiceCode);

        // recordIfValid must not run table-wide prune DELETE on every GPS ping
        $recordPos = strpos($empLocCode, 'public static function recordIfValid');
        $this->assertNotFalse($recordPos);
        $recordBody = substr($empLocCode, $recordPos);
        $this->assertStringNotContainsString('pruneOlderThanYesterday(', $recordBody);
    }

    public function test_frontend_components_eliminate_redundant_mount_fetches_moment_and_console_debug_logs(): void
    {
        $settingsProvider = file_get_contents(resource_path('js/Components/SettingsProvider.jsx'));
        $callingDash = file_get_contents(resource_path('js/Pages/CallingTeam/Dashboard.jsx'));
        $memberCallingDash = file_get_contents(resource_path('js/Pages/Member/CallingTeamDashboard.jsx'));
        $memberJobs = file_get_contents(resource_path('js/Pages/Member/JobListings.jsx'));
        $superLayout = file_get_contents(resource_path('js/Pages/SuperAdmin/Layouts/AuthenticatedLayout.jsx'));
        $adminLayout = file_get_contents(resource_path('js/Pages/Admin/Layouts/AuthenticatedLayout.jsx'));
        $callingLayout = file_get_contents(resource_path('js/Pages/CallingTeam/Layouts/AuthenticatedLayout.jsx'));
        $activityLog = file_get_contents(resource_path('js/Components/ActivityLogSection.jsx'));
        $activityLogAdmin = file_get_contents(resource_path('js/Components/ActivityLogSectionAdmin.jsx'));
        $passwordLog = file_get_contents(resource_path('js/Components/PasswordLogSection.jsx'));
        $idCard = file_get_contents(resource_path('js/Pages/Member/IdCard.jsx'));
        $superDash = file_get_contents(resource_path('js/Pages/SuperAdmin/Construction/Dashboard.jsx'));
        $adminDash = file_get_contents(resource_path('js/Pages/Admin/Construction/Dashboard.jsx'));
        $memberDash = file_get_contents(resource_path('js/Pages/Member/Construction/Dashboard.jsx'));

        $this->assertStringContainsString('window.__APP_SETTINGS', $settingsProvider);
        $this->assertStringNotContainsString("route('super.settings.list')", $settingsProvider);

        $this->assertStringContainsString('hasInteractedRef', $callingDash);
        $this->assertStringContainsString('hasInteractedRef', $memberCallingDash);
        $this->assertStringContainsString('hasInteractedRef', $memberJobs);

        $this->assertStringContainsString('visibilityState', $superLayout);
        $this->assertStringContainsString('visibilityState', $adminLayout);
        $this->assertStringContainsString('visibilityState', $callingLayout);

        $this->assertStringNotContainsString("from 'moment'", $activityLog);
        $this->assertStringNotContainsString('from "moment"', $activityLog);
        $this->assertStringNotContainsString('from "moment"', $activityLogAdmin);
        $this->assertStringNotContainsString('from "moment"', $passwordLog);

        $this->assertStringNotContainsString('console.log(user)', $idCard);
        $this->assertStringNotContainsString('console.log(', $superDash);
        $this->assertStringNotContainsString('console.log(', $adminDash);
        $this->assertStringNotContainsString('console.log(', $memberDash);
    }
}
