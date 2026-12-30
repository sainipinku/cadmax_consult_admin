<?php

namespace Tests\Unit\Construction;

use App\Models\Role;
use App\Support\ConstructionDefaultRolePermissions;
use Tests\TestCase;

class DefaultRolePermissionMatrixUnitTest extends TestCase
{
    public function test_module_catalog_defines_exact_177_unique_permissions_across_seven_modules(): void
    {
        $this->assertTrue(class_exists(ConstructionDefaultRolePermissions::class));

        $modules = ConstructionDefaultRolePermissions::modulePermissionSlugs();

        $this->assertSame([
            'Overview',
            'Foundation',
            'Project Lifecycle',
            'Fleet & Equipment',
            'Materials & Procurement',
            'Attendance & HR',
            'Finance & Closure',
        ], array_keys($modules));

        $this->assertCount(10, $modules['Overview']);
        $this->assertCount(17, $modules['Foundation']);
        $this->assertCount(52, $modules['Project Lifecycle']);
        $this->assertCount(33, $modules['Fleet & Equipment']);
        $this->assertCount(34, $modules['Materials & Procurement']);
        $this->assertCount(9, $modules['Attendance & HR']);
        $this->assertCount(22, $modules['Finance & Closure']);

        $all = array_merge(...array_values($modules));
        $this->assertCount(177, $all);
        $this->assertCount(177, array_unique($all), 'Every permission slug across the 7 modules must be unique');
    }

    public function test_role_matrix_assigns_exact_expected_modules_and_slug_counts_per_default_role(): void
    {
        $draft = ConstructionDefaultRolePermissions::permissionSlugsForRole('draft_person');
        $survey = ConstructionDefaultRolePermissions::permissionSlugsForRole('surveyor');
        $driver = ConstructionDefaultRolePermissions::permissionSlugsForRole('vehicle_driver');
        $account = ConstructionDefaultRolePermissions::permissionSlugsForRole('account');
        $seniorSurvey = ConstructionDefaultRolePermissions::permissionSlugsForRole('senior_survey_men');
        $seniorSurveyAlias = ConstructionDefaultRolePermissions::permissionSlugsForRole('senior-survey-man');
        $manager = ConstructionDefaultRolePermissions::permissionSlugsForRole('manager');
        $projectAdmin = ConstructionDefaultRolePermissions::permissionSlugsForRole('project_admin');
        $admin = ConstructionDefaultRolePermissions::permissionSlugsForRole('admin');
        $superAdmin = ConstructionDefaultRolePermissions::permissionSlugsForRole('super_admin');

        $this->assertCount(62, $draft);
        $this->assertCount(62, $survey);
        $this->assertCount(62, $driver);
        $this->assertCount(110, $account);
        $this->assertCount(129, $seniorSurvey);
        $this->assertSame($seniorSurvey, $seniorSurveyAlias);
        $this->assertSame([], ConstructionDefaultRolePermissions::excludedPermissionSlugsForRole('senior_survey_men'));
        $this->assertCount(177, $manager);
        $this->assertCount(177, $projectAdmin);
        $this->assertCount(177, $admin);
        $this->assertCount(177, $superAdmin);

        // Draft Man, Surveyor & Driver: Overview + Project Lifecycle only (62)
        foreach ([$draft, $survey, $driver] as $slugs) {
            $this->assertContains('dashboard.view', $slugs);
            $this->assertContains('super_admin.create', $slugs);
            $this->assertContains('project.create', $slugs);
            $this->assertContains('drafting.manage', $slugs);
            $this->assertContains('survey_plan.manage', $slugs);
            $this->assertNotContains('attendance.view', $slugs);
            $this->assertNotContains('billing.view', $slugs);
            $this->assertNotContains('vehicle.view', $slugs);
            $this->assertNotContains('vehicle.trip.start', $slugs);
            $this->assertNotContains('fuel_entry.view', $slugs);
            $this->assertNotContains('equipment_tracking.manage', $slugs);
            $this->assertNotContains('employee.view', $slugs);
            $this->assertNotContains('material.view', $slugs);
            $this->assertNotContains('vendor.view', $slugs);
        }

        // Senior Survey Men: Overview + Project Lifecycle (incl. project.create) + Fleet & Equipment + Materials & Procurement (129)
        $this->assertContains('dashboard.view', $seniorSurvey);
        $this->assertContains('project.create', $seniorSurvey);
        $this->assertContains('project.manage', $seniorSurvey);
        $this->assertContains('vehicle.view', $seniorSurvey);
        $this->assertContains('fuel_entry.view', $seniorSurvey);
        $this->assertContains('equipment.manage', $seniorSurvey);
        $this->assertContains('vendor.manage', $seniorSurvey);
        $this->assertContains('material_stock.manage', $seniorSurvey);
        $this->assertNotContains('attendance.view', $seniorSurvey);
        $this->assertNotContains('attendance.manage', $seniorSurvey);
        $this->assertNotContains('billing.view', $seniorSurvey);
        $this->assertNotContains('document.manage', $seniorSurvey);
        $this->assertNotContains('handover.manage', $seniorSurvey);
        $this->assertNotContains('employee.view', $seniorSurvey);
        $this->assertNotContains('client.view', $seniorSurvey);
        $this->assertNotContains('role.view', $seniorSurvey);
        $this->assertNotContains('role.assign_permissions', $seniorSurvey);

        // Account: Overview + Project Lifecycle + Attendance & HR + Finance & Closure + Foundation (110)
        $this->assertContains('attendance.view', $account);
        $this->assertContains('billing_invoice.manage', $account);
        $this->assertContains('document.manage', $account);
        $this->assertContains('client.manage', $account);
        $this->assertContains('employee.manage', $account);
        $this->assertContains('role.assign_permissions', $account);
        $this->assertNotContains('vehicle.view', $account);
        $this->assertNotContains('equipment.view', $account);
        $this->assertNotContains('vendor.view', $account);
        $this->assertNotContains('material_stock.manage', $account);

        // Manager / Project Admin / Admin / Super Admin include all 7 modules (177)
        $this->assertContains('vendor.manage', $manager);
        $this->assertContains('material_stock.manage', $manager);
        $this->assertContains('vehicle.manage', $manager);
        $this->assertContains('attendance.manage', $manager);
        $this->assertContains('billing.manage', $manager);
        $this->assertNotContains('company.manage', $manager);

        // Existing non-matrix roles stay out of matrix overrides
        $this->assertTrue(ConstructionDefaultRolePermissions::hasDefaultMatrixForRole('account'));
        $this->assertTrue(ConstructionDefaultRolePermissions::hasDefaultMatrixForRole('manager'));
        $this->assertTrue(ConstructionDefaultRolePermissions::hasDefaultMatrixForRole('senior_survey_men'));
        $this->assertFalse(ConstructionDefaultRolePermissions::hasDefaultMatrixForRole('review_approver'));
        $this->assertFalse(ConstructionDefaultRolePermissions::hasDefaultMatrixForRole('site_employee'));
    }

    public function test_role_model_treats_account_and_manager_as_default_system_roles(): void
    {
        foreach (['account', 'manager', 'draft_person', 'surveyor', 'vehicle_driver', 'project_admin', 'admin', 'super_admin'] as $slug) {
            $role = new Role(['slug' => $slug, 'is_default' => false]);
            $this->assertTrue($role->isDefaultRole(), "Role slug '{$slug}' must be treated as a default role");
        }
    }

    public function test_super_admin_permission_seeder_contains_all_177_matrix_slugs_and_syncs_templates(): void
    {
        $seederPath = database_path('seeders/SuperAdminPermissionSeeder.php');
        $content = file_get_contents($seederPath);

        foreach (ConstructionDefaultRolePermissions::allCanonicalSlugs() as $slug) {
            $this->assertStringContainsString("'{$slug}'", $content, "SuperAdminPermissionSeeder missing canonical slug '{$slug}'");
        }

        $this->assertStringContainsString('syncGlobalTemplateRolePermissions', $content);

        $permSeeder = file_get_contents(database_path('seeders/PermissionSeeder.php'));
        $this->assertStringContainsString('syncGlobalTemplateRolePermissions', $permSeeder);
    }

    public function test_company_role_provisioning_service_and_company_creation_wire_account_manager_and_matrix(): void
    {
        $service = file_get_contents(app_path('Services/Construction/CompanyRoleProvisioningService.php'));
        $this->assertStringContainsString("'account' => 'Account'", $service);
        $this->assertStringContainsString("'manager' => 'Manager'", $service);
        $this->assertStringContainsString('ConstructionDefaultRolePermissions', $service);
        $this->assertStringContainsString('syncGlobalTemplateRolePermissions', $service);
        $this->assertStringContainsString('syncCompanyDefaultRoles', $service);
        $this->assertStringContainsString('wasRecentlyCreated', $service);

        $companyController = file_get_contents(app_path('Http/Controllers/SuperAdmin/Construction/CompanyController.php'));
        $this->assertStringContainsString('provisionCompanyRoles', $companyController);

        $companyApi = file_get_contents(app_path('Http/Controllers/Api/CompanyApiController.php'));
        $this->assertStringContainsString('provisionCompanyRoles', $companyApi);
    }
}
