<?php

namespace Tests\Unit\Construction;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class NewProjectModalNavigationUnitTest extends TestCase
{
    public function test_shared_project_creation_trait_exists_and_is_used_by_super_admin_and_admin_controllers(): void
    {
        $traitPath = app_path('Http/Controllers/Concerns/HandlesConstructionProjectCreation.php');
        $this->assertFileExists($traitPath);

        $traitCode = file_get_contents($traitPath);
        $this->assertStringContainsString('public function createMeta(', $traitCode);
        $this->assertStringContainsString('public function nextProjectCode(', $traitCode);
        $this->assertStringContainsString('public function store(', $traitCode);
        $this->assertStringContainsString("admin.construction.projects.show", $traitCode);
        $this->assertStringContainsString("super.construction.projects.show", $traitCode);

        $superController = file_get_contents(app_path('Http/Controllers/SuperAdmin/Construction/ProjectController.php'));
        $adminController = file_get_contents(app_path('Http/Controllers/Admin/Construction/ProjectController.php'));

        $this->assertStringContainsString('HandlesConstructionProjectCreation', $superController);
        $this->assertStringContainsString('HandlesConstructionProjectCreation', $adminController);
    }

    public function test_super_and_admin_project_create_meta_and_store_routes_are_registered_with_permission_middleware(): void
    {
        foreach ([
            'super.construction.projects.create-meta' => 'GET',
            'super.construction.projects.next-code' => 'GET',
            'super.construction.projects.store' => 'POST',
            'admin.construction.projects.create-meta' => 'GET',
            'admin.construction.projects.next-code' => 'GET',
            'admin.construction.projects.current-ip-location' => 'GET',
            'admin.construction.projects.store' => 'POST',
        ] as $routeName => $expectedMethod) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Route [{$routeName}] must be registered");
            $this->assertContains($expectedMethod, $route->methods(), "Route [{$routeName}] must support {$expectedMethod}");
        }

        // Static create-meta route must be matched instead of /projects/{project} binding
        $superMetaRoute = Route::getRoutes()->getByName('super.construction.projects.create-meta');
        $adminMetaRoute = Route::getRoutes()->getByName('admin.construction.projects.create-meta');
        $this->assertSame('super/construction/projects/create-meta', $superMetaRoute->uri());
        $this->assertSame('admin/construction/projects/create-meta', $adminMetaRoute->uri());
        $this->assertContains('construction.permission:project.create', $superMetaRoute->gatherMiddleware());
        $this->assertContains('construction.permission:project.create', $adminMetaRoute->gatherMiddleware());

        $adminStoreRoute = Route::getRoutes()->getByName('admin.construction.projects.store');
        $this->assertContains('construction.permission:project.create', $adminStoreRoute->gatherMiddleware());
    }

    public function test_shared_new_project_modal_component_and_field_helpers_exist(): void
    {
        $modalPath = resource_path('js/Pages/Construction/Components/NewProjectModal.jsx');
        $this->assertFileExists($modalPath);

        $modalCode = file_get_contents($modalPath);
        $this->assertStringContainsString('New Project Registration', $modalCode);
        $this->assertStringContainsString('GoogleMapLocationSection', $modalCode);
        $this->assertStringContainsString('.projects.create-meta', $modalCode);
        $this->assertStringContainsString('.projects.next-code', $modalCode);
        $this->assertStringContainsString('.projects.store', $modalCode);
        $this->assertStringContainsString('routePrefix', $modalCode);
        $this->assertStringContainsString('openNewProjectModal', $modalCode);
    }

    public function test_super_admin_and_admin_layouts_open_add_project_popup_directly_on_click(): void
    {
        $superLayout = file_get_contents(resource_path('js/Pages/SuperAdmin/Layouts/AuthenticatedLayout.jsx'));
        $adminLayout = file_get_contents(resource_path('js/Pages/Admin/Layouts/AuthenticatedLayout.jsx'));
        $superDashboard = file_get_contents(resource_path('js/Pages/SuperAdmin/Construction/Dashboard.jsx'));
        $superIndex = file_get_contents(resource_path('js/Pages/SuperAdmin/Construction/Projects/Index.jsx'));
        $adminIndex = file_get_contents(resource_path('js/Pages/Admin/Construction/Projects/Index.jsx'));

        // Top nav "+ New Project" in SuperAdmin must open the modal directly instead of passively linking to index
        $this->assertStringNotContainsString(
            '<Link' . "\n" . '                                                    href={route("super.construction.projects.index")}',
            $superLayout,
            'SuperAdmin header New Project button must not be a plain Link without opening the popup'
        );
        $this->assertStringContainsString('NewProjectModal', $superLayout);
        $this->assertStringContainsString('New Project', $superLayout);
        $this->assertStringContainsString('openNewProjectModal', $superLayout);

        // Admin layout must also provide the "+ New Project" button opening NewProjectModal with admin.construction prefix
        $this->assertStringContainsString('NewProjectModal', $adminLayout);
        $this->assertStringContainsString('New Project', $adminLayout);
        $this->assertStringContainsString('admin.construction', $adminLayout);
        $this->assertStringContainsString('project.create', $adminLayout);

        // SuperAdmin Dashboard "Create Project" and "New Project" triggers should open the popup directly too
        $this->assertStringContainsString('openNewProjectModal', $superDashboard);

        // Both SuperAdmin and Admin Projects Index pages must wire New Project button to open the popup
        $this->assertStringContainsString('openNewProjectModal', $superIndex);
        $this->assertStringContainsString('New Project', $superIndex);
        $this->assertStringContainsString('@/Pages/SuperAdmin/Construction/Projects/Index', $adminIndex);
        $this->assertStringContainsString('variant="admin"', $adminIndex);
    }
}
