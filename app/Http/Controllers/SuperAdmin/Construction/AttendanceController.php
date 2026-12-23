<?php

namespace App\Http\Controllers\SuperAdmin\Construction;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\CheckInOut;
use App\Models\Company;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Construction\ProjectSeniorSurveyAssignmentService;
use App\Support\IstTime;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    use ResolvesConstructionActor;

    private const ATTENDANCE_VIEW_PERMISSIONS = [
        'attendance.view',
        'attendance.review',
        'attendance.details',
        'attendance.manage',
    ];

    protected function isGlobalAttendanceOwner(?Model $actor): bool
    {
        if (!$actor) {
            return false;
        }

        if ($this->isProjectOwner($actor)) {
            return true;
        }

        return $actor instanceof SuperAdmin
            && !session()->has('impersonator')
            && ((int) $actor->id === 1 || (string) $actor->id === '1');
    }

    protected function actorHasAttendancePermission(?Model $actor, array|string $slugs): bool
    {
        if (!$actor) {
            return false;
        }

        if ($this->isGlobalAttendanceOwner($actor) || $actor instanceof SuperAdmin) {
            return true;
        }

        if ($actor instanceof Member) {
            return app(ConstructionAuthorizationService::class)->hasAnyPermission($actor, (array) $slugs);
        }

        return false;
    }

    protected function memberHasCompanyWideAttendanceRole(Member $member): bool
    {
        if (!Schema::hasTable('construction_member_role_assignments') || !Schema::hasTable('construction_role_permissions') || !Schema::hasTable('construction_permissions')) {
            return false;
        }

        return MemberRoleAssignment::query()
            ->where('member_id', $member->getKey())
            ->where('status', 1)
            ->whereNull('project_id')
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('construction_role_permissions')
                    ->join('construction_permissions', 'construction_permissions.id', '=', 'construction_role_permissions.permission_id')
                    ->whereColumn('construction_role_permissions.role_id', 'construction_member_role_assignments.role_id')
                    ->whereIn('construction_permissions.slug', self::ATTENDANCE_VIEW_PERMISSIONS);
            })
            ->exists();
    }

    protected function resolveCompanyMemberIds(int $companyId): Collection
    {
        $creatorSuperAdminIds = SuperAdmin::where('company_id', $companyId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $companyName = Company::where('id', $companyId)->value('name');

        if ($creatorSuperAdminIds === [] && empty($companyName)) {
            return collect();
        }

        return Member::query()
            ->where(function ($q) use ($creatorSuperAdminIds, $companyName) {
                if ($creatorSuperAdminIds !== []) {
                    $q->whereIn('created_by', $creatorSuperAdminIds);
                }
                if (!empty($companyName)) {
                    $q->orWhere('company_name', $companyName);
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * @return array{isProjectOwner: bool, selfOnly: bool, projectIds: ?Collection, companyId: ?int, memberIdsForWebCheckIn: ?Collection}
     */
    protected function resolveAttendanceScope(?Model $actor, Request $request): array
    {
        if (!$actor) {
            return [
                'isProjectOwner' => false,
                'selfOnly' => true,
                'projectIds' => collect(),
                'companyId' => null,
                'memberIdsForWebCheckIn' => collect(),
            ];
        }

        // Case A: Global Product Super Admin / Project Owner
        if ($this->isGlobalAttendanceOwner($actor)) {
            $companyId = $request->filled('company_id') ? (int) $request->input('company_id') : null;
            $projectIds = $companyId
                ? Project::where('company_id', $companyId)->pluck('id')->map(fn ($id) => (int) $id)->values()
                : null;
            $memberIdsForWebCheckIn = $companyId
                ? $this->resolveCompanyMemberIds($companyId)
                : null;

            return [
                'isProjectOwner' => true,
                'selfOnly' => false,
                'projectIds' => $projectIds,
                'companyId' => $companyId,
                'memberIdsForWebCheckIn' => $memberIdsForWebCheckIn,
            ];
        }

        // Case B: Company Super Admin
        if ($actor instanceof SuperAdmin) {
            $projectIds = $this->getAccessibleProjectIds($actor)->map(fn ($id) => (int) $id)->values();
            $companyId = $actor->company_id ? (int) $actor->company_id : null;
            $memberIdsForWebCheckIn = $this->getOwnedMemberIds($actor)->map(fn ($id) => (int) $id)->values();

            return [
                'isProjectOwner' => false,
                'selfOnly' => false,
                'projectIds' => $projectIds,
                'companyId' => $companyId,
                'memberIdsForWebCheckIn' => $memberIdsForWebCheckIn,
            ];
        }

        // Case C: Company Admin / Project Admin / Senior Survey Men
        if ($actor instanceof Member && $this->isCompanyAdminActor($actor)) {
            $projectIds = $this->getAccessibleProjectIds($actor)->map(fn ($id) => (int) $id)->values();
            $companyId = $this->getAccessibleCompanyId($actor);

            $activeRoleSlug = strtolower(trim((string) (session('active_role') ?? $request->query('role') ?? '')));
            $isSeniorSurveyActor = $companyId
                && (
                    in_array($activeRoleSlug, ['senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'], true)
                    || (
                        $actor->hasRole('senior_survey_men')
                        && !$actor->hasRole('admin')
                        && !$actor->hasRole('project_admin')
                        && !$actor->hasRole('super_admin')
                    )
                );

            $hasMultipleSeniorSurveyors = false;
            if ($isSeniorSurveyActor && class_exists(ProjectSeniorSurveyAssignmentService::class)) {
                $candidates = app(ProjectSeniorSurveyAssignmentService::class)->getCompanySeniorSurveyMen((int) $companyId);
                $hasMultipleSeniorSurveyors = count($candidates) >= 2;
            }

            if ($hasMultipleSeniorSurveyors) {
                $memberIdsForWebCheckIn = $projectIds->isNotEmpty()
                    ? ProjectTeamMember::whereIn('project_id', $projectIds)
                        ->pluck('member_id')
                        ->push((int) $actor->getKey())
                        ->map(fn ($id) => (int) $id)
                        ->unique()
                        ->values()
                    : collect([(int) $actor->getKey()]);
            } else {
                $memberIdsForWebCheckIn = $this->getOwnedMemberIds($actor)->map(fn ($id) => (int) $id)->values();
            }

            return [
                'isProjectOwner' => false,
                'selfOnly' => false,
                'projectIds' => $projectIds,
                'companyId' => $companyId ? (int) $companyId : null,
                'memberIdsForWebCheckIn' => $memberIdsForWebCheckIn,
            ];
        }

        // Case D: Regular Member / Account / Manager / Field Worker
        if ($actor instanceof Member) {
            $canViewOthers = $this->actorHasAttendancePermission($actor, self::ATTENDANCE_VIEW_PERMISSIONS);
            $hasCompanyWideRole = $canViewOthers && $this->memberHasCompanyWideAttendanceRole($actor);

            if ($hasCompanyWideRole) {
                $companyId = $this->getAccessibleCompanyId($actor);
                $projectIds = $companyId
                    ? Project::where('company_id', $companyId)->pluck('id')->map(fn ($id) => (int) $id)->values()
                    : $this->getAccessibleProjectIds($actor)->map(fn ($id) => (int) $id)->values();
                $memberIdsForWebCheckIn = $companyId
                    ? $this->resolveCompanyMemberIds((int) $companyId)->push((int) $actor->getKey())->unique()->values()
                    : collect([(int) $actor->getKey()]);

                return [
                    'isProjectOwner' => false,
                    'selfOnly' => false,
                    'projectIds' => $projectIds,
                    'companyId' => $companyId ? (int) $companyId : null,
                    'memberIdsForWebCheckIn' => $memberIdsForWebCheckIn,
                ];
            }

            if ($canViewOthers) {
                $projectIds = $this->getAccessibleProjectIds($actor)->map(fn ($id) => (int) $id)->values();
                $memberIdsForWebCheckIn = $projectIds->isNotEmpty()
                    ? ProjectTeamMember::whereIn('project_id', $projectIds)
                        ->pluck('member_id')
                        ->push((int) $actor->getKey())
                        ->map(fn ($id) => (int) $id)
                        ->unique()
                        ->values()
                    : collect([(int) $actor->getKey()]);

                return [
                    'isProjectOwner' => false,
                    'selfOnly' => false,
                    'projectIds' => $projectIds,
                    'companyId' => $this->getAccessibleCompanyId($actor),
                    'memberIdsForWebCheckIn' => $memberIdsForWebCheckIn,
                ];
            }

            return [
                'isProjectOwner' => false,
                'selfOnly' => true,
                'projectIds' => $this->getAccessibleProjectIds($actor)->map(fn ($id) => (int) $id)->values(),
                'companyId' => $this->getAccessibleCompanyId($actor),
                'memberIdsForWebCheckIn' => collect([(int) $actor->getKey()]),
            ];
        }

        return [
            'isProjectOwner' => false,
            'selfOnly' => true,
            'projectIds' => collect(),
            'companyId' => null,
            'memberIdsForWebCheckIn' => collect(),
        ];
    }

    /**
     * @param  array{isProjectOwner: bool, selfOnly: bool, projectIds: ?Collection, companyId: ?int, memberIdsForWebCheckIn: ?Collection}  $scope
     */
    protected function applyAttendanceScope(Builder $query, ?Model $actor, array $scope): Builder
    {
        if ($scope['selfOnly']) {
            return $query->where('member_id', $actor ? (int) $actor->getKey() : 0);
        }

        if ($scope['projectIds'] !== null) {
            return $query->whereIn('project_id', $scope['projectIds']);
        }

        return $query;
    }

    /**
     * @param  array{isProjectOwner: bool, selfOnly: bool, projectIds: ?Collection, companyId: ?int, memberIdsForWebCheckIn: ?Collection}  $scope
     */
    protected function canAccessAttendanceRecord(?Model $actor, AttendanceRecord $attendance, array $scope): bool
    {
        if (!$actor) {
            return false;
        }

        if ($scope['isProjectOwner']) {
            return true;
        }

        if ($scope['selfOnly']) {
            return (int) $attendance->member_id === (int) $actor->getKey();
        }

        return $scope['projectIds'] !== null && $scope['projectIds']->contains((int) $attendance->project_id);
    }

    protected function applyDateFilters(Builder $query, string $column, Request $request): void
    {
        $dateFilter = (string) $request->input('date', 'all');
        if ($dateFilter !== 'all' && $dateFilter !== '') {
            if ($dateFilter === 'today') {
                $query->whereDate($column, Carbon::today('Asia/Kolkata'));
            } elseif ($dateFilter === 'yesterday') {
                $query->whereDate($column, Carbon::yesterday('Asia/Kolkata'));
            } else {
                $query->whereDate($column, $dateFilter);
            }
        }

        if ($request->filled('from_date')) {
            $query->whereDate($column, '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate($column, '<=', $request->input('to_date'));
        }
    }

    protected function applyStatusFilter(Builder $query, Request $request): void
    {
        if (!$request->filled('status') || $request->input('status') === 'all') {
            return;
        }

        $status = strtolower((string) $request->input('status'));
        if ($status === 'in_progress') {
            $query->whereNotNull('check_in_at')->whereNull('check_out_at');
        } elseif ($status === 'completed') {
            $query->whereNotNull('check_in_at')->whereNotNull('check_out_at');
        } elseif ($status === 'pending') {
            $query->whereIn('status', ['pending', 'submitted']);
        } else {
            $query->where('status', $status);
        }
    }

    protected function applySearchFilter(Builder $query, string $term): void
    {
        $term = trim($term);
        if ($term === '') {
            return;
        }

        $query->where(function ($q) use ($term) {
            $q->whereHas('member', function ($mq) use ($term) {
                $mq->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('username', 'like', "%{$term}%")
                    ->orWhereHas('employee', function ($eq) use ($term) {
                        $eq->where('employee_id', 'like', "%{$term}%");
                    });
            })->orWhereHas('project', function ($pq) use ($term) {
                $pq->where('name', 'like', "%{$term}%")
                    ->orWhere('project_code', 'like', "%{$term}%");
            });
        });
    }

    protected function normalizeStatus(?string $status): string
    {
        $clean = strtolower(trim((string) $status));
        if ($clean === '' || $clean === 'submitted') {
            return 'pending';
        }

        return $clean;
    }

    /**
     * Display the Project Attendance Management panel with dynamic project selector.
     */
    public function index(Request $request): Response
    {
        $actor = $this->constructionActor();
        $scope = $this->resolveAttendanceScope($actor, $request);
        $isProjectOwner = $scope['isProjectOwner'];

        $companies = collect();
        if ($isProjectOwner) {
            $companies = Company::orderBy('name')->get(['id', 'name']);
        }

        $projectsQuery = Project::with('company');
        if ($scope['projectIds'] !== null) {
            $projectsQuery->whereIn('id', $scope['projectIds']);
        }
        if ($isProjectOwner && $scope['companyId']) {
            $projectsQuery->where('company_id', $scope['companyId']);
        }

        $projects = $projectsQuery->orderBy('name')
            ->get(['id', 'company_id', 'client_id', 'name', 'project_code', 'status']);

        $selectedProjectId = $request->filled('project_id')
            ? (int) $request->input('project_id')
            : null;

        if ($selectedProjectId && $scope['projectIds'] !== null && !$scope['projectIds']->contains($selectedProjectId)) {
            $selectedProjectId = null;
        }

        // Base query for attendance records
        $recordsQuery = AttendanceRecord::with([
            'project.company',
            'member.employee',
            'reviewedBy',
        ]);
        $this->applyAttendanceScope($recordsQuery, $actor, $scope);

        if ($selectedProjectId) {
            $recordsQuery->where('project_id', $selectedProjectId);
        }

        $dateFilter = (string) $request->input('date', 'all');
        $this->applyDateFilters($recordsQuery, 'attendance_date', $request);
        $this->applyStatusFilter($recordsQuery, $request);
        $this->applySearchFilter($recordsQuery, (string) $request->input('search', ''));

        $allRecords = $recordsQuery->latest('attendance_date')->latest('check_in_at')->get();

        // Calculate KPIs
        $todayIst = IstTime::today();
        $kpiQuery = AttendanceRecord::query();
        $this->applyAttendanceScope($kpiQuery, $actor, $scope);
        if ($selectedProjectId) {
            $kpiQuery->where('project_id', $selectedProjectId);
        }

        $presentToday = (clone $kpiQuery)
            ->whereDate('attendance_date', $todayIst)
            ->count();

        $checkedOutToday = (clone $kpiQuery)
            ->whereDate('attendance_date', $todayIst)
            ->whereNotNull('check_out_at')
            ->count();

        $pendingApproval = (clone $kpiQuery)
            ->whereIn('status', ['pending', 'submitted'])
            ->count();

        // Transform AttendanceRecord rows
        $records = $allRecords->map(function (AttendanceRecord $record) {
            $durationData = $this->calculateDuration($record->check_in_at, $record->check_out_at);
            $distance = $this->haversineDistance(
                $record->check_in_latitude,
                $record->check_in_longitude,
                $record->check_out_latitude,
                $record->check_out_longitude
            );

            return [
                'id' => $record->id,
                'is_readonly' => false,
                'project_id' => $record->project_id,
                'project_name' => $record->project?->name,
                'project_code' => $record->project?->project_code,
                'company_name' => $record->project?->company?->name,
                'member_id' => $record->member_id,
                'employee' => [
                    'id' => $record->member?->id,
                    'name' => $record->member?->name ?? 'Unknown',
                    'email' => $record->member?->email,
                    'phone' => $record->member?->phone,
                    'avatar' => $record->member?->profile_photo_url,
                    'employee_code' => $record->member?->employee?->employee_id ?? ('EMP-' . $record->member_id),
                    'designation' => $record->member?->designation_names ?: 'Site Employee',
                ],
                'attendance_date' => $record->attendance_date?->format('Y-m-d'),
                'attendance_date_formatted' => $record->attendance_date?->format('d M Y'),
                'check_in_at' => IstTime::iso($record->check_in_at),
                'check_in_formatted' => IstTime::format($record->check_in_at, 'h:i A'),
                'check_out_at' => IstTime::iso($record->check_out_at),
                'check_out_formatted' => IstTime::format($record->check_out_at, 'h:i A'),
                'check_in_latitude' => $record->check_in_latitude ? (float) $record->check_in_latitude : null,
                'check_in_longitude' => $record->check_in_longitude ? (float) $record->check_in_longitude : null,
                'check_out_latitude' => $record->check_out_latitude ? (float) $record->check_out_latitude : null,
                'check_out_longitude' => $record->check_out_longitude ? (float) $record->check_out_longitude : null,
                'gps_accuracy_meters' => $record->gps_accuracy_meters ? (float) $record->gps_accuracy_meters : null,
                'duration_minutes' => $durationData['minutes'],
                'duration_hours' => $durationData['hours'],
                'duration_formatted' => $durationData['formatted'],
                'is_in_progress' => $durationData['is_in_progress'],
                'distance_meters' => $distance,
                'status' => $this->normalizeStatus($record->status),
                'attendance_type' => $record->attendance_type ?? 'present',
                'notes' => $record->notes,
                'reviewed_by' => $record->reviewedBy?->name,
                'reviewed_at' => IstTime::format($record->reviewed_at, 'd M Y h:i A'),
                'review_notes' => $record->review_notes,
            ];
        })->values();

        // Merge unlinked web calendar check_in_outs rows when no specific project is selected
        $statusFilter = strtolower((string) $request->input('status', 'all'));
        $includeWebCheckIns = !$selectedProjectId
            && Schema::hasTable('check_in_outs')
            && !in_array($statusFilter, ['pending', 'rejected'], true);

        if ($includeWebCheckIns) {
            $linkedPairsQuery = AttendanceRecord::query();
            $this->applyAttendanceScope($linkedPairsQuery, $actor, $scope);
            $linkedKeys = $linkedPairsQuery
                ->get(['member_id', 'attendance_date'])
                ->mapWithKeys(function ($row) {
                    $dateStr = $row->attendance_date?->format('Y-m-d') ?? '';
                    return ["{$row->member_id}:{$dateStr}" => true];
                })
                ->all();

            $ciQuery = CheckInOut::with('member.employee');
            if ($scope['memberIdsForWebCheckIn'] !== null) {
                $ciQuery->whereIn('member_id', $scope['memberIdsForWebCheckIn']);
            }
            $this->applyDateFilters($ciQuery, 'date', $request);

            if ($statusFilter === 'in_progress') {
                $ciQuery->whereNotNull('check_in')->whereNull('check_out');
            } elseif ($statusFilter === 'completed') {
                $ciQuery->whereNotNull('check_in')->whereNotNull('check_out');
            }

            $searchTerm = trim((string) $request->input('search', ''));
            if ($searchTerm !== '') {
                $ciQuery->whereHas('member', function ($mq) use ($searchTerm) {
                    $mq->where('name', 'like', "%{$searchTerm}%")
                        ->orWhere('email', 'like', "%{$searchTerm}%")
                        ->orWhere('phone', 'like', "%{$searchTerm}%")
                        ->orWhere('username', 'like', "%{$searchTerm}%")
                        ->orWhereHas('employee', function ($eq) use ($searchTerm) {
                            $eq->where('employee_id', 'like', "%{$searchTerm}%");
                        });
                });
            }

            $webRows = $ciQuery->latest('date')->latest('check_in')->get()
                ->filter(function (CheckInOut $ci) use ($linkedKeys) {
                    $dateStr = $ci->date?->format('Y-m-d') ?? '';
                    return !isset($linkedKeys["{$ci->member_id}:{$dateStr}"]);
                })
                ->values();

            // Include today's unlinked web check-ins in Today KPIs
            $kpiCiQuery = CheckInOut::query()->whereDate('date', $todayIst);
            if ($scope['memberIdsForWebCheckIn'] !== null) {
                $kpiCiQuery->whereIn('member_id', $scope['memberIdsForWebCheckIn']);
            }
            $todayUnlinked = $kpiCiQuery->get(['member_id', 'date', 'check_out'])
                ->filter(function (CheckInOut $ci) use ($linkedKeys) {
                    $dateStr = $ci->date?->format('Y-m-d') ?? '';
                    return !isset($linkedKeys["{$ci->member_id}:{$dateStr}"]);
                });

            $presentToday += $todayUnlinked->count();
            $checkedOutToday += $todayUnlinked->filter(fn (CheckInOut $ci) => !empty($ci->check_out))->count();

            $mappedWebRows = $webRows->map(function (CheckInOut $ci) {
                $durationData = $this->calculateDuration($ci->check_in, $ci->check_out);
                $dateStr = $ci->date?->format('Y-m-d');
                $dateFormatted = $ci->date?->format('d M Y');

                return [
                    'id' => 'web-' . $ci->id,
                    'is_readonly' => true,
                    'project_id' => null,
                    'project_name' => 'General / Web Check-In',
                    'project_code' => 'WEB',
                    'company_name' => $ci->member?->company_name,
                    'member_id' => $ci->member_id,
                    'employee' => [
                        'id' => $ci->member?->id,
                        'name' => $ci->member?->name ?? 'Unknown',
                        'email' => $ci->member?->email,
                        'phone' => $ci->member?->phone,
                        'avatar' => $ci->member?->profile_photo_url,
                        'employee_code' => $ci->member?->employee?->employee_id ?? ('EMP-' . $ci->member_id),
                        'designation' => $ci->member?->designation_names ?: 'Site Employee',
                    ],
                    'attendance_date' => $dateStr,
                    'attendance_date_formatted' => $dateFormatted,
                    'check_in_at' => IstTime::iso($ci->check_in),
                    'check_in_formatted' => IstTime::format($ci->check_in, 'h:i A'),
                    'check_out_at' => IstTime::iso($ci->check_out),
                    'check_out_formatted' => IstTime::format($ci->check_out, 'h:i A'),
                    'check_in_latitude' => null,
                    'check_in_longitude' => null,
                    'check_out_latitude' => null,
                    'check_out_longitude' => null,
                    'gps_accuracy_meters' => null,
                    'duration_minutes' => $durationData['minutes'],
                    'duration_hours' => $durationData['hours'],
                    'duration_formatted' => $durationData['formatted'],
                    'is_in_progress' => $durationData['is_in_progress'],
                    'distance_meters' => null,
                    'status' => 'approved',
                    'attendance_type' => 'present',
                    'notes' => $ci->check_in_notes ?: $ci->check_out_notes,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_notes' => null,
                ];
            });

            $records = $records
                ->concat($mappedWebRows)
                ->sortByDesc(fn (array $item) => ($item['attendance_date'] ?? '') . ' ' . ($item['check_in_at'] ?? ''))
                ->values();
        }

        $variant = $request->is('member/*')
            ? 'member'
            : ($request->is('admin/*') ? 'admin' : 'super');

        $component = match ($variant) {
            'member' => 'Member/Construction/Attendance/Index',
            'admin' => 'Admin/Construction/Attendance/Index',
            default => 'SuperAdmin/Construction/Attendance/Index',
        };

        $canReview = $this->actorHasAttendancePermission($actor, ['attendance.review', 'attendance.manage']);
        $canExport = $this->actorHasAttendancePermission($actor, ['attendance.export', 'attendance.manage']);

        return Inertia::render($component, [
            'variant' => $variant,
            'isProjectOwner' => $isProjectOwner,
            'canReview' => $canReview,
            'canExport' => $canExport,
            'companies' => $companies,
            'projects' => $projects,
            'selectedProjectId' => $selectedProjectId,
            'filters' => [
                'company_id' => $request->input('company_id'),
                'project_id' => $selectedProjectId,
                'date' => $dateFilter,
                'from_date' => $request->input('from_date'),
                'to_date' => $request->input('to_date'),
                'status' => $request->input('status', 'all'),
                'search' => $request->input('search'),
            ],
            'kpis' => [
                'totalRecords' => $records->count(),
                'presentToday' => $presentToday,
                'checkedOutToday' => $checkedOutToday,
                'pendingApproval' => $pendingApproval,
            ],
            'attendanceRecords' => $records,
        ]);
    }

    /**
     * Return detailed modal data including GPS coordinates, duration, and map data.
     */
    public function show(AttendanceRecord $attendance, Request $request): JsonResponse
    {
        $actor = $this->constructionActor();
        $scope = $this->resolveAttendanceScope($actor, $request);

        if (!$this->canAccessAttendanceRecord($actor, $attendance, $scope)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: This attendance record belongs to a project outside your scope.',
            ], 403);
        }

        $attendance->load(['project.company', 'member.employee', 'reviewedBy']);

        $durationData = $this->calculateDuration($attendance->check_in_at, $attendance->check_out_at);
        $distance = $this->haversineDistance(
            $attendance->check_in_latitude,
            $attendance->check_in_longitude,
            $attendance->check_out_latitude,
            $attendance->check_out_longitude
        );

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $attendance->id,
                'project' => [
                    'id' => $attendance->project?->id,
                    'name' => $attendance->project?->name,
                    'project_code' => $attendance->project?->project_code,
                    'company_name' => $attendance->project?->company?->name,
                ],
                'employee' => [
                    'id' => $attendance->member?->id,
                    'name' => $attendance->member?->name ?? 'Employee',
                    'email' => $attendance->member?->email,
                    'phone' => $attendance->member?->phone,
                    'avatar' => $attendance->member?->profile_photo_url,
                    'employee_code' => $attendance->member?->employee?->employee_id ?? ('EMP-' . $attendance->member_id),
                    'designation' => $attendance->member?->designation_names ?: 'Site Employee',
                ],
                'attendance_date' => $attendance->attendance_date?->format('Y-m-d'),
                'attendance_date_formatted' => $attendance->attendance_date?->format('d M Y'),
                'check_in' => [
                    'timestamp' => IstTime::iso($attendance->check_in_at),
                    'formatted' => IstTime::format($attendance->check_in_at, 'd M Y, h:i A'),
                    'latitude' => $attendance->check_in_latitude ? (float) $attendance->check_in_latitude : null,
                    'longitude' => $attendance->check_in_longitude ? (float) $attendance->check_in_longitude : null,
                ],
                'check_out' => [
                    'timestamp' => IstTime::iso($attendance->check_out_at),
                    'formatted' => $attendance->check_out_at ? IstTime::format($attendance->check_out_at, 'd M Y, h:i A') : 'Active / In Progress',
                    'latitude' => $attendance->check_out_latitude ? (float) $attendance->check_out_latitude : null,
                    'longitude' => $attendance->check_out_longitude ? (float) $attendance->check_out_longitude : null,
                ],
                'gps_accuracy_meters' => $attendance->gps_accuracy_meters ? (float) $attendance->gps_accuracy_meters : null,
                'duration_minutes' => $durationData['minutes'],
                'duration_hours' => $durationData['hours'],
                'duration_formatted' => $durationData['formatted'],
                'is_in_progress' => $durationData['is_in_progress'],
                'distance_meters' => $distance,
                'distance_formatted' => $distance !== null ? ($distance > 1000 ? round($distance / 1000, 2) . ' km' : round($distance) . ' meters') : null,
                'status' => $this->normalizeStatus($attendance->status),
                'attendance_type' => $attendance->attendance_type ?? 'present',
                'notes' => $attendance->notes,
                'reviewed_by' => $attendance->reviewedBy?->name,
                'reviewed_at' => IstTime::format($attendance->reviewed_at, 'd M Y, h:i A'),
                'review_notes' => $attendance->review_notes,
            ],
        ]);
    }

    /**
     * Approve or reject an attendance log with review notes.
     */
    public function review(AttendanceRecord $attendance, Request $request): RedirectResponse
    {
        $actor = $this->constructionActor();
        $scope = $this->resolveAttendanceScope($actor, $request);

        if (!$this->canAccessAttendanceRecord($actor, $attendance, $scope)) {
            abort(403, 'Unauthorized access to project attendance.');
        }

        if (!$this->actorHasAttendancePermission($actor, ['attendance.review', 'attendance.manage'])) {
            abort(403, 'Unauthorized to review attendance records.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected,pending'],
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $reviewerId = $this->resolveActorMemberId($actor);

        $attendance->update([
            'status' => $validated['status'],
            'review_notes' => $validated['review_notes'] ?? null,
            'reviewed_by_member_id' => $reviewerId,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', "Attendance record updated to {$validated['status']}.");
    }

    /**
     * Export attendance logs as CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $actor = $this->constructionActor();
        $scope = $this->resolveAttendanceScope($actor, $request);

        $recordsQuery = AttendanceRecord::with(['project.company', 'member.employee']);
        $this->applyAttendanceScope($recordsQuery, $actor, $scope);

        if ($request->filled('project_id')) {
            $projectId = (int) $request->input('project_id');
            if ($scope['projectIds'] === null || $scope['projectIds']->contains($projectId)) {
                $recordsQuery->where('project_id', $projectId);
            } else {
                $recordsQuery->whereRaw('1 = 0');
            }
        }

        $this->applyDateFilters($recordsQuery, 'attendance_date', $request);
        $this->applyStatusFilter($recordsQuery, $request);
        $this->applySearchFilter($recordsQuery, (string) $request->input('search', ''));

        $records = $recordsQuery->latest('attendance_date')->latest('check_in_at')->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="attendance-records-' . IstTime::today() . '.csv"',
        ];

        return response()->stream(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'ID',
                'Project Code',
                'Project Name',
                'Employee Code',
                'Employee Name',
                'Date',
                'Check-In Time',
                'Check-In Lat',
                'Check-In Long',
                'Check-Out Time',
                'Check-Out Lat',
                'Check-Out Long',
                'Shift Duration',
                'Status',
                'Notes',
            ]);

            foreach ($records as $record) {
                $duration = $this->calculateDuration($record->check_in_at, $record->check_out_at);
                fputcsv($handle, [
                    $record->id,
                    $record->project?->project_code ?? '',
                    $record->project?->name ?? '',
                    $record->member?->employee?->employee_id ?? ('EMP-' . $record->member_id),
                    $record->member?->name ?? '',
                    $record->attendance_date?->format('Y-m-d') ?? '',
                    IstTime::format($record->check_in_at, 'Y-m-d H:i:s') ?? '',
                    $record->check_in_latitude ?? '',
                    $record->check_in_longitude ?? '',
                    IstTime::format($record->check_out_at, 'Y-m-d H:i:s') ?? '',
                    $record->check_out_latitude ?? '',
                    $record->check_out_longitude ?? '',
                    $duration['formatted'],
                    $this->normalizeStatus($record->status),
                    $record->notes ?? '',
                ]);
            }
            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Compute shift duration between check-in and check-out.
     */
    protected function calculateDuration(?Carbon $checkIn, ?Carbon $checkOut): array
    {
        if (!$checkIn) {
            return [
                'minutes' => 0,
                'hours' => 0.0,
                'formatted' => '0h 0m',
                'is_in_progress' => false,
            ];
        }

        $end = $checkOut ?: Carbon::now();
        $minutes = (int) max(0, $checkIn->diffInMinutes($end));
        $hours = (int) floor($minutes / 60);
        $remMinutes = $minutes % 60;

        return [
            'minutes' => $minutes,
            'hours' => round($minutes / 60, 2),
            'formatted' => "{$hours}h {$remMinutes}m",
            'is_in_progress' => empty($checkOut),
        ];
    }

    /**
     * Compute Haversine distance in meters.
     */
    protected function haversineDistance(?float $lat1, ?float $lon1, ?float $lat2, ?float $lon2): ?float
    {
        if ($lat1 === null || $lon1 === null || $lat2 === null || $lon2 === null) {
            return null;
        }

        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadius * $c, 2);
    }
}
