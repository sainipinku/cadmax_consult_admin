<?php

namespace App\Support;

/**
 * Single source of truth for the default construction ERP role-to-module permission matrix.
 * Shared across permission seeders and new company/SuperAdmin provisioning.
 */
class ConstructionDefaultRolePermissions
{
    public const ALL_MODULES = [
        'Overview',
        'Foundation',
        'Project Lifecycle',
        'Fleet & Equipment',
        'Materials & Procurement',
        'Attendance & HR',
        'Finance & Closure',
    ];

    /**
     * Canonical non-tenant permission slugs grouped by their 7 modules (177 total).
     *
     * @return array<string, array<int, string>>
     */
    public static function modulePermissionSlugs(): array
    {
        return [
            'Overview' => [
                'dashboard.view',
                'dashboard.export',
                'audit_log.view',
                'super_admin.view',
                'super_admin.manage',
                'super_admin.create',
                'super_admin.edit',
                'super_admin.delete',
                'super_admin.change_password',
                'super_admin.emulate',
            ],
            'Foundation' => [
                'employee.view',
                'employee.create',
                'employee.edit',
                'employee.delete',
                'employee.manage',
                'employee.emulate',
                'client.view',
                'client.create',
                'client.edit',
                'client.delete',
                'client.manage',
                'role.view',
                'role.create',
                'role.edit',
                'role.delete',
                'role.assign_permissions',
                'role.manage',
            ],
            'Project Lifecycle' => [
                'project.view',
                'project.create',
                'project.edit',
                'project.delete',
                'project.manage',
                'project_budget.approve',
                'project_team.view',
                'project_team.create',
                'project_team.edit',
                'project_team.delete',
                'project_team.manage',
                'survey_plan.view',
                'survey_plan.create',
                'survey_plan.edit',
                'survey_plan.delete',
                'survey_plan.manage',
                'survey.view',
                'survey.create',
                'survey.edit',
                'survey.delete',
                'survey.submit',
                'survey_submission.review',
                'survey_submission.approve',
                'survey_submission.reject',
                'drafting.view',
                'drafting.create',
                'drafting.edit',
                'drafting.delete',
                'drafting.manage',
                'drawing_approval.view',
                'drawing_approval.create',
                'drawing_approval.edit',
                'drawing_approval.delete',
                'drawing_approval.approve',
                'drawing_approval.manage',
                'drawing_approval.assign_admin',
                'execution.view',
                'execution.task.view',
                'execution.create',
                'execution.edit',
                'execution.delete',
                'execution.task.update',
                'execution.manage',
                'execution_task.manage',
                'task.manage',
                'dpr.view',
                'dpr.create',
                'dpr.edit',
                'dpr.delete',
                'dpr.submit',
                'dpr.review',
                'dpr.manage',
            ],
            'Fleet & Equipment' => [
                'vehicle.view',
                'vehicle.create',
                'vehicle.edit',
                'vehicle.delete',
                'vehicle.manage',
                'vehicle_assignment.manage',
                'vehicle_tracking.view',
                'vehicle_tracking.manage',
                'vehicle.trip.start',
                'vehicle.trip.end',
                'vehicle.location.update',
                'fuel_entry.view',
                'fuel_entry.details',
                'fuel_entry.verify',
                'fuel_entry.export',
                'fuel_entry.create',
                'fuel_entry.edit',
                'fuel_entry.delete',
                'equipment_category.view',
                'equipment_category.create',
                'equipment_category.edit',
                'equipment_category.delete',
                'equipment_category.manage',
                'equipment.view',
                'equipment.create',
                'equipment.edit',
                'equipment.delete',
                'equipment.manage',
                'equipment_allocation.view',
                'equipment_allocation.manage',
                'equipment_usage.manage',
                'equipment_tracking.view',
                'equipment_tracking.manage',
            ],
            'Materials & Procurement' => [
                'vendor.view',
                'vendor.create',
                'vendor.edit',
                'vendor.delete',
                'vendor.manage',
                'material.view',
                'material.create',
                'material.edit',
                'material.delete',
                'material.manage',
                'purchase_request.view',
                'purchase_request.create',
                'purchase_request.edit',
                'purchase_request.delete',
                'purchase_request.review',
                'purchase_request.manage',
                'purchase_order.view',
                'purchase_order.create',
                'purchase_order.edit',
                'purchase_order.delete',
                'purchase_order.manage',
                'material_receipt.view',
                'material_receipt.create',
                'material_receipt.edit',
                'material_receipt.delete',
                'material_receipt.manage',
                'material_issue.view',
                'material_issue.create',
                'material_issue.edit',
                'material_issue.delete',
                'material_issue.manage',
                'material_stock.view',
                'material_stock.update',
                'material_stock.manage',
            ],
            'Attendance & HR' => [
                'attendance.view',
                'attendance.details',
                'attendance.map_view',
                'attendance.mark',
                'attendance.edit',
                'attendance.review',
                'attendance.export',
                'attendance.delete',
                'attendance.manage',
            ],
            'Finance & Closure' => [
                'billing.view',
                'billing.create',
                'billing.edit',
                'billing.delete',
                'billing.manage',
                'billing_invoice.view',
                'billing_invoice.create',
                'billing_invoice.edit',
                'billing_invoice.manage',
                'billing_payment.create',
                'billing_payment.manage',
                'handover.view',
                'handover.create',
                'handover.edit',
                'handover.delete',
                'handover.manage',
                'project_closure.manage',
                'document.view',
                'document.create',
                'document.delete',
                'document.manage',
                'activity_log.view',
            ],
        ];
    }

    /**
     * Allowed module names per default system role slug.
     *
     * @return array<string, array<int, string>>
     */
    public static function roleModulesMap(): array
    {
        return [
            'draft_person' => ['Overview', 'Project Lifecycle'],
            'surveyor' => ['Overview', 'Project Lifecycle'],
            'vehicle_driver' => ['Overview', 'Project Lifecycle', 'Fleet & Equipment'],
            'account' => ['Overview', 'Project Lifecycle', 'Attendance & HR', 'Finance & Closure', 'Foundation'],
            'manager' => self::ALL_MODULES,
            'project_admin' => self::ALL_MODULES,
            'admin' => self::ALL_MODULES,
            'senior_survey_men' => self::ALL_MODULES,
            'super_admin' => self::ALL_MODULES,
            'superadmin' => self::ALL_MODULES,
        ];
    }

    /**
     * Per-role excluded canonical permission slugs (removed from module defaults).
     *
     * @return array<string, array<int, string>>
     */
    public static function roleExcludedSlugsMap(): array
    {
        return [
            'senior_survey_men' => ['project.create'],
        ];
    }

    /**
     * Return excluded permission slugs for a given role slug.
     *
     * @return array<int, string>
     */
    public static function excludedPermissionSlugsForRole(string $roleSlug): array
    {
        return self::roleExcludedSlugsMap()[self::normalizeSlug($roleSlug)] ?? [];
    }

    /**
     * Determine whether a role slug is governed by the default role-module permission matrix.
     */
    public static function hasDefaultMatrixForRole(string $roleSlug): bool
    {
        return array_key_exists(self::normalizeSlug($roleSlug), self::roleModulesMap());
    }

    /**
     * Return all allowed permission slugs for a given role slug under the default matrix.
     *
     * @return array<int, string>
     */
    public static function permissionSlugsForRole(string $roleSlug): array
    {
        $normalized = self::normalizeSlug($roleSlug);
        $modules = self::roleModulesMap()[$normalized] ?? [];
        if ($modules === []) {
            return [];
        }

        $catalog = self::modulePermissionSlugs();
        $slugs = [];
        foreach ($modules as $module) {
            if (isset($catalog[$module])) {
                array_push($slugs, ...$catalog[$module]);
            }
        }

        $unique = array_values(array_unique($slugs));
        $excluded = self::excludedPermissionSlugsForRole($normalized);
        if ($excluded !== []) {
            $unique = array_values(array_diff($unique, $excluded));
        }

        return $unique;
    }

    /**
     * Return all 177 unique canonical permission slugs across all 7 modules.
     *
     * @return array<int, string>
     */
    public static function allCanonicalSlugs(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::modulePermissionSlugs()))));
    }

    protected static function normalizeSlug(string $slug): string
    {
        $normalized = strtolower(trim($slug));

        return match ($normalized) {
            'senior-survey-men',
            'senior_survey_man',
            'senior-survey-man',
            'senior survey men',
            'senior survey man' => 'senior_survey_men',
            default => $normalized,
        };
    }
}
