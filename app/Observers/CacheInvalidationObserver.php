<?php

namespace App\Observers;

use App\Models\ActionApprovalRequest;
use App\Models\ActivityLog;
use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionActivityLog;
use App\Models\ConstructionEquipment;
use App\Models\ConstructionRole;
use App\Models\ConstructionVehicle;
use App\Models\DailyProgressReport;
use App\Models\Department;
use App\Models\Designation;
use App\Models\DraftingJob;
use App\Models\DrawingApproval;
use App\Models\DrawingRevision;
use App\Models\Employee;
use App\Models\EmployeeLocation;
use App\Models\Equipment;
use App\Models\EquipmentAllocation;
use App\Models\ExecutionPlan;
use App\Models\ExecutionTask;
use App\Models\ExecutionTaskAssignee;
use App\Models\Job;
use App\Models\Material;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\ProjectTeamMember;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\SurveyPlan;
use App\Models\SurveyPlanMember;
use App\Models\SurveySubmission;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\Vehicle;
use App\Models\VehicleAssignment;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Central Eloquent lifecycle observer that keeps Redis reference, auth, and dashboard caches coherent.
 */
class CacheInvalidationObserver
{
    public function saved(Model $model): void
    {
        $this->invalidateForModel($model);
    }

    public function deleted(Model $model): void
    {
        $this->invalidateForModel($model);
    }

    public function restored(Model $model): void
    {
        $this->invalidateForModel($model);
    }

    private function invalidateForModel(Model $model): void
    {
        if ($model instanceof Department) {
            ReferenceCatalogCache::forgetDepartments();
            return;
        }

        if ($model instanceof Designation) {
            ReferenceCatalogCache::forgetDesignations();
            return;
        }

        if ($model instanceof Role) {
            ReferenceCatalogCache::forgetSystemRoles();
            Member::clearInstanceCacheForMember(null);
            return;
        }

        if ($model instanceof ConstructionRole || $model instanceof Permission) {
            ReferenceCatalogCache::forgetConstructionRoles();
            Member::clearInstanceCacheForMember(null);
            ConstructionAuthorizationService::clearInMemoryCaches();
            return;
        }

        if ($model instanceof MemberRoleAssignment) {
            $memberId = $model->member_id ? (int) $model->member_id : null;
            Member::clearInstanceCacheForMember($memberId);
            ReferenceCatalogCache::bumpAuthGlobalVersion();
            ConstructionAuthorizationService::clearInMemoryCaches();
            return;
        }

        if ($model instanceof Member) {
            Member::clearInstanceCacheForMember($model->getKey() ? (int) $model->getKey() : null);
            ReferenceCatalogCache::bumpAuthGlobalVersion();
            ReferenceCatalogCache::bumpGpsVersion();
            return;
        }

        if ($model instanceof EmployeeLocation) {
            ReferenceCatalogCache::bumpGpsVersion();
            return;
        }

        if ($model instanceof ActionApprovalRequest) {
            ReferenceCatalogCache::forgetDeleteApprovalRequests();
            ReferenceCatalogCache::bumpAuthGlobalVersion();
            return;
        }

        if ($model instanceof SiteSetting) {
            try {
                Cache::forget('site_settings');
                if (DB::transactionLevel() > 0) {
                    DB::afterCommit(static fn () => Cache::forget('site_settings'));
                }
            } catch (\Throwable) {
            }
            return;
        }

        if ($model instanceof Company || $model instanceof Client) {
            if ($model instanceof Company) {
                ReferenceCatalogCache::forgetCompanyNames();
            }
            ReferenceCatalogCache::bumpPublicCompaniesVersion();
            ReferenceCatalogCache::bumpConstructionDashboardVersion();
            return;
        }

        if ($model instanceof Job) {
            ReferenceCatalogCache::bumpPublicJobsVersion();
            return;
        }

        if ($model instanceof ActivityLog || $model instanceof ConstructionActivityLog) {
            ReferenceCatalogCache::bumpAuditFiltersVersion();
            return;
        }

        if ($model instanceof Project || $model instanceof ProjectTeamMember || $model instanceof ExecutionTaskAssignee || $model instanceof TaskAssignment || $model instanceof SurveyPlanMember) {
            ReferenceCatalogCache::bumpAuthGlobalVersion();
            ReferenceCatalogCache::bumpConstructionDashboardVersion();
            ConstructionAuthorizationService::clearInMemoryCaches();
            return;
        }

        if ($model instanceof Employee) {
            Member::clearInstanceCacheForMember($model->member_id ? (int) $model->member_id : null);
            ReferenceCatalogCache::bumpAuthGlobalVersion();
            ReferenceCatalogCache::bumpConstructionDashboardVersion();
            return;
        }

        if ($model instanceof ConstructionEquipment) {
            try {
                Cache::forget('sync:construction_equipments_to_master:global');
            } catch (\Throwable) {
            }
            ReferenceCatalogCache::bumpConstructionDashboardVersion();
            return;
        }

        if (
            $model instanceof SurveyPlan
            || $model instanceof SurveySubmission
            || $model instanceof DraftingJob
            || $model instanceof DrawingApproval
            || $model instanceof DrawingRevision
            || $model instanceof ExecutionPlan
            || $model instanceof ExecutionTask
            || $model instanceof Task
            || $model instanceof TaskAssignment
            || $model instanceof DailyProgressReport
            || $model instanceof AttendanceRecord
            || $model instanceof Material
            || $model instanceof ConstructionVehicle
            || $model instanceof Vehicle
            || $model instanceof Equipment
            || $model instanceof ProjectBudget
            || $model instanceof VehicleAssignment
            || $model instanceof EquipmentAllocation
        ) {
            ReferenceCatalogCache::bumpConstructionDashboardVersion();
            if ($model instanceof AttendanceRecord) {
                ReferenceCatalogCache::bumpGpsVersion();
            }
            if ($model instanceof DrawingApproval || $model instanceof DrawingRevision || $model instanceof DraftingJob) {
                ReferenceCatalogCache::bumpAuthGlobalVersion();
            }
        }
    }
}
