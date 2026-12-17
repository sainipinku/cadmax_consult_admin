<?php

namespace Database\Seeders;

use App\Models\ConstructionRole;
use App\Models\Permission;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds notification management permissions for the SuperAdmin outer sidebar
 * and project-level Notifications tab, and grants them to all Super Admin roles.
 */
class NotificationPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            [
                'name' => 'View Notification Settings',
                'slug' => 'notification.view',
                'module' => 'Overview',
                'description' => 'View dynamic notification controls across all projects and project tabs',
            ],
            [
                'name' => 'Manage Notification Settings',
                'slug' => 'notification.manage',
                'module' => 'Overview',
                'description' => 'Enable or disable dynamic notifications for all projects or individual projects',
            ],
        ];

        $permissionIds = [];
        foreach ($permissions as $permData) {
            $perm = Permission::updateOrCreate(['slug' => $permData['slug']], $permData);
            $permissionIds[] = (int) $perm->id;
        }

        $superAdminRoles = ConstructionRole::whereIn('slug', ['super_admin', 'superadmin'])->get();
        if ($superAdminRoles->isEmpty()) {
            $superAdminRoles = collect([
                ConstructionRole::firstOrCreate(
                    ['slug' => 'super_admin', 'company_id' => null],
                    [
                        'name' => 'Super Admin',
                        'description' => 'Full System Access',
                        'is_system_role' => true,
                        'status' => 'active',
                    ]
                ),
            ]);
        }

        $now = now();
        foreach ($superAdminRoles as $role) {
            foreach ($permissionIds as $permId) {
                DB::table('construction_role_permissions')->updateOrInsert(
                    [
                        'role_id' => $role->id,
                        'permission_id' => $permId,
                    ],
                    [
                        'surface' => 'both',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }

        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
    }
}
