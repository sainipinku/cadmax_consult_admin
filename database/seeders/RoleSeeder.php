<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Construction\CompanyRoleProvisioningService;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $creatorId = SuperAdmin::value('id') ?: 1;

        $defaultRoles = [
            'member' => 'Member',
            'super_admin' => 'Super Admin',
            'project_admin' => 'Project Admin',
            'admin' => 'Admin',
            'senior_survey_men' => 'Senior Survey Men',
            'manager' => 'Manager',
            'account' => 'Account',
            'surveyor' => 'Surveyor',
            'draft_person' => 'Draft Person',
            'vehicle_driver' => 'Vehicle Driver',
            'review_approver' => 'Review Approver',
            'site_employee' => 'Site Employee',
        ];

        foreach ($defaultRoles as $slug => $name) {
            $role = Role::withTrashed()->where('slug', $slug)->first();

            $data = [
                'name' => $name,
                'status' => 1,
                'is_default' => 1,
                'super_admin_id' => null,
                'created_by' => $creatorId,
            ];

            if ($role) {
                if ($role->trashed()) {
                    $role->restore();
                }
                $role->update($data);
            } else {
                Role::create(array_merge(['slug' => $slug], $data));
            }
        }

        if (Permission::count() === 0) {
            $this->call(PermissionSeeder::class);
        }

        if (class_exists(CompanyRoleProvisioningService::class)) {
            $provisioning = app(CompanyRoleProvisioningService::class);
            $provisioning->syncGlobalTemplateRolePermissions(false);
            $provisioning->syncAllSuperAdminAndAdminPermissions();
        }

        $this->command?->info('Default system roles (including Senior Survey Men) created/updated successfully!');
    }
}