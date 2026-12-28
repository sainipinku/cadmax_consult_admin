<?php

namespace App\Http\Controllers\SuperAdmin\Construction;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\ConstructionActivityLog;
use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\ClientPayment;
use App\Models\Company;
use App\Models\DailyProgressReport;
use App\Models\DraftingJob;
use App\Models\ConstructionEquipment;
use App\Models\EquipmentAllocation;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptItem;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\SurveyPlan;
use App\Models\SurveyPlanMember;
use App\Models\SurveySubmission;
use App\Models\ExecutionTask;
use App\Models\ConstructionVehicle;
use App\Models\VehicleAssignment;
use App\Models\VehicleLocationPing;
use App\Models\Member;
use App\Models\SuperAdmin;
use App\Services\Performance\ReferenceCatalogCache;
use App\Support\Construction\ProjectPortfolioClassifier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use ResolvesConstructionActor;

    public function index(Request $request): Response
    {
        $now = Carbon::now();
        $monthStart = $now->copy()->startOfMonth();
        $today = $now->copy()->toDateString();

        $actor = $this->constructionActor();
        $isProjectOwner = $this->isProjectOwner($actor);
        $ownedCompanyIds = $this->getOwnedCompanyIds($actor);
        $excludedCompanyIds = $actor instanceof SuperAdmin ? $this->getOtherSuperAdminCompanyIds($actor) : collect();
        $accessibleBaseIds = $this->getAccessibleProjectIds($actor);

        $requestedCompanyId = $request->query('company_id') ?: $request->query('id');
        $effectiveCompanyId = $isProjectOwner
            ? ($requestedCompanyId ? (int) $requestedCompanyId : null)
            : $this->getAccessibleCompanyId($actor);

        // 1. Projects scoping (every SuperAdmin including Project Owner stays scoped to their own accessible projects)
        $projectsQuery = Project::whereIn('id', $accessibleBaseIds);
        if ($effectiveCompanyId) {
            if ($excludedCompanyIds->contains($effectiveCompanyId)) {
                $projectsQuery->whereRaw('1 = 0');
            } else {
                $projectsQuery->where('company_id', $effectiveCompanyId);
            }
        }
        $accessibleProjectIds = $projectsQuery->pluck('id');

        $projects = Project::with(['company', 'client', 'latestBudget'])
            ->whereIn('id', $accessibleProjectIds)
            ->latest()
            ->take(8)
            ->get();

        $dashVer = ReferenceCatalogCache::instance()->constructionDashboardVersion();
        $authVer = ReferenceCatalogCache::instance()->authGlobalVersion();
        $statsCacheKey = 'perf:sa_dash:stats:' . $dashVer . ':' . $authVer . ':' . $today . ':' . md5(json_encode([
            $accessibleProjectIds->all(),
            $effectiveCompanyId,
            $isProjectOwner,
            $actor?->getMorphClass(),
            $actor?->getKey(),
        ]));

        $stats = Cache::remember($statsCacheKey, 120, function () use (
            $accessibleProjectIds,
            $effectiveCompanyId,
            $excludedCompanyIds,
            $ownedCompanyIds,
            $isProjectOwner,
            $actor,
            $today,
            $monthStart,
            $now
        ): array {
            $allProjects = Project::whereIn('id', $accessibleProjectIds)->get(['id', 'status', 'current_stage']);

            $projectBuckets = ProjectPortfolioClassifier::summarize($allProjects);
            $totalProjects = $projectBuckets['total'];
            $runningProjects = $projectBuckets['running'];
            $completedProjects = $projectBuckets['completed'];
            $pendingProjects = $projectBuckets['pending'];

            $membersQuery = Member::query();
            if ($effectiveCompanyId && !$excludedCompanyIds->contains($effectiveCompanyId)) {
                $company = Company::find($effectiveCompanyId);
                $companySuperAdminIds = SuperAdmin::where('company_id', $effectiveCompanyId)->pluck('id')->toArray();
                $teamMemberIds = \App\Models\ProjectTeamMember::whereIn('project_id', $accessibleProjectIds)->pluck('member_id')->toArray();

                $membersQuery->where(function ($q) use ($company, $companySuperAdminIds, $teamMemberIds, $actor) {
                    if (!empty($companySuperAdminIds)) {
                        $q->whereIn('created_by', $companySuperAdminIds);
                    }
                    if ($company) {
                        $q->orWhere('company_name', $company->name);
                        if (!empty($company->legal_name)) {
                            $q->orWhere('company_name', $company->legal_name);
                        }
                    }
                    if (!empty($teamMemberIds)) {
                        $q->orWhereIn('id', $teamMemberIds);
                    }
                    if ($actor) {
                        $q->orWhere('created_by', $actor->getKey());
                    }
                });
            } else {
                $ownedMemberIds = $this->getOwnedMemberIds($actor, $ownedCompanyIds);
                $teamMemberIds = \App\Models\ProjectTeamMember::whereIn('project_id', $accessibleProjectIds)->pluck('member_id');
                $scopedMemberIds = $ownedMemberIds->merge($teamMemberIds)->unique()->values();
                $membersQuery->whereIn('id', $scopedMemberIds);
            }
            $totalEmployees = (clone $membersQuery)->count();
            $activeEmployees = (clone $membersQuery)->where(fn($q) => $q->where('status', 1)->orWhere('status', 'active'))->count();

            $vehiclesQuery = ConstructionVehicle::query();
            if ($effectiveCompanyId && !$excludedCompanyIds->contains($effectiveCompanyId)) {
                $companySuperAdminIds = SuperAdmin::where('company_id', $effectiveCompanyId)->pluck('id')->toArray();
                $vehiclesQuery->where(function ($q) use ($effectiveCompanyId, $accessibleProjectIds, $companySuperAdminIds) {
                    if ($accessibleProjectIds->isNotEmpty()) {
                        $q->whereIn('project_id', $accessibleProjectIds);
                    } else {
                        $q->whereHas('project', fn($pq) => $pq->where('company_id', $effectiveCompanyId));
                    }
                    if (!empty($companySuperAdminIds)) {
                        $q->orWhere(function ($sq) use ($companySuperAdminIds) {
                            $sq->where('created_by_type', SuperAdmin::class)
                               ->whereIn('created_by_id', $companySuperAdminIds);
                        });
                    }
                });
            } else {
                $vehiclesQuery->whereIn('project_id', $accessibleProjectIds);
            }
            $vehicleRows = $vehiclesQuery->get(['id', 'status']);
            $totalVehicles = $vehicleRows->count();
            $activeVehicles = $vehicleRows->whereIn('status', ['active', 'assigned', 'in_use'])->count();
            $vehicleIds = $vehicleRows->pluck('id');

            $equipmentQuery = ConstructionEquipment::query();
            if ($effectiveCompanyId && !$excludedCompanyIds->contains($effectiveCompanyId)) {
                $companySuperAdminIds = SuperAdmin::where('company_id', $effectiveCompanyId)->pluck('id')->toArray();
                $equipmentQuery->where(function ($q) use ($effectiveCompanyId, $accessibleProjectIds, $companySuperAdminIds) {
                    if ($accessibleProjectIds->isNotEmpty()) {
                        $q->whereIn('project_id', $accessibleProjectIds);
                    } else {
                        $q->whereHas('project', fn($pq) => $pq->where('company_id', $effectiveCompanyId));
                    }
                    if (!empty($companySuperAdminIds)) {
                        $q->orWhere(function ($sq) use ($companySuperAdminIds) {
                            $sq->where('created_by_type', SuperAdmin::class)
                               ->whereIn('created_by_id', $companySuperAdminIds);
                        });
                    }
                });
            } else {
                $equipmentQuery->whereIn('project_id', $accessibleProjectIds);
            }
            $equipmentIds = $equipmentQuery->pluck('id');
            $totalEquipment = $equipmentIds->count();
            $allocatedEquipment = $equipmentIds->isNotEmpty()
                ? EquipmentAllocation::whereIn('equipment_id', $equipmentIds)
                    ->where('status', 'active')
                    ->distinct()
                    ->count('equipment_id')
                : 0;

            $accessibleClientIds = $this->getAccessibleClientIds($actor);
            $clientsQuery = Client::whereIn('id', $accessibleClientIds);
            if ($effectiveCompanyId) {
                $clientsQuery->where('company_id', $effectiveCompanyId);
            }
            $clientAgg = $clientsQuery->selectRaw("
                COUNT(*) as total_clients,
                SUM(CASE WHEN client_type = 'company' THEN 1 ELSE 0 END) as company_clients,
                SUM(CASE WHEN client_type = 'government' THEN 1 ELSE 0 END) as govt_clients
            ")->first();
            $totalClients = (int) ($clientAgg->total_clients ?? 0);
            $companyClients = (int) ($clientAgg->company_clients ?? 0);
            $govtClients = (int) ($clientAgg->govt_clients ?? 0);

            $attendanceQuery = AttendanceRecord::query();
            if ($accessibleProjectIds->isNotEmpty()) {
                $attendanceQuery->whereIn('project_id', $accessibleProjectIds);
            } elseif ($effectiveCompanyId && !$excludedCompanyIds->contains($effectiveCompanyId)) {
                $attendanceMemberIds = (clone $membersQuery)->pluck('id');
                if ($attendanceMemberIds->isNotEmpty()) {
                    $attendanceQuery->whereIn('member_id', $attendanceMemberIds);
                } else {
                    $attendanceQuery->whereRaw('1 = 0');
                }
            } else {
                $attendanceQuery->whereRaw('1 = 0');
            }
            $monthStartStr = $monthStart->toDateString();
            $attendanceAgg = (clone $attendanceQuery)->selectRaw("
                SUM(CASE WHEN attendance_date = ? THEN 1 ELSE 0 END) as today_attendance,
                SUM(CASE WHEN attendance_date = ? AND status = 'approved' THEN 1 ELSE 0 END) as present_today,
                SUM(CASE WHEN status IN ('pending', 'submitted') THEN 1 ELSE 0 END) as pending_attendance,
                SUM(CASE WHEN attendance_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as attendance_this_month
            ", [$today, $today, $monthStartStr, $today])->first();
            $todayAttendance = (int) ($attendanceAgg->today_attendance ?? 0);
            $presentToday = (int) ($attendanceAgg->present_today ?? 0);
            $pendingAttendance = (int) ($attendanceAgg->pending_attendance ?? 0);
            $attendanceThisMonth = (int) ($attendanceAgg->attendance_this_month ?? 0);

            $surveyPlanIds = SurveyPlan::whereIn('project_id', $accessibleProjectIds)->pluck('id');
            $surveyTeams = $surveyPlanIds->count();
            $surveyTeamMembers = $surveyPlanIds->isNotEmpty()
                ? SurveyPlanMember::whereIn('survey_plan_id', $surveyPlanIds)->distinct()->count('member_id')
                : 0;

            $activeGPSVehicles = $vehicleIds->isNotEmpty()
                ? VehicleLocationPing::whereIn('vehicle_id', $vehicleIds)
                    ->whereBetween('created_at', [$now->copy()->subHours(24), $now])
                    ->distinct()
                    ->count('vehicle_id')
                : 0;
            $totalGPSPingsToday = $vehicleIds->isNotEmpty()
                ? VehicleLocationPing::whereIn('vehicle_id', $vehicleIds)
                    ->whereBetween('created_at', [$now->copy()->startOfDay(), $now])
                    ->count()
                : 0;

            $projectStageDistribution = $allProjects
                ->groupBy('current_stage')
                ->map(fn ($group) => $group->count())
                ->toArray();

            return [
                'projects' => [
                    'total' => $totalProjects,
                    'running' => $runningProjects,
                    'completed' => $completedProjects,
                    'pending' => $pendingProjects,
                ],
                'employees' => [
                    'total' => $totalEmployees,
                    'active' => $activeEmployees,
                ],
                'survey' => [
                    'teams' => $surveyTeams,
                    'members' => $surveyTeamMembers,
                ],
                'vehicles' => [
                    'total' => $totalVehicles,
                    'active' => $activeVehicles,
                ],
                'equipment' => [
                    'total' => $totalEquipment,
                    'allocated' => $allocatedEquipment,
                ],
                'clients' => [
                    'total' => $totalClients,
                    'company' => $companyClients,
                    'government' => $govtClients,
                ],
                'attendance' => [
                    'today' => $todayAttendance,
                    'presentToday' => $presentToday,
                    'pending' => $pendingAttendance,
                    'thisMonth' => $attendanceThisMonth,
                ],
                'gps' => [
                    'activeVehicles24h' => $activeGPSVehicles,
                    'pingsToday' => $totalGPSPingsToday,
                ],
                'stageDistribution' => $projectStageDistribution,

                'companies' => $isProjectOwner ? $ownedCompanyIds->count() : ($effectiveCompanyId ? 1 : 0),
                'clientsLegacy' => $totalClients,
                'projectsLegacy' => $totalProjects,
                'budgetPending' => (int) ($projectStageDistribution['budget_pending'] ?? 0),
                'teamAssigned' => (int) ($projectStageDistribution['team_assigned'] ?? 0),
                'surveyPlanned' => SurveyPlan::whereIn('project_id', $accessibleProjectIds)->whereIn('status', [SurveyPlan::STATUS_PLANNED, SurveyPlan::STATUS_IN_PROGRESS])->count(),
                'surveyApprovalsPending' => SurveySubmission::whereIn('project_id', $accessibleProjectIds)->where('status', SurveySubmission::STATUS_SUBMITTED)->count(),
                'draftingQueue' => DraftingJob::whereIn('project_id', $accessibleProjectIds)->whereIn('status', ['queued', 'in_progress'])->count(),
                'readyForConstruction' => (int) ($projectStageDistribution['ready_for_construction'] ?? 0),
                'executionTasks' => ExecutionTask::whereIn('project_id', $accessibleProjectIds)->count(),
                'dprPending' => DailyProgressReport::whereIn('project_id', $accessibleProjectIds)->where('status', 'submitted')->count(),
                'attendancePending' => $pendingAttendance,
            ];
        });

        // Live project portfolio: always fresh so counts never lag behind workflow changes.
        $livePortfolioProjects = Project::whereIn('id', $accessibleProjectIds)->get(['id', 'status', 'current_stage']);
        $liveStageDistribution = ProjectPortfolioClassifier::stageDistribution($livePortfolioProjects);
        $liveProjectBuckets = ProjectPortfolioClassifier::summarize($livePortfolioProjects);
        $stats['projects'] = $liveProjectBuckets;
        $stats['stageDistribution'] = $liveStageDistribution;
        $stats['projectsLegacy'] = $liveProjectBuckets['total'];
        $stats['budgetPending'] = (int) ($liveStageDistribution['budget_pending'] ?? 0);
        $stats['teamAssigned'] = (int) ($liveStageDistribution['team_assigned'] ?? 0);
        $stats['readyForConstruction'] = (int) ($liveStageDistribution['ready_for_construction'] ?? 0);

        // 10. Activity logs scoping
        $activityQuery = ConstructionActivityLog::with(['project'])->latest('created_at');
        if ($effectiveCompanyId && !$excludedCompanyIds->contains($effectiveCompanyId)) {
            $activityQuery->where(function ($q) use ($effectiveCompanyId, $accessibleProjectIds) {
                $q->where('company_id', $effectiveCompanyId);
                if ($accessibleProjectIds->isNotEmpty()) {
                    $q->orWhereIn('project_id', $accessibleProjectIds);
                }
            });
        } else {
            $activityQuery->where(function ($q) use ($accessibleProjectIds, $ownedCompanyIds) {
                $hasCondition = false;
                if ($accessibleProjectIds->isNotEmpty()) {
                    $q->orWhereIn('project_id', $accessibleProjectIds);
                    $hasCondition = true;
                }
                if ($ownedCompanyIds->isNotEmpty()) {
                    $q->orWhereIn('company_id', $ownedCompanyIds);
                    $hasCondition = true;
                }
                if (!$hasCondition) {
                    $q->whereRaw('1 = 0');
                }
            });
        }
        $recentActivity = $activityQuery->take(10)->get();

        return Inertia::render('SuperAdmin/Construction/Dashboard', [
            'stats' => $stats,
            'recentProjects' => $projects,
            'recentActivity' => $recentActivity,
            'companies' => $isProjectOwner ? Company::whereIn('id', $ownedCompanyIds)->orderBy('name')->get(['id', 'name']) : [],
            'selected_company_id' => $effectiveCompanyId,
            'is_project_owner' => $isProjectOwner,
            'projectStatusOptions' => [
                ['value' => 'planning', 'label' => 'Planning'],
                ['value' => 'survey', 'label' => 'Survey'],
                ['value' => 'finishing', 'label' => 'Finishing'],
                ['value' => 'handover', 'label' => 'Handover'],
                ['value' => 'completed', 'label' => 'Completed'],
            ],
        ]);
    }
}
