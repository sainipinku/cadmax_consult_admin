<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionEquipment;
use App\Models\ConstructionVehicle;
use App\Models\DailyProgressReport;
use App\Models\DraftingJob;
use App\Models\DrawingApproval;
use App\Models\Equipment;
use App\Models\EquipmentAllocation;
use App\Models\ExecutionPlan;
use App\Models\ExecutionTask;
use App\Models\ExecutionTaskAssignee;
use App\Models\Material;
use App\Models\MaterialStock;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\ProjectHandover;
use App\Models\ProjectTeamMember;
use App\Models\SurveyPlan;
use App\Models\SurveySubmission;
use App\Models\Vehicle;
use App\Models\VehicleAssignment;
use App\Models\Member;
use App\Services\Construction\SurveyDataService;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @tags Admin Dashboard
 */
class AdminDashboardApiController extends Controller
{
    use ResolvesConstructionActor;

    public function __construct(
        protected SurveyDataService $surveyData,
    ) {}

    /**
     * Admin Dashboard Overview & KPIs
     *
     * Aggregates project stages, equipment allocations, active teams, fleet status, and financial summaries for construction admins.
     */
    public function index(Request $request)
    {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();

        if ($actor === null && !Auth::guard('superadmin')->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        // SuperAdmin has full access to all projects.
        if (Auth::guard('superadmin')->check()) {
            $scopedProjectIds = Project::query()->pluck('id');
        } elseif ($actor instanceof Member && $actor->isAdmin()) {
            // Admin is scoped to their company, client, and team project assignments.
            $teamProjectIds = ProjectTeamMember::where(
                'member_id',
                $actor->getKey()
            )
                ->where('status', 'active')
                ->pluck('project_id');

            $scopedProjectIds = $teamProjectIds->toBase();

            if ($actor->company_id) {
                $scopedProjectIds = $scopedProjectIds->merge(
                    Project::where(
                        'company_id',
                        $actor->company_id
                    )->pluck('id')
                );
            }

            if ($actor->client_id) {
                $scopedProjectIds = $scopedProjectIds->merge(
                    Project::where(
                        'client_id',
                        $actor->client_id
                    )->pluck('id')
                );
            }

            $scopedProjectIds = $scopedProjectIds
                ->unique()
                ->values();

            // If the admin has no authorized project scope, deny access.
            // Request filters must never create an authorization scope.
            if ($scopedProjectIds->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: No authorized projects.',
                ], 403);
            }
        } else {
            // Normal field Member → forbidden.
            return response()->json([
                'success' => false,
                'message' => 'Forbidden.',
            ], 403);
        }

        // Request filters must ONLY narrow the authorized scope (intersection).
        // They can never expand beyond what the actor is authorized to see.
        if ($request->filled('company_id')) {
            $companyProjectIds = Project::where(
                'company_id',
                $request->company_id
            )->pluck('id');

            $scopedProjectIds = $scopedProjectIds
                ->intersect($companyProjectIds)
                ->values();
        }

        if ($request->filled('client_id')) {
            $clientProjectIds = Project::where(
                'client_id',
                $request->client_id
            )->pluck('id');

            $scopedProjectIds = $scopedProjectIds
                ->intersect($clientProjectIds)
                ->values();
        }

        $allProjectsQuery = Project::with([
            'company',
            'client',
            'latestBudget',
        ])
            ->whereIn('id', $scopedProjectIds);

        if ($request->filled('status')) {
            $allProjectsQuery->where(
                'status',
                $request->status
            );
        }

        $projects = $allProjectsQuery
            ->latest()
            ->get();

        if ($scopedProjectIds === null || $scopedProjectIds->isEmpty()) {
            try {
                $scopedProjectIds = Project::pluck('id');
            } catch (\Throwable $e) {
                report($e);
                $scopedProjectIds = collect([]);
            }
        }
        $projectIds = $projects->pluck('id');

        $companies = collect([]);
        $clients = collect([]);
        try {
            $companies = $this->buildCompanyStats($scopedProjectIds, $request);
            $clients = $this->buildClientStats($scopedProjectIds, $request);
        } catch (\Throwable $e) {
            report($e);
        }

        $stats = [];
        try {
            $stats = $this->buildStats($scopedProjectIds);
        } catch (\Throwable $e) {
            report($e);
        }
        $stats['assigned_projects_direct_count'] = $projects->count();

        $byStage = $projects->countBy('current_stage');
        $byPriority = $projects->countBy('priority');

        $byStatus = [
            'draft' => $projects->where('status', 'draft')->count(),
            'active' => $projects->where('status', 'active')->count(),
            'on_hold' => $projects->where('status', 'on_hold')->count(),
            'completed' => $projects->where('status', 'completed')->count(),
            'cancelled' => $projects->where('status', 'cancelled')->count(),
        ];

        $recentProjects = $projects->take(10);

        $recentProjects->loadMissing([
            'company',
            'client',
            'latestBudget',
            'teamMembers.role',
        ]);

        $attendanceToday = AttendanceRecord::whereIn(
            'project_id',
            $scopedProjectIds->all()
        )
            ->where(
                'attendance_date',
                now()->toDateString()
            )
            ->latest()
            ->take(50)
            ->get([
                'id',
                'project_id',
                'member_id',
                'attendance_type',
                'check_in_at',
                'check_out_at',
                'attendance_date',
                'status',
            ]);

        $recentDprs = DailyProgressReport::with([
            'project.company',
            'submittedBy',
        ])
            ->whereIn(
                'project_id',
                $scopedProjectIds->all()
            )
            ->latest('report_date')
            ->take(10)
            ->get();

        $pendingApprovals = [
            'survey_submissions' => collect([]),
            'drawing_approvals' => collect([]),
            'dpr_approvals' => collect([]),
            'attendance_approvals' => collect([]),
        ];
        try {
            $pendingApprovals = [
            'survey_submissions' => SurveySubmission::with([
                'surveyVisit.surveyPlan.project',
            ])
                ->whereIn(
                    'project_id',
                    $scopedProjectIds->all()
                )
                ->where('status',SurveySubmission::STATUS_SUBMITTED)
                ->latest('submitted_at')
                ->take(10)
                ->get(),

            'drawing_approvals' => DrawingApproval::with([
                'revision.draftingJob.project',
            ])
                ->whereIn(
                    'project_id',
                    $scopedProjectIds->all()
                )
                ->where('decision', 'pending')
                ->latest('requested_at')
                ->take(10)
                ->get(),

            'dpr_approvals' => DailyProgressReport::with([
                'project.company',
                'submittedBy',
            ])
                ->whereIn(
                    'project_id',
                    $scopedProjectIds->all()
                )
                ->where('status', 'submitted')
                ->latest('report_date')
                ->take(10)
                ->get(),

            'attendance_approvals' => AttendanceRecord::with([
                'project.company',
                'member',
            ])
                ->whereIn(
                    'project_id',
                    $scopedProjectIds->all()
                )
                ->where('status', 'pending')
                ->latest('attendance_date')
                ->take(10)
                ->get(),
        ];
        } catch (\Throwable $e) {
            report($e);
        }

        $teamPerformance = $this->buildTeamPerformance(
            $scopedProjectIds
        );

        $finance = $this->buildFinanceSummary(
            $scopedProjectIds
        );

        $inventory = $this->buildInventorySummary(
            $scopedProjectIds
        );

        return response()->json([
            'success' => true,
            'actor' => $actor ? [
                'id' => $actor->id,
                'name' => $actor->name,
                'email' => $actor->email,
                'company_id' => $actor->company_id ?? null,
                'client_id' => $actor->client_id ?? null,
                'role_names' => $actor->role_names ?? null,
            ] : null,
            'stats' => $stats,
            'breakdown' => [
                'by_status' => $byStatus,
                'by_stage' => $byStage,
                'by_priority' => $byPriority,
            ],
            'companies' => $companies,
            'clients' => $clients,
            'projects' => [
                'recent' => $recentProjects,
                'total_count' => $projects->count(),
            ],
            'today_attendance' => $attendanceToday,
            'recent_dprs' => $recentDprs,
            'pending_approvals' => $pendingApprovals,
            'team_performance' => $teamPerformance,
            'finance' => $finance,
            'inventory' => $inventory,
        ]);
    }

    private function buildStats($scopedProjectIds)
    {
        $projectIdsArr = $scopedProjectIds->all();

        if (empty($projectIdsArr)) {
            return [
                'total_projects' => 0,
                'active_projects' => 0,
                'completed_projects' => 0,
                'draft_projects' => 0,
                'on_hold_projects' => 0,
                'companies_count' => 0,
                'clients_count' => 0,
                'team_members_count' => 0,
                'survey_plans' => 0,
                'survey_pending_submissions' => 0,
                'drafting_queue' => 0,
                'drawing_approvals_pending' => 0,
                'execution_plans' => 0,
                'execution_tasks' => 0,
                'tasks_completed' => 0,
                'tasks_in_progress' => 0,
                'tasks_blocked' => 0,
                'dpr_pending_review' => 0,
                'attendance_pending_review' => 0,
                'materials_count' => 0,
                'vehicles_count' => 0,
                'equipment_count' => 0,
                'approved_budget_total' => 0,
                'estimated_budget_total' => 0,
            ];
        }

        sort($projectIdsArr);
        $dashVer = ReferenceCatalogCache::instance()->constructionDashboardVersion();
        $cacheKey = 'perf:api:admin_dash:stats:' . $dashVer . ':' . md5(json_encode($projectIdsArr));

        return Cache::remember($cacheKey, 120, function () use ($projectIdsArr): array {
            $projectAgg = Project::whereIn('id', $projectIdsArr)
                ->selectRaw("
                    COUNT(*) as total_projects,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_projects,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_projects,
                    SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_projects,
                    SUM(CASE WHEN status = 'on_hold' THEN 1 ELSE 0 END) as on_hold_projects,
                    COUNT(DISTINCT CASE WHEN company_id IS NOT NULL THEN company_id END) as companies_count,
                    COUNT(DISTINCT CASE WHEN client_id IS NOT NULL THEN client_id END) as clients_count
                ")
                ->first();

            $taskAgg = ExecutionTask::whereIn('project_id', $projectIdsArr)
                ->selectRaw("
                    COUNT(*) as execution_tasks,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as tasks_completed,
                    SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as tasks_in_progress,
                    SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) as tasks_blocked
                ")
                ->first();

            $budgetAgg = ProjectBudget::whereIn('project_id', $projectIdsArr)
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN status = 'approved' THEN approved_amount ELSE 0 END), 0) as approved_budget_total,
                    COALESCE(SUM(estimated_amount), 0) as estimated_budget_total
                ")
                ->first();

            return [
                'total_projects' => (int) ($projectAgg->total_projects ?? 0),
                'active_projects' => (int) ($projectAgg->active_projects ?? 0),
                'completed_projects' => (int) ($projectAgg->completed_projects ?? 0),
                'draft_projects' => (int) ($projectAgg->draft_projects ?? 0),
                'on_hold_projects' => (int) ($projectAgg->on_hold_projects ?? 0),
                'companies_count' => (int) ($projectAgg->companies_count ?? 0),
                'clients_count' => (int) ($projectAgg->clients_count ?? 0),

                'team_members_count' => ProjectTeamMember::whereIn('project_id', $projectIdsArr)
                    ->where('status', 'active')
                    ->distinct('member_id')
                    ->count('member_id'),

                'survey_plans' => SurveyPlan::whereIn('project_id', $projectIdsArr)->count(),

                'survey_pending_submissions' => SurveySubmission::whereIn('project_id', $projectIdsArr)
                    ->where('status', SurveySubmission::STATUS_SUBMITTED)
                    ->count(),

                'drafting_queue' => DraftingJob::whereIn('project_id', $projectIdsArr)
                    ->whereIn('status', ['queued', 'in_progress', 'submitted'])
                    ->count(),

                'drawing_approvals_pending' => DrawingApproval::whereIn('project_id', $projectIdsArr)
                    ->where('decision', 'pending')
                    ->count(),

                'execution_plans' => ExecutionPlan::whereIn('project_id', $projectIdsArr)->count(),
                'execution_tasks' => (int) ($taskAgg->execution_tasks ?? 0),
                'tasks_completed' => (int) ($taskAgg->tasks_completed ?? 0),
                'tasks_in_progress' => (int) ($taskAgg->tasks_in_progress ?? 0),
                'tasks_blocked' => (int) ($taskAgg->tasks_blocked ?? 0),

                'dpr_pending_review' => DailyProgressReport::whereIn('project_id', $projectIdsArr)
                    ->where('status', 'submitted')
                    ->count(),

                'attendance_pending_review' => AttendanceRecord::whereIn('project_id', $projectIdsArr)
                    ->where('status', 'pending')
                    ->count(),

                'materials_count' => Material::whereIn('project_id', $projectIdsArr)->count(),

                'vehicles_count' => ConstructionVehicle::whereIn('project_id', $projectIdsArr)->count(),

                'equipment_count' => ConstructionEquipment::whereIn('project_id', $projectIdsArr)->count(),

                'approved_budget_total' => (float) ($budgetAgg->approved_budget_total ?? 0),
                'estimated_budget_total' => (float) ($budgetAgg->estimated_budget_total ?? 0),
            ];
        });
    }

    private function buildCompanyStats(
        $scopedProjectIds,
        Request $request
    ) {
        $projectIdsArr = $scopedProjectIds->all();
        sort($projectIdsArr);
        $dashVer = ReferenceCatalogCache::instance()->constructionDashboardVersion();
        $filterCompanyId = $request->filled('company_id') ? (int) $request->company_id : 0;
        $cacheKey = 'perf:api:admin_dash:companies:' . $dashVer . ':' . $filterCompanyId . ':' . md5(json_encode($projectIdsArr));

        return Cache::remember($cacheKey, 120, function () use ($scopedProjectIds, $projectIdsArr, $request) {
            $companyIds = empty($projectIdsArr)
                ? collect()
                : Project::whereIn('id', $projectIdsArr)
                    ->whereNotNull('company_id')
                    ->distinct()
                    ->pluck('company_id');

            $query = Company::withCount([
                'projects' => function ($q) use ($projectIdsArr) {
                    $q->whereIn('id', $projectIdsArr);
                },
                'clients',
            ])
                ->withCount([
                    'projects as active_projects_count' => function ($q) use ($projectIdsArr) {
                        $q->whereIn('id', $projectIdsArr)
                            ->where('status', 'active');
                    },

                    'projects as completed_projects_count' => function ($q) use ($projectIdsArr) {
                        $q->whereIn('id', $projectIdsArr)
                            ->where('status', 'completed');
                    },
                ]);

            if (
                $companyIds->isNotEmpty()
                && !$request->filled('company_id')
            ) {
                $query->whereIn('id', $companyIds);
            }

            if ($request->filled('company_id')) {
                $query->where(
                    'id',
                    $request->company_id
                );
            }

            return $query
                ->latest()
                ->limit(20)
                ->get();
        });
    }

    private function buildClientStats(
        $scopedProjectIds,
        Request $request
    ) {
        $projectIdsArr = $scopedProjectIds->all();
        sort($projectIdsArr);
        $dashVer = ReferenceCatalogCache::instance()->constructionDashboardVersion();
        $filterClientId = $request->filled('client_id') ? (int) $request->client_id : 0;
        $cacheKey = 'perf:api:admin_dash:clients:' . $dashVer . ':' . $filterClientId . ':' . md5(json_encode($projectIdsArr));

        return Cache::remember($cacheKey, 120, function () use ($projectIdsArr, $request) {
            $clientIds = empty($projectIdsArr)
                ? collect()
                : Project::whereIn('id', $projectIdsArr)
                    ->whereNotNull('client_id')
                    ->distinct()
                    ->pluck('client_id');

            $query = Client::withCount([
                'projects' => function ($q) use ($projectIdsArr) {
                    $q->whereIn('id', $projectIdsArr);
                },
            ])
                ->withCount([
                    'projects as active_projects_count' => function ($q) use ($projectIdsArr) {
                        $q->whereIn('id', $projectIdsArr)
                            ->where('status', 'active');
                    },
                ])
                ->with('company:id,name');

            if (
                $clientIds->isNotEmpty()
                && !$request->filled('client_id')
            ) {
                $query->whereIn('id', $clientIds);
            }

            if ($request->filled('client_id')) {
                $query->where(
                    'id',
                    $request->client_id
                );
            }

            return $query
                ->latest()
                ->limit(20)
                ->get();
        });
    }

    private function buildTeamPerformance($scopedProjectIds)
    {
        $projectIdsArr = $scopedProjectIds->all();
        if (empty($projectIdsArr)) {
            return collect([]);
        }

        $members = Member::query()
            ->whereIn('id', function ($q) use ($projectIdsArr) {
                $q->select('member_id')
                    ->from('construction_project_team_members')
                    ->whereIn(
                        'project_id',
                        $projectIdsArr
                    )
                    ->where('status', 'active');
            })
            ->with([
                'projectTeamMembers' => function ($q) use ($projectIdsArr) {
                    $q->whereIn(
                        'project_id',
                        $projectIdsArr
                    )
                        ->with([
                            'project:id,name,project_code',
                            'role:id,name',
                        ]);
                },
            ])
            ->limit(50)
            ->get();

        $attendanceLast7 = AttendanceRecord::whereIn(
            'project_id',
            $projectIdsArr
        )
            ->where(
                'attendance_date',
                '>=',
                now()->subDays(7)->toDateString()
            )
            ->get()
            ->groupBy('member_id')
            ->map(fn ($rows) => [
                'days' => $rows->count(),
                'hours' => (float) $rows->sum('hours_worked'),
                'present' => $rows
                    ->where('attendance_type', 'present')
                    ->count(),
            ]);

        $tasksDoneLast7 = ExecutionTaskAssignee::whereIn(
            'project_id',
            $projectIdsArr
        )
            ->whereIn(
                'execution_task_id',
                function ($q) {
                    $q->select('id')
                        ->from('construction_execution_tasks')
                        ->where(
                            'updated_at',
                            '>=',
                            now()->subDays(7)
                        )
                        ->where('status', 'completed');
                }
            )
            ->where('status', 'active')
            ->get()
            ->groupBy('member_id')
            ->countBy(fn ($row) => $row->member_id);

        return $members
            ->map(function ($m) use (
                $attendanceLast7,
                $tasksDoneLast7
            ) {
                $a = $attendanceLast7->get(
                    $m->id,
                    [
                        'days' => 0,
                        'hours' => 0,
                        'present' => 0,
                    ]
                );

                return [
                    'member_id' => $m->id,
                    'name' => $m->name,
                    'phone' => $m->phone,
                    'profile_photo_url' => $m->profile_photo_url ?? null,
                    'assignments_count' => $m
                        ->projectTeamMembers
                        ->count(),

                    'assignments' => $m
                        ->projectTeamMembers
                        ->map(fn ($tm) => [
                            'project' => $tm->project?->only([
                                'id',
                                'name',
                                'project_code',
                            ]),
                            'role' => $tm->role?->only([
                                'id',
                                'name',
                            ]),
                            'is_primary' => (bool) $tm->is_primary,
                        ]),

                    'attendance_7d' => $a,

                    'tasks_completed_7d' => (int) (
                        $tasksDoneLast7[$m->id] ?? 0
                    ),
                ];
            })
            ->values();
    }

    private function buildFinanceSummary($scopedProjectIds)
    {
        $projectIdsArr = $scopedProjectIds->all();
        $empty = [
            'budget' => ['approved_total' => 0, 'estimated_total' => 0],
            'invoices' => ['count' => 0, 'total_amount' => 0, 'paid_amount' => 0, 'balance_due' => 0],
            'payments' => ['count' => 0, 'total_amount' => 0],
            'top_projects_by_budget' => [],
        ];

        $approvedBudgets = ProjectBudget::where(
            'status',
            'approved'
        )
            ->whereIn('project_id', $projectIdsArr)
            ->selectRaw(
                'COALESCE(SUM(approved_amount),0) as approved,
                 COALESCE(SUM(estimated_amount),0) as estimated'
            )
            ->first();

        $invoices = DB::table(
            'construction_client_invoices'
        )
            ->whereIn(
                'project_id',
                $projectIdsArr
            )
            ->selectRaw(
                'COUNT(*) as count,
                 COALESCE(SUM(total_amount),0) as total,
                 COALESCE(SUM(paid_amount),0) as paid,
                 COALESCE(SUM(balance_amount),0) as balance'
            )
            ->first();

        $payments = DB::table(
            'construction_client_payments'
        )
            ->whereIn(
                'project_id',
                $projectIdsArr
            )
            ->selectRaw(
                'COUNT(*) as count,
                 COALESCE(SUM(amount),0) as total'
            )
            ->first();

        $budgetsByProject = ProjectBudget::where(
            'construction_project_budgets.status',
            'approved'
        )
            ->whereIn(
                'construction_project_budgets.project_id',
                $projectIdsArr
            )
            ->join(
                'construction_projects',
                'construction_projects.id',
                '=',
                'construction_project_budgets.project_id'
            )
            ->selectRaw(
                'construction_projects.id as project_id,
                 construction_projects.name as project_name,
                 construction_projects.project_code,
                 SUM(
                     construction_project_budgets.approved_amount
                 ) as approved_budget'
            )
            ->groupBy([
                'construction_projects.id',
                'construction_projects.name',
                'construction_projects.project_code',
            ])
            ->latest('approved_budget')
            ->take(10)
            ->get();

        return [
            'budget' => [
                'approved_total' => (float) (
                    $approvedBudgets->approved ?? 0
                ),
                'estimated_total' => (float) (
                    $approvedBudgets->estimated ?? 0
                ),
            ],

            'invoices' => [
                'count' => (int) (
                    $invoices->count ?? 0
                ),
                'total_amount' => (float) (
                    $invoices->total ?? 0
                ),
                'paid_amount' => (float) (
                    $invoices->paid ?? 0
                ),
                'balance_due' => (float) (
                    $invoices->balance ?? 0
                ),
            ],

            'payments' => [
                'count' => (int) (
                    $payments->count ?? 0
                ),
                'total_amount' => (float) (
                    $payments->total ?? 0
                ),
            ],

            'top_projects_by_budget' => $budgetsByProject,
        ];
    }

    private function buildInventorySummary($scopedProjectIds)
    {
        $projectIdsArr = $scopedProjectIds->all();
        $empty = [
            'materials' => ['count' => 0, 'low_stock_count' => 0],
            'vehicles' => ['total' => 0, 'in_service' => 0, 'maintenance' => 0, 'out_of_service' => 0, 'active_assignments' => []],
            'equipment' => ['total' => 0, 'in_service' => 0, 'maintenance' => 0, 'out_of_service' => 0, 'active_allocations' => []],
            'handovers_count' => 0,
        ];

        $materials = DB::table(
            'construction_materials'
        )
            ->whereIn(
                'project_id',
                $projectIdsArr
            )
            ->selectRaw(
                'COUNT(*) as count'
            )
            ->first();

        $lowStock = DB::table(
            'construction_material_stocks'
        )
            ->join(
                'construction_materials',
                'construction_materials.id',
                '=',
                'construction_material_stocks.material_id'
            )
            ->whereIn(
                'construction_material_stocks.project_id',
                $projectIdsArr
            )
            ->where(
                'construction_material_stocks.on_hand_quantity',
                '<=',
                0
            )
            ->count();

        $vehicles = DB::table(
            'construction_vehicles'
        )
            ->whereIn(
                'project_id',
                $projectIdsArr
            )
            ->selectRaw(
                'COUNT(*) as total,
                 SUM(
                     CASE
                         WHEN status = "in_service"
                         THEN 1 ELSE 0
                     END
                 ) as in_service,
                 SUM(
                     CASE
                         WHEN status = "maintenance"
                         THEN 1 ELSE 0
                     END
                 ) as maintenance,
                 SUM(
                     CASE
                         WHEN status = "out_of_service"
                         THEN 1 ELSE 0
                     END
                 ) as out_of_service'
            )
            ->first();

        $equipment = DB::table(
            'construction_equipments'
        )
            ->whereIn(
                'project_id',
                $projectIdsArr
            )
            ->selectRaw(
                'COUNT(*) as total,
                 SUM(
                     CASE
                         WHEN status = "in_service"
                         THEN 1 ELSE 0
                     END
                 ) as in_service,
                 SUM(
                     CASE
                         WHEN status = "maintenance"
                         THEN 1 ELSE 0
                     END
                 ) as maintenance,
                 SUM(
                     CASE
                         WHEN status = "out_of_service"
                         THEN 1 ELSE 0
                     END
                 ) as out_of_service'
            )
            ->first();

        $activeVehicleAssignments = VehicleAssignment::with([
            'vehicle',
            'driver',
            'project:id,name',
        ])
            ->whereIn(
                'project_id',
                $projectIdsArr
            )
            ->where('status', 'active')
            ->latest()
            ->take(10)
            ->get();

        $activeEquipmentAllocations = EquipmentAllocation::with([
            'equipment',
            'assignedTo',
            'project:id,name',
        ])
            ->whereIn(
                'project_id',
                $projectIdsArr
            )
            ->whereNull('returned_at')
            ->latest()
            ->take(10)
            ->get();

        $handovers = ProjectHandover::whereIn(
            'project_id',
            $projectIdsArr
        )->count();

        return [
            'materials' => [
                'count' => (int) (
                    $materials->count ?? 0
                ),
                'low_stock_count' => (int) $lowStock,
            ],

            'vehicles' => [
                'total' => (int) (
                    $vehicles->total ?? 0
                ),
                'in_service' => (int) (
                    $vehicles->in_service ?? 0
                ),
                'maintenance' => (int) (
                    $vehicles->maintenance ?? 0
                ),
                'out_of_service' => (int) (
                    $vehicles->out_of_service ?? 0
                ),
                'active_assignments' => $activeVehicleAssignments,
            ],

            'equipment' => [
                'total' => (int) (
                    $equipment->total ?? 0
                ),
                'in_service' => (int) (
                    $equipment->in_service ?? 0
                ),
                'maintenance' => (int) (
                    $equipment->maintenance ?? 0
                ),
                'out_of_service' => (int) (
                    $equipment->out_of_service ?? 0
                ),
                'active_allocations' => $activeEquipmentAllocations,
            ],

            'handovers_count' => $handovers,
        ];
    }

    /**
     * Get Survey Configuration Defaults
     *
     * Inquires system defaults for survey shifts, site locations, total days, checklists, and supervisor templates.
     */
    public function surveyDefaults(Request $request)
    {
        if (!Auth::guard('superadmin')->check() && !($this->constructionActor()?->isAdmin() ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden.',
            ], 403);
        }

        try {
            $config = [
                'shift' => $this->surveyData->getShiftConfig(),
                'default_location' => $this->surveyData->getDefaultLocation(),
                'total_days' => $this->surveyData->getTotalSurveyDays(),
                'stepper_titles' => $this->surveyData->getStepperTitles(),
                'default_checklist' => $this->surveyData->getDefaultChecklistItems(),
                'supervisor_defaults' => $this->surveyData->getSupervisorDefaults(),
            ];

            return response()->json([
                'success' => true,
                'data' => $config,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load survey defaults.',
            ], 500);
        }
    }

    /**
     * Update Survey Configuration Defaults
     *
     * Modifies global survey settings, shifts, step titles, and site coordinate defaults.
     */
    public function updateSurveyDefaults(Request $request)
    {
        if (!Auth::guard('superadmin')->check() && !($this->constructionActor()?->isAdmin() ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden.',
            ], 403);
        }

        $validated = $request->validate([
            'shift' => ['nullable', 'array'],
            'shift.name' => ['nullable', 'string', 'max:100'],
            'shift.time' => ['nullable', 'string', 'max:100'],
            'shift.start_time' => ['nullable', 'string', 'max:20'],
            'shift.end_time' => ['nullable', 'string', 'max:20'],
            'default_location' => ['nullable', 'array'],
            'default_location.address' => ['nullable', 'string', 'max:500'],
            'default_location.latitude' => ['nullable', 'numeric'],
            'default_location.longitude' => ['nullable', 'numeric'],
            'total_days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'stepper_titles' => ['nullable', 'array', 'max:60'],
            'stepper_titles.*' => ['nullable', 'string', 'max:150'],
            'default_checklist' => ['nullable', 'array', 'max:50'],
            'default_checklist.*' => ['nullable', 'string', 'max:255'],
            'supervisor_defaults' => ['nullable', 'array'],
            'supervisor_defaults.name' => ['nullable', 'string', 'max:150'],
            'supervisor_defaults.designation' => ['nullable', 'string', 'max:150'],
            'supervisor_defaults.phone' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            if (isset($validated['shift']) && is_array($validated['shift'])) {
                $this->surveyData->updateSetting(
                    SurveyDataService::SETTING_SHIFT,
                    $validated['shift']['name'] ?? 'Day Shift',
                    $validated['shift']
                );
            }

            if (isset($validated['default_location']) && is_array($validated['default_location'])) {
                $loc = $validated['default_location'];
                $this->surveyData->updateSetting(
                    SurveyDataService::SETTING_DEFAULT_LOCATION,
                    $loc['address'] ?? 'Jaipur, Rajasthan',
                    [
                        'address' => $loc['address'] ?? 'Jaipur, Rajasthan',
                        'latitude' => (float) ($loc['latitude'] ?? 26.9124),
                        'longitude' => (float) ($loc['longitude'] ?? 75.7873),
                    ]
                );
            }

            if (isset($validated['total_days'])) {
                $this->surveyData->updateSetting(
                    SurveyDataService::SETTING_DAY_COUNT,
                    (string) $validated['total_days']
                );
            }

            if (isset($validated['stepper_titles']) && is_array($validated['stepper_titles'])) {
                $extra = [];
                foreach (array_values($validated['stepper_titles']) as $idx => $title) {
                    $extra['day_' . ($idx + 1)] = $title;
                }
                $this->surveyData->updateSetting(
                    SurveyDataService::SETTING_STEPPER_TITLES,
                    'Survey stepper titles',
                    $extra
                );
            }

            if (isset($validated['default_checklist']) && is_array($validated['default_checklist'])) {
                $this->surveyData->updateSetting(
                    SurveyDataService::SETTING_DEFAULT_CHECKLIST,
                    'Default checklist',
                    [
                        'items' => array_values($validated['default_checklist']),
                    ]
                );
            }

            if (isset($validated['supervisor_defaults']) && is_array($validated['supervisor_defaults'])) {
                $sv = $validated['supervisor_defaults'];
                $this->surveyData->updateSetting(
                    SurveyDataService::SETTING_SUPERVISOR_DEFAULTS,
                    $sv['name'] ?? 'Er. Rajesh Sharma',
                    [
                        'name' => $sv['name'] ?? 'Er. Rajesh Sharma',
                        'designation' => $sv['designation'] ?? 'Project Manager',
                        'phone' => $sv['phone'] ?? '9876543210',
                    ]
                );
            }

            $this->surveyData->flushAllCache();

            return response()->json([
                'success' => true,
                'message' => 'Survey defaults updated successfully.',
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update survey defaults: ' . $e->getMessage(),
            ], 500);
        }
    }
}
