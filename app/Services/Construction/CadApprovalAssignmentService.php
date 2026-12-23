<?php

namespace App\Services\Construction;

use App\Enums\ClientReviewStatus;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\DraftingJob;
use App\Models\DrawingApproval;
use App\Models\DrawingRevision;
use App\Models\ExecutionTask;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CadApprovalAssignmentService
{
    public const ADMIN_ROLE_SLUGS = ['admin', 'project_admin', 'senior_survey_men', 'super_admin', 'superadmin'];

    public function __construct(
        private readonly ConstructionAuthorizationService $authorization,
        private readonly ConstructionActivityService $activityService
    ) {
    }

    /**
     * Return all active Admin and Super Admin users belonging strictly to the project's company.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCompanyAdminApprovers(Project $project): array
    {
        $companyId = (int) ($project->company_id ?? 0);
        if ($companyId <= 0) {
            return [];
        }

        $company = $project->relationLoaded('company') ? $project->company : Company::find($companyId);
        $companyNames = array_values(array_unique(array_filter([
            $company?->name ? trim((string) $company->name) : null,
            $company?->legal_name ? trim((string) $company->legal_name) : null,
        ])));

        $approvers = [];
        $seenKeys = [];
        $seenSuperAdminEmails = [];

        // 1. Active company SuperAdmins
        $superAdmins = SuperAdmin::query()
            ->where('company_id', $companyId)
            ->where(function ($q) {
                $q->where('status', 1)->orWhereNull('status');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'company_id', 'roles', 'status']);

        $companySuperAdminIds = [];
        foreach ($superAdmins as $sa) {
            $companySuperAdminIds[] = (int) $sa->id;
            $key = 'superadmin:' . $sa->id;
            $emailLower = strtolower(trim((string) ($sa->email ?? '')));
            if ($emailLower !== '') {
                $seenSuperAdminEmails[$emailLower] = true;
            }
            $seenKeys[$key] = true;
            $approvers[] = [
                'key' => $key,
                'type' => SuperAdmin::class,
                'id' => (int) $sa->id,
                'name' => $sa->name,
                'email' => (string) ($sa->email ?? ''),
                'role_label' => 'Super Admin',
                'guard' => 'superadmin',
            ];
        }

        // 2. Members explicitly assigned to an active admin role scoped to this company or project
        $companyAdminScopedAssignments = MemberRoleAssignment::with('role')
            ->where('status', 1)
            ->where(function ($pq) use ($companyId, $project) {
                $pq->where(function ($companyWideQ) use ($companyId) {
                    $companyWideQ->whereNull('project_id')
                        ->whereHas('role', function ($rq) use ($companyId) {
                            $rq->where('company_id', $companyId)
                                ->where('status', 'active')
                                ->whereNull('deleted_at')
                                ->whereIn('slug', self::ADMIN_ROLE_SLUGS);
                        });
                })->orWhere(function ($projectScopedQ) use ($companyId, $project) {
                    $projectScopedQ->where('project_id', $project->id)
                        ->whereHas('role', function ($rq) use ($companyId) {
                            $rq->where(function ($cq) use ($companyId) {
                                $cq->where('company_id', $companyId)->orWhereNull('company_id');
                            })
                                ->where('status', 'active')
                                ->whereNull('deleted_at')
                                ->whereIn('slug', self::ADMIN_ROLE_SLUGS);
                        });
                });
            })
            ->get(['member_id', 'role_id', 'project_id']);

        // Also include members carrying an admin role directly on this project's active team roster
        $projectAdminTeamAssignments = ProjectTeamMember::with('role')
            ->where('project_id', $project->id)
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereNotIn('status', ['inactive', 'removed', 'disabled', '0']);
            })
            ->whereHas('role', function ($rq) use ($companyId) {
                $rq->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->whereIn('slug', self::ADMIN_ROLE_SLUGS)
                    ->where(function ($cq) use ($companyId) {
                        $cq->where('company_id', $companyId)->orWhereNull('company_id');
                    });
            })
            ->get(['member_id', 'role_id']);

        $scopedMemberRoleMap = [];
        foreach ([$companyAdminScopedAssignments, $projectAdminTeamAssignments] as $assignmentBatch) {
            foreach ($assignmentBatch as $assignment) {
                $mId = (int) $assignment->member_id;
                $slug = strtolower((string) ($assignment->role?->slug ?? ''));
                if ($mId > 0 && $slug !== '') {
                    $scopedMemberRoleMap[$mId][] = $slug;
                }
            }
        }
        $scopedAdminMemberIds = array_keys($scopedMemberRoleMap);

        // 3. Company Members matching company ownership / company_name / scoped admin assignment
        $adminSystemRoleMap = Role::whereIn('slug', self::ADMIN_ROLE_SLUGS)
            ->pluck('slug', 'id')
            ->all();

        $companyMembers = Member::query()
            ->where('status', 1)
            ->where(function ($q) use ($companySuperAdminIds, $companyNames, $scopedAdminMemberIds) {
                $hasClause = false;
                if (! empty($companySuperAdminIds)) {
                    $q->whereIn('created_by', $companySuperAdminIds);
                    $hasClause = true;
                }
                if (! empty($companyNames)) {
                    $hasClause
                        ? $q->orWhereIn('company_name', $companyNames)
                        : $q->whereIn('company_name', $companyNames);
                    $hasClause = true;
                }
                if (! empty($scopedAdminMemberIds)) {
                    $hasClause
                        ? $q->orWhereIn('id', $scopedAdminMemberIds)
                        : $q->whereIn('id', $scopedAdminMemberIds);
                    $hasClause = true;
                }
                if (! $hasClause) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'roles', 'company_name', 'created_by']);

        $memberIds = $companyMembers->pluck('id')->all();
        $globalOrCompanyAssignments = ! empty($memberIds)
            ? MemberRoleAssignment::with('role')
                ->whereIn('member_id', $memberIds)
                ->where('status', 1)
                ->whereHas('role', function ($q) use ($companyId) {
                    $q->where('status', 'active')
                        ->whereNull('deleted_at')
                        ->whereIn('slug', self::ADMIN_ROLE_SLUGS)
                        ->where(function ($cq) use ($companyId) {
                            $cq->where('company_id', $companyId)->orWhereNull('company_id');
                        });
                })
                ->get(['member_id', 'role_id', 'project_id'])
                ->groupBy('member_id')
            : collect();

        foreach ($companyMembers as $member) {
            // Skip mirror member rows that duplicate an already-listed company SuperAdmin email
            $emailLower = strtolower(trim((string) ($member->email ?? '')));
            if ($emailLower !== '' && isset($seenSuperAdminEmails[$emailLower])) {
                continue;
            }

            // Ensure company isolation if member explicitly carries another company_name
            $memberCompanyName = trim((string) ($member->company_name ?? ''));
            if ($memberCompanyName !== '' && ! empty($companyNames) && ! in_array($memberCompanyName, $companyNames, true) && ! isset($scopedMemberRoleMap[(int) $member->id])) {
                continue;
            }

            $adminSlugs = $scopedMemberRoleMap[(int) $member->id] ?? [];

            foreach ($globalOrCompanyAssignments->get($member->id, collect()) as $assignment) {
                if ($assignment->project_id && (int) $assignment->project_id !== (int) $project->id) {
                    continue;
                }
                $slug = strtolower((string) ($assignment->role?->slug ?? ''));
                if ($slug !== '') {
                    $adminSlugs[] = $slug;
                }
            }

            $rawRoles = is_array($member->roles)
                ? $member->roles
                : (json_decode((string) $member->getRawOriginal('roles'), true) ?: []);
            foreach ($rawRoles as $r) {
                if (is_numeric($r) && isset($adminSystemRoleMap[(int) $r])) {
                    $adminSlugs[] = strtolower((string) $adminSystemRoleMap[(int) $r]);
                } elseif (is_string($r) && in_array(strtolower(trim($r)), self::ADMIN_ROLE_SLUGS, true)) {
                    $adminSlugs[] = strtolower(trim($r));
                }
            }

            $adminSlugs = array_values(array_unique(array_filter($adminSlugs)));
            if (empty($adminSlugs)) {
                continue;
            }

            $key = 'member:' . $member->id;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;

            $roleLabel = 'Admin';
            if (in_array('super_admin', $adminSlugs, true) || in_array('superadmin', $adminSlugs, true)) {
                $roleLabel = 'Super Admin';
            } elseif (in_array('senior_survey_men', $adminSlugs, true) && ! in_array('admin', $adminSlugs, true) && ! in_array('project_admin', $adminSlugs, true)) {
                $roleLabel = 'Senior Survey Men';
            } elseif (in_array('project_admin', $adminSlugs, true) && ! in_array('admin', $adminSlugs, true)) {
                $roleLabel = 'Project Admin';
            }

            $approvers[] = [
                'key' => $key,
                'type' => Member::class,
                'id' => (int) $member->id,
                'name' => $member->name,
                'email' => (string) ($member->email ?? ''),
                'role_label' => $roleLabel,
                'guard' => 'admin',
            ];
        }

        return $approvers;
    }

    /**
     * Check whether the actor is an Admin or Super Admin of this project's company
     * AND holds the `drawing_approval.assign_admin` permission.
     */
    public function canManageApprovalAssignment(?Model $actor, Project $project): bool
    {
        if (! $actor) {
            return false;
        }

        if ($this->authorization->isProjectOwner($actor)) {
            return true;
        }

        if ($actor instanceof SuperAdmin) {
            $activeRole = strtolower(trim((string) (session('active_role') ?? request()->query('role') ?? '')));
            if ($activeRole !== '' && ! in_array($activeRole, ['super_admin', 'superadmin', 'crm_super_admin', 'project_owner', 'admin', 'project_admin', 'senior_survey_men'], true)) {
                return false;
            }

            if ($actor->company_id && (int) $actor->company_id !== (int) $project->company_id) {
                return false;
            }

            return true;
        }

        if (! $actor instanceof Member) {
            return false;
        }

        if (! $this->memberBelongsToProjectCompany($actor, $project)) {
            return false;
        }

        if (! $this->isMemberAdminRole($actor, $project)) {
            return false;
        }

        // Evaluate company-scoped / project-scoped ConstructionRole permissions first so
        // per-company permission grants and revocations take effect deterministically.
        $companyScopedPerms = $this->memberCompanyScopedPermissionSlugs($actor, $project);
        if ($companyScopedPerms !== null) {
            return in_array('drawing_approval.assign_admin', $companyScopedPerms, true);
        }

        return $this->authorization->hasAnyPermission(
            $actor,
            ['drawing_approval.assign_admin'],
            null
        );
    }

    /**
     * @return array<int, string>|null Null when member has no company-scoped ConstructionRole assignments.
     */
    private function memberCompanyScopedPermissionSlugs(Member $member, Project $project): ?array
    {
        $companyId = (int) ($project->company_id ?? 0);
        if ($companyId <= 0) {
            return null;
        }

        $companyRoleIds = MemberRoleAssignment::query()
            ->where('member_id', $member->id)
            ->where('status', 1)
            ->where(function ($pq) use ($project) {
                $pq->whereNull('project_id')->orWhere('project_id', $project->id);
            })
            ->whereHas('role', function ($rq) use ($companyId) {
                $rq->where('company_id', $companyId)
                    ->where('status', 'active')
                    ->whereNull('deleted_at');
            })
            ->pluck('role_id')
            ->all();

        if (empty($companyRoleIds)) {
            return null;
        }

        return DB::table('construction_role_permissions')
            ->join('construction_permissions', 'construction_permissions.id', '=', 'construction_role_permissions.permission_id')
            ->whereIn('construction_role_permissions.role_id', $companyRoleIds)
            ->pluck('construction_permissions.slug')
            ->map(fn ($s) => (string) $s)
            ->values()
            ->all();
    }

    public function assign(
        Project $project,
        Model $actor,
        string $assigneeKey,
        ?int $draftingJobId = null,
        ?int $drawingRevisionId = null,
        ?int $drawingApprovalId = null,
        ?string $remarks = null
    ): DrawingApproval {
        $approvers = collect($this->getCompanyAdminApprovers($project))->keyBy('key');
        $target = $approvers->get(trim($assigneeKey));

        if (! $target) {
            throw ValidationException::withMessages([
                'assignee_key' => 'Selected user must be an active Admin or Super Admin of this project\'s company.',
            ]);
        }

        $approval = null;

        if ($drawingApprovalId) {
            $approval = DrawingApproval::where('project_id', $project->id)
                ->whereKey($drawingApprovalId)
                ->first();
        }

        if (! $approval && $drawingRevisionId) {
            $revision = DrawingRevision::where('project_id', $project->id)
                ->whereKey($drawingRevisionId)
                ->first();

            if ($revision) {
                $approval = DrawingApproval::where('project_id', $project->id)
                    ->where('drawing_revision_id', $revision->id)
                    ->orderByRaw("CASE WHEN decision = 'pending' THEN 0 ELSE 1 END")
                    ->latest('id')
                    ->first();

                if (! $approval) {
                    $approval = DrawingApproval::create([
                        'project_id' => $project->id,
                        'drawing_revision_id' => $revision->id,
                        'requested_by_type' => $actor::class,
                        'requested_by_id' => $actor->getKey(),
                        'requested_at' => $revision->uploaded_at ?? now(),
                        'decision' => 'pending',
                    ]);
                }
            }
        }

        if (! $approval && $draftingJobId) {
            $job = DraftingJob::where('project_id', $project->id)
                ->whereKey($draftingJobId)
                ->first();

            if (! $job) {
                throw ValidationException::withMessages([
                    'drafting_job_id' => 'The selected CAD drafting job does not belong to this project.',
                ]);
            }

            $latestRevision = DrawingRevision::where('project_id', $project->id)
                ->where('drafting_job_id', $job->id)
                ->orderByDesc('revision_no')
                ->latest('id')
                ->first();

            if (! $latestRevision) {
                throw ValidationException::withMessages([
                    'drafting_job_id' => 'No CAD drawing submission was found yet for this task.',
                ]);
            }

            $approval = DrawingApproval::where('project_id', $project->id)
                ->where('drawing_revision_id', $latestRevision->id)
                ->orderByRaw("CASE WHEN decision = 'pending' THEN 0 ELSE 1 END")
                ->latest('id')
                ->first();

            if (! $approval) {
                $approval = DrawingApproval::create([
                    'project_id' => $project->id,
                    'drawing_revision_id' => $latestRevision->id,
                    'requested_by_type' => $actor::class,
                    'requested_by_id' => $actor->getKey(),
                    'requested_at' => $latestRevision->uploaded_at ?? now(),
                    'decision' => 'pending',
                ]);
            }
        }

        if (! $approval) {
            throw ValidationException::withMessages([
                'drafting_job_id' => 'Please submit a CAD drawing before assigning an approval admin.',
            ]);
        }

        if ($approval->decision !== 'pending') {
            throw ValidationException::withMessages([
                'drafting_job_id' => 'This CAD drawing submission has already been reviewed.',
            ]);
        }

        $approval->update([
            'assigned_to_type' => $target['type'],
            'assigned_to_id' => $target['id'],
            'assigned_by_type' => $actor::class,
            'assigned_by_id' => $actor->getKey(),
            'assigned_at' => now(),
            'remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : $approval->remarks,
        ]);

        $this->activityService->log(
            'drawing_approval',
            'drawing_approval.assigned_admin',
            $actor,
            $approval,
            $project->company_id,
            $project->id,
            [
                'drawing_revision_id' => $approval->drawing_revision_id,
                'assigned_to_type' => $target['type'],
                'assigned_to_id' => $target['id'],
                'assigned_to_name' => $target['name'],
                'assigned_to_role' => $target['role_label'],
            ],
            null,
            "Assigned CAD approval for review to {$target['name']} ({$target['role_label']})"
        );

        return $approval->fresh(['assignedTo', 'assignedBy', 'drawingRevision']);
    }

    /**
     * Resolve the project-assigned Admin to auto-assign a pending CAD approval.
     * Auto-assigns ONLY if an Admin / Project Admin has been added to the project; otherwise returns null.
     *
     * @return array{key: string, type: string, id: int, name: string, email: string, role_label: string, guard: string}|null
     */
    public function resolveDefaultApprovalAdmin(Project $project, ?Model $actor = null): ?array
    {
        $approvers = $this->getCompanyAdminApprovers($project);
        if (empty($approvers)) {
            return null;
        }

        $projectTeamSignals = ProjectTeamMember::with('role:id,slug')
            ->where('project_id', $project->id)
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereNotIn('status', ['inactive', 'removed', 'disabled', '0']);
            })
            ->orderBy('id')
            ->get(['id', 'member_id', 'role_id', 'is_primary'])
            ->map(static fn (ProjectTeamMember $tm): array => [
                'member_id' => (int) $tm->member_id,
                'role_slug' => strtolower(trim((string) ($tm->role?->slug ?? ''))),
                'is_primary' => (bool) $tm->is_primary,
                'assignment_id' => (int) $tm->id,
            ])
            ->all();

        $projectRoleSignals = MemberRoleAssignment::with('role:id,slug')
            ->where('project_id', $project->id)
            ->where('status', 1)
            ->whereHas('role', function ($rq) {
                $rq->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->whereIn('slug', self::ADMIN_ROLE_SLUGS);
            })
            ->orderBy('id')
            ->get(['id', 'member_id', 'role_id'])
            ->map(static fn (MemberRoleAssignment $mra): array => [
                'member_id' => (int) $mra->member_id,
                'role_slug' => strtolower(trim((string) ($mra->role?->slug ?? ''))),
                'assignment_id' => (int) $mra->id,
            ])
            ->all();

        return self::selectProjectAdminApprover(
            approvers: $approvers,
            projectTeamSignals: $projectTeamSignals,
            projectRoleSignals: $projectRoleSignals,
            actorType: $actor ? $actor::class : null,
            actorId: $actor ? (int) $actor->getKey() : null
        );
    }

    /**
     * Select the highest-priority Admin added to the project, or null when none is added.
     *
     * Priority: primary team row -> project_admin/admin role on project -> non-submitter -> earliest added.
     *
     * @param array<int, array<string, mixed>> $approvers
     * @param array<int, array<string, mixed>> $projectTeamSignals
     * @param array<int, array<string, mixed>> $projectRoleSignals
     * @return array<string, mixed>|null
     */
    public static function selectProjectAdminApprover(
        array $approvers,
        array $projectTeamSignals,
        array $projectRoleSignals,
        ?string $actorType = null,
        ?int $actorId = null
    ): ?array {
        $signalsByMember = [];
        $accumulateSignal = static function (array $signal, bool $fromTeam) use (&$signalsByMember): void {
            $memberId = (int) ($signal['member_id'] ?? 0);
            if ($memberId <= 0) {
                return;
            }

            $signalsByMember[$memberId] ??= [
                'on_team' => false,
                'is_primary' => false,
                'has_project_admin_role' => false,
                'earliest_team_id' => null,
                'earliest_role_id' => null,
            ];

            if ($fromTeam) {
                $signalsByMember[$memberId]['on_team'] = true;
                if (! empty($signal['is_primary'])) {
                    $signalsByMember[$memberId]['is_primary'] = true;
                }
            }

            $slug = strtolower(trim((string) ($signal['role_slug'] ?? '')));
            if ($slug !== '' && in_array($slug, self::ADMIN_ROLE_SLUGS, true)) {
                $signalsByMember[$memberId]['has_project_admin_role'] = true;
            }

            $orderKey = $fromTeam ? 'earliest_team_id' : 'earliest_role_id';
            $assignmentId = (int) ($signal['assignment_id'] ?? 0);
            if ($assignmentId > 0 && (
                $signalsByMember[$memberId][$orderKey] === null
                || $assignmentId < $signalsByMember[$memberId][$orderKey]
            )) {
                $signalsByMember[$memberId][$orderKey] = $assignmentId;
            }
        };

        foreach ($projectTeamSignals as $signal) {
            $accumulateSignal($signal, true);
        }

        foreach ($projectRoleSignals as $signal) {
            $accumulateSignal($signal, false);
        }

        if (empty($signalsByMember)) {
            return null;
        }

        $qualified = [];
        foreach ($approvers as $approver) {
            if (($approver['type'] ?? null) !== Member::class) {
                continue;
            }

            $memberId = (int) ($approver['id'] ?? 0);
            $meta = $signalsByMember[$memberId] ?? null;
            if ($meta === null || (! $meta['on_team'] && ! $meta['has_project_admin_role'])) {
                continue;
            }

            $earliestOrder = $meta['earliest_team_id'] ?? $meta['earliest_role_id'] ?? PHP_INT_MAX;
            $isNotSubmitter = ! (
                $actorType !== null
                && $actorId !== null
                && $approver['type'] === $actorType
                && $memberId === $actorId
            );

            $qualified[] = [
                'approver' => $approver,
                'is_primary' => $meta['is_primary'] ? 1 : 0,
                'has_project_admin_role' => $meta['has_project_admin_role'] ? 1 : 0,
                'is_not_submitter' => $isNotSubmitter ? 1 : 0,
                'earliest_order' => (int) $earliestOrder,
                'id' => $memberId,
            ];
        }

        if (empty($qualified)) {
            return null;
        }

        usort($qualified, static function (array $a, array $b): int {
            return ($b['is_primary'] <=> $a['is_primary'])
                ?: ($b['has_project_admin_role'] <=> $a['has_project_admin_role'])
                ?: ($b['is_not_submitter'] <=> $a['is_not_submitter'])
                ?: ($a['earliest_order'] <=> $b['earliest_order'])
                ?: ($a['id'] <=> $b['id']);
        });

        return $qualified[0]['approver'];
    }

    /**
     * Automatically assign a newly created pending CAD drawing approval to a project/company admin.
     */
    public function autoAssignPendingApproval(Project $project, DrawingApproval $approval, ?Model $actor = null): DrawingApproval
    {
        if (strtolower((string) $approval->decision) !== 'pending') {
            return $approval;
        }

        if (! empty($approval->assigned_to_type) && ! empty($approval->assigned_to_id)) {
            return $approval;
        }

        $target = $this->resolveDefaultApprovalAdmin($project, $actor);
        if (! $target) {
            return $approval;
        }

        $approval->forceFill([
            'assigned_to_type' => $target['type'],
            'assigned_to_id' => $target['id'],
            'assigned_by_type' => $actor ? $actor::class : null,
            'assigned_by_id' => $actor?->getKey(),
            'assigned_at' => now(),
        ])->save();

        $this->activityService->log(
            'drawing_approval',
            'drawing_approval.auto_assigned_admin',
            $actor,
            $approval,
            $project->company_id,
            $project->id,
            [
                'drawing_revision_id' => $approval->drawing_revision_id,
                'assigned_to_type' => $target['type'],
                'assigned_to_id' => $target['id'],
                'assigned_to_name' => $target['name'],
                'assigned_to_role' => $target['role_label'],
            ],
            null,
            "Auto-assigned CAD approval for review to {$target['name']} ({$target['role_label']})"
        );

        return $approval->fresh(['assignedTo', 'assignedBy', 'drawingRevision']);
    }

    /**
     * Resolve equivalent Member/SuperAdmin identities and allowed company IDs for an actor.
     *
     * @return array{
     *     actor_type: string,
     *     actor_id: int,
     *     allowed_company_ids: array<int, int>|null,
     *     member_ids: array<int, int>,
     *     superadmin_ids: array<int, int>
     * }
     */
    private function resolveActorEquivalentScope(Model $actor): array
    {
        $actorType = $actor::class;
        $actorId = (int) $actor->getKey();
        $email = strtolower(trim((string) ($actor->email ?? '')));

        $allowedCompanyIds = $this->resolveActorCompanyIds($actor);
        $equivalentMemberIds = [];
        $equivalentSuperAdminIds = [];

        if ($actor instanceof Member) {
            $equivalentMemberIds[] = $actorId;
            if ($email !== '' && $allowedCompanyIds !== null && ! empty($allowedCompanyIds)) {
                $equivalentSuperAdminIds = SuperAdmin::whereIn('company_id', $allowedCompanyIds)
                    ->where('email', $email)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            }
        } elseif ($actor instanceof SuperAdmin) {
            $equivalentSuperAdminIds[] = $actorId;
            if ($email !== '' && $allowedCompanyIds !== null && ! empty($allowedCompanyIds)) {
                $companyAdminIds = SuperAdmin::whereIn('company_id', $allowedCompanyIds)->pluck('id')->all();
                if (! empty($companyAdminIds)) {
                    $equivalentMemberIds = Member::where('email', $email)
                        ->whereIn('created_by', $companyAdminIds)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                }
            }
        }

        return [
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'allowed_company_ids' => $allowedCompanyIds,
            'member_ids' => $equivalentMemberIds,
            'superadmin_ids' => $equivalentSuperAdminIds,
        ];
    }

    /**
     * Check whether the actor is explicitly assigned to a pending CAD approval for the given project/job/approval.
     */
    public function canActorReviewAssignedApproval(
        ?Model $actor,
        ?Project $project = null,
        ?DraftingJob $draftingJob = null,
        ?DrawingApproval $drawingApproval = null
    ): bool {
        if (! $actor) {
            return false;
        }

        $scope = $this->resolveActorEquivalentScope($actor);
        $allowedCompanyIds = $scope['allowed_company_ids'];
        if ($allowedCompanyIds !== null && empty($allowedCompanyIds)) {
            return false;
        }

        $projectId = $project?->id ?? $draftingJob?->project_id ?? $drawingApproval?->project_id;

        return DrawingApproval::query()
            ->where('decision', 'pending')
            ->whereNotNull('assigned_to_type')
            ->whereNotNull('assigned_to_id')
            ->when($projectId !== null, fn ($q) => $q->where('project_id', (int) $projectId))
            ->when($drawingApproval !== null, fn ($q) => $q->whereKey((int) $drawingApproval->id))
            ->when($draftingJob !== null, function ($q) use ($draftingJob) {
                $q->whereHas('drawingRevision', fn ($rq) => $rq->where('drafting_job_id', (int) $draftingJob->id));
            })
            ->whereHas('project', function ($pq) use ($allowedCompanyIds) {
                if ($allowedCompanyIds !== null) {
                    $pq->whereIn('company_id', $allowedCompanyIds);
                }
            })
            ->where(function ($q) use ($scope) {
                $q->where(function ($sub) use ($scope) {
                    $sub->where('assigned_to_type', $scope['actor_type'])
                        ->where('assigned_to_id', $scope['actor_id']);
                });

                if (! empty($scope['member_ids'])) {
                    $q->orWhere(function ($sub) use ($scope) {
                        $sub->where('assigned_to_type', Member::class)
                            ->whereIn('assigned_to_id', $scope['member_ids']);
                    });
                }

                if (! empty($scope['superadmin_ids'])) {
                    $q->orWhere(function ($sub) use ($scope) {
                        $sub->where('assigned_to_type', SuperAdmin::class)
                            ->whereIn('assigned_to_id', $scope['superadmin_ids']);
                    });
                }
            })
            ->exists();
    }

    /**
     * Return all pending CAD approvals assigned specifically to this logged-in Admin or Super Admin
     * within companies they belong to.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pendingApprovalsForActor(?Model $actor): array
    {
        if (! $actor) {
            return [];
        }

        $ref = ReferenceCatalogCache::instance();
        $authVer = $ref->authGlobalVersion();
        $dashVer = $ref->constructionDashboardVersion();
        $cacheKey = 'perf:cad:pending_approvals:' . $authVer . ':' . $dashVer . ':' . md5($actor->getMorphClass() . '|' . $actor->getKey() . '|' . ($actor->company_id ?? '0'));

        return $ref->memo('cad_pending_approvals', $cacheKey, function () use ($actor, $cacheKey): array {
            try {
                return Cache::remember($cacheKey, 300, fn () => $this->computePendingApprovalsForActor($actor));
            } catch (\Throwable) {
                return $this->computePendingApprovalsForActor($actor);
            }
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function computePendingApprovalsForActor(Model $actor): array
    {
        $scope = $this->resolveActorEquivalentScope($actor);
        $allowedCompanyIds = $scope['allowed_company_ids'];
        if ($allowedCompanyIds !== null && empty($allowedCompanyIds)) {
            return [];
        }

        $query = DrawingApproval::query()
            ->with([
                'project:id,name,project_code,company_id,current_stage',
                'drawingRevision.draftingJob:id,project_id,status',
                'drawingRevision.pdfDocument',
                'drawingRevision.dwgDocument',
                'assignedBy',
                'requestedBy',
            ])
            ->where('decision', 'pending')
            ->whereNotNull('assigned_to_type')
            ->whereNotNull('assigned_to_id')
            ->whereHas('project', function ($pq) use ($allowedCompanyIds) {
                if ($allowedCompanyIds !== null) {
                    $pq->whereIn('company_id', $allowedCompanyIds);
                }
            })
            ->where(function ($q) use ($scope) {
                $q->where(function ($sub) use ($scope) {
                    $sub->where('assigned_to_type', $scope['actor_type'])
                        ->where('assigned_to_id', $scope['actor_id']);
                });

                if (! empty($scope['member_ids'])) {
                    $q->orWhere(function ($sub) use ($scope) {
                        $sub->where('assigned_to_type', Member::class)
                            ->whereIn('assigned_to_id', $scope['member_ids']);
                    });
                }

                if (! empty($scope['superadmin_ids'])) {
                    $q->orWhere(function ($sub) use ($scope) {
                        $sub->where('assigned_to_type', SuperAdmin::class)
                            ->whereIn('assigned_to_id', $scope['superadmin_ids']);
                    });
                }
            })
            ->orderByDesc('assigned_at')
            ->orderByDesc('id');

        $isSuperAdminActor = $actor instanceof SuperAdmin;

        return $query->get()
            ->filter(function (DrawingApproval $approval) {
                $revision = $approval->drawingRevision;
                if ($approval->project === null || $revision === null) {
                    return false;
                }

                if (strtolower((string) $revision->status) === 'approved') {
                    return false;
                }

                if ($revision->draftingJob && strtolower((string) $revision->draftingJob->status) === 'approved') {
                    return false;
                }

                return true;
            })
            ->map(function (DrawingApproval $approval) use ($isSuperAdminActor) {
                $revision = $approval->drawingRevision;
                $project = $approval->project;

                return [
                    'approval_id' => (int) $approval->id,
                    'project_id' => (int) $approval->project_id,
                    'project_name' => $project?->name ?? 'Project',
                    'project_code' => $project?->project_code ?? '',
                    'drawing_revision_id' => (int) $approval->drawing_revision_id,
                    'drafting_job_id' => $revision?->drafting_job_id ? (int) $revision->drafting_job_id : null,
                    'revision_no' => $revision?->revision_no,
                    'drawing_no' => $revision?->drawing_no,
                    'drawing_type' => $revision?->drawing_type,
                    'file_path' => $revision?->pdfDocument?->path ?? $revision?->dwgDocument?->path ?? $revision?->preview_image_path ?? null,
                    'assigned_at' => optional($approval->assigned_at)->toISOString(),
                    'assigned_by_name' => $approval->assignedBy?->name ?? null,
                    'requested_by_name' => $approval->requestedBy?->name ?? null,
                    'project_url' => $isSuperAdminActor
                        ? route('super.construction.projects.show', $approval->project_id)
                        : route('admin.construction.projects.show', $approval->project_id),
                ];
            })
            ->values()
            ->all();
    }

    private function memberBelongsToProjectCompany(Member $member, Project $project): bool
    {
        $companyId = (int) ($project->company_id ?? 0);
        if ($companyId <= 0) {
            return false;
        }

        $companySuperAdminIds = SuperAdmin::where('company_id', $companyId)->pluck('id')->all();
        if ($member->created_by && in_array((int) $member->created_by, $companySuperAdminIds, true)) {
            return true;
        }

        $company = $project->relationLoaded('company') ? $project->company : Company::find($companyId);
        $companyNames = array_values(array_unique(array_filter([
            $company?->name ? trim((string) $company->name) : null,
            $company?->legal_name ? trim((string) $company->legal_name) : null,
        ])));
        if (! empty($companyNames) && $member->company_name && in_array(trim((string) $member->company_name), $companyNames, true)) {
            return true;
        }

        return MemberRoleAssignment::where('member_id', $member->id)
            ->where('status', 1)
            ->whereHas('role', fn ($q) => $q->where('company_id', $companyId))
            ->exists();
    }

    private function isMemberAdminRole(Member $member, Project $project): bool
    {
        $companyId = (int) ($project->company_id ?? 0);

        $hasConstructionAdminRole = MemberRoleAssignment::where('member_id', $member->id)
            ->where('status', 1)
            ->where(function ($pq) use ($project) {
                $pq->whereNull('project_id')->orWhere('project_id', $project->id);
            })
            ->whereHas('role', function ($q) use ($companyId) {
                $q->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->whereIn('slug', self::ADMIN_ROLE_SLUGS)
                    ->where(function ($cq) use ($companyId) {
                        $cq->where('company_id', $companyId)->orWhereNull('company_id');
                    });
            })
            ->exists();

        if ($hasConstructionAdminRole) {
            return true;
        }

        $rawRoles = is_array($member->roles)
            ? $member->roles
            : (json_decode((string) $member->getRawOriginal('roles'), true) ?: []);

        if (empty($rawRoles)) {
            return false;
        }

        $adminRoleIds = Role::whereIn('slug', self::ADMIN_ROLE_SLUGS)->pluck('id')->all();
        foreach ($rawRoles as $r) {
            if (is_numeric($r) && in_array((int) $r, $adminRoleIds, true)) {
                return true;
            }
            if (is_string($r) && in_array(strtolower(trim($r)), self::ADMIN_ROLE_SLUGS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, int>|null Null indicates unrestricted Project Owner scope.
     */
    private function resolveActorCompanyIds(Model $actor): ?array
    {
        if ($this->authorization->isProjectOwner($actor)) {
            return null;
        }

        if ($actor instanceof SuperAdmin) {
            $owned = SuperAdmin::where('id', $actor->id)->whereNotNull('company_id')->pluck('company_id')->all();
            $created = Company::where('created_by_type', SuperAdmin::class)->where('created_by_id', $actor->id)->pluck('id')->all();

            return array_values(array_unique(array_map('intval', array_merge($owned, $created))));
        }

        if (! $actor instanceof Member) {
            return [];
        }

        $companyIds = [];

        if (! empty($actor->company_name)) {
            $companyIds = array_merge(
                $companyIds,
                Company::where('name', trim((string) $actor->company_name))
                    ->orWhere('legal_name', trim((string) $actor->company_name))
                    ->pluck('id')
                    ->all()
            );
        }

        if (! empty($actor->created_by)) {
            $creatorCompanyId = SuperAdmin::where('id', $actor->created_by)->value('company_id');
            if ($creatorCompanyId) {
                $companyIds[] = (int) $creatorCompanyId;
            }
        }

        $assignedRoleCompanyIds = MemberRoleAssignment::query()
            ->where('construction_member_role_assignments.member_id', $actor->id)
            ->where('construction_member_role_assignments.status', 1)
            ->join('construction_roles', 'construction_roles.id', '=', 'construction_member_role_assignments.role_id')
            ->where('construction_roles.status', 'active')
            ->whereNull('construction_roles.deleted_at')
            ->whereNotNull('construction_roles.company_id')
            ->pluck('construction_roles.company_id')
            ->all();

        $teamProjectCompanyIds = DB::table('construction_project_team_members')
            ->join('construction_projects', 'construction_projects.id', '=', 'construction_project_team_members.project_id')
            ->where('construction_project_team_members.member_id', $actor->id)
            ->where('construction_project_team_members.status', 'active')
            ->pluck('construction_projects.company_id')
            ->all();

        return array_values(array_unique(array_filter(array_map(
            'intval',
            array_merge($companyIds, $assignedRoleCompanyIds, $teamProjectCompanyIds)
        ))));
    }

    /**
     * Persist a CAD drawing approval decision and advance revision, job, tasks, and project stage.
     */
    public function processDrawingApprovalDecision(
        DrawingApproval $drawingApproval,
        string $decision,
        ?string $remarks = null,
        ?Model $actor = null
    ): DrawingApproval {
        $now = now();
        $approvalUpdate = [
            'approved_by_type' => $actor ? $actor::class : null,
            'approved_by_id' => $actor?->getKey(),
            'approved_at' => $now,
            'decision' => $decision,
            'remarks' => $remarks,
        ];

        $drawingApproval->update($approvalUpdate);

        $revision = $drawingApproval->drawingRevision;
        $project = $drawingApproval->project;
        $draftingJob = $revision?->draftingJob;

        if ($revision) {
            if ($decision === 'approved') {
                $revision->update(['status' => 'approved', 'is_locked' => true]);

                if ($draftingJob) {
                    $jobRevisionIds = DrawingRevision::where('drafting_job_id', $draftingJob->id)->pluck('id')->all();
                    DrawingRevision::whereIn('id', $jobRevisionIds)
                        ->update(['status' => 'approved', 'is_locked' => true]);

                    DrawingApproval::whereIn('drawing_revision_id', $jobRevisionIds)
                        ->where('decision', 'pending')
                        ->where('id', '!=', $drawingApproval->id)
                        ->update($approvalUpdate);
                } else {
                    DrawingApproval::where('drawing_revision_id', $revision->id)
                        ->where('decision', 'pending')
                        ->where('id', '!=', $drawingApproval->id)
                        ->update($approvalUpdate);
                }
            } else {
                $revision->update(['status' => 'revision_requested']);
                DrawingApproval::where('drawing_revision_id', $revision->id)
                    ->where('decision', 'pending')
                    ->where('id', '!=', $drawingApproval->id)
                    ->update($approvalUpdate);
            }
        }

        if ($draftingJob) {
            if ($decision === 'approved') {
                $draftingJob->update([
                    'status' => 'approved',
                    'rejection_reason' => null,
                ]);
            } else {
                $draftingJob->update([
                    'status' => 'revision_requested',
                    'rejection_reason' => $remarks,
                    'rejected_at' => $now,
                    'rejected_by_member_id' => $actor instanceof Member ? $actor->id : null,
                    'rejection_count' => (int) ($draftingJob->rejection_count ?? 0) + 1,
                ]);
            }
        }

        if ($project) {
            if ($decision === 'approved') {
                $this->completeTasksOnCadApproval($project, $draftingJob, $actor);
                $hasRemainingPending = DrawingApproval::where('project_id', $project->id)
                    ->where('decision', 'pending')
                    ->exists();
                $project->update([
                    'current_stage' => $hasRemainingPending ? 'drawing_approval_pending' : 'ready_for_construction',
                ]);
            } else {
                $project->update(['current_stage' => 'drafting_in_progress']);
            }
        }

        if ($project) {
            try {
                $targetMember = $draftingJob?->assigned_to_member_id
                    ? Member::query()->find($draftingJob->assigned_to_member_id)
                    : null;
                app(\App\Services\Notifications\SurveyNotificationCoordinator::class)
                    ->notifyWorkDecision(
                        $project,
                        $decision === 'approved' ? 'approved' : 'rejected',
                        $targetMember,
                        $actor,
                        ['reason' => $remarks]
                    );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $drawingApproval->fresh(['drawingRevision.draftingJob', 'project']);
    }

    /**
     * Mark tasks associated with an approved CAD drafting job (across both Task & ExecutionTask) as completed.
     *
     * @return array{unified_ids: array<int, int>, execution_ids: array<int, int>}
     */
    public function completeTasksOnCadApproval(
        Project $project,
        ?DraftingJob $draftingJob = null,
        ?Model $actor = null
    ): array {
        $sync = app(TaskMirrorSyncService::class);
        $ids = ['unified' => [], 'exec' => []];

        if ($draftingJob && $draftingJob->survey_submission_id) {
            $ids = $this->collectTasksFromSubmission($project, (int) $draftingJob->survey_submission_id, $ids);
        }

        // Fallback to active draftsman task links when no submission/visit link resolved tasks
        if (empty($ids['unified']) && empty($ids['exec']) && $draftingJob && $draftingJob->assigned_to_member_id) {
            $ids = $this->collectTasksByDraftsman($project, (int) $draftingJob->assigned_to_member_id, $ids);
        }

        // Always include project tasks explicitly marked in drafting/review-pending states
        $ids = $this->collectTasksByStatuses($project, ['drafting_in_progress', 'drafting', 'drawing_approval_pending'], $ids);

        // Standalone job fallback: if still empty, complete active pre-construction workflow tasks in the project
        if (empty($ids['unified']) && empty($ids['exec'])) {
            $ids = $this->collectTasksByStatuses($project, ['in_progress', 'survey_approved', 'review'], $ids);
        }

        $ids = $this->expandMirroredTaskIds($project, $sync, $ids);

        return [
            'unified_ids' => $this->markUnifiedTasksCompleted($project, $ids['unified'], $actor),
            'execution_ids' => $this->markExecutionTasksCompleted($project, $ids['exec']),
        ];
    }

    private function appendProjectTaskCandidate(Project $project, mixed $candidateId, array $ids, bool $preferExec = false): array
    {
        $id = (int) $candidateId;
        if ($id <= 0) {
            return $ids;
        }

        if ($preferExec) {
            $ids['exec'][] = $id;
            return $ids;
        }

        if (Task::where('project_id', $project->id)->whereKey($id)->exists()) {
            $ids['unified'][] = $id;
        }
        if (ExecutionTask::where('project_id', $project->id)->whereKey($id)->exists()) {
            $ids['exec'][] = $id;
        }

        return $ids;
    }

    private function collectTasksFromSubmission(Project $project, int $submissionId, array $ids): array
    {
        $submission = SurveySubmission::query()->where('project_id', $project->id)->find($submissionId);
        if (! $submission) {
            return $ids;
        }

        if ($submission->survey_visit_id) {
            $visit = SurveyVisit::query()->where('project_id', $project->id)->find($submission->survey_visit_id);
            if ($visit) {
                $ids = $this->appendProjectTaskCandidate($project, $visit->execution_task_id, $ids, true);
                $ids = $this->appendProjectTaskCandidate($project, $visit->task_id, $ids);
            }
        }

        return $ids;
    }

    private function collectTasksByDraftsman(Project $project, int $draftsmanId, array $ids): array
    {
        $exec = ExecutionTask::query()
            ->where('project_id', $project->id)
            ->where(function ($q) use ($draftsmanId) {
                $q->where('supervisor_member_id', $draftsmanId)
                    ->orWhereHas('assignees', fn ($aq) => $aq->where('member_id', $draftsmanId)->where('status', 'active'));
            })
            ->pluck('id')
            ->all();

        $unified = Task::query()
            ->where('project_id', $project->id)
            ->where(function ($q) use ($draftsmanId) {
                $q->where('assigned_supervisor_member_id', $draftsmanId)
                    ->orWhere('member_id', $draftsmanId)
                    ->orWhereHas('assignments', fn ($aq) => $aq->where('assigned_to', $draftsmanId)->whereNull('deleted_at'));
            })
            ->pluck('id')
            ->all();

        $ids['exec'] = array_merge($ids['exec'], $exec);
        $ids['unified'] = array_merge($ids['unified'], $unified);

        return $ids;
    }

    private function collectTasksByStatuses(Project $project, array $statuses, array $ids): array
    {
        $ids['exec'] = array_merge(
            $ids['exec'],
            ExecutionTask::query()->where('project_id', $project->id)->whereIn('status', $statuses)->pluck('id')->all()
        );
        $ids['unified'] = array_merge(
            $ids['unified'],
            Task::query()->where('project_id', $project->id)->whereIn('status', $statuses)->pluck('id')->all()
        );

        return $ids;
    }

    private function expandMirroredTaskIds(Project $project, TaskMirrorSyncService $sync, array $ids): array
    {
        $execIds = array_values(array_unique(array_filter(array_map('intval', $ids['exec']))));
        $unifiedIds = array_values(array_unique(array_filter(array_map('intval', $ids['unified']))));

        foreach (ExecutionTask::where('project_id', $project->id)->whereIn('id', $execIds)->get() as $legacyTask) {
            $partner = $sync->findMatchingUnifiedForLegacy($legacyTask);
            if ($partner) {
                $unifiedIds[] = (int) $partner->id;
            }
        }

        foreach (Task::where('project_id', $project->id)->whereIn('id', $unifiedIds)->get() as $unifiedTask) {
            $partner = $sync->findMatchingLegacyForUnified($unifiedTask);
            if ($partner) {
                $execIds[] = (int) $partner->id;
            }
        }

        return [
            'exec' => array_values(array_unique(array_filter($execIds))),
            'unified' => array_values(array_unique(array_filter($unifiedIds))),
        ];
    }

    private function markExecutionTasksCompleted(Project $project, array $execIds): array
    {
        if (empty($execIds)) {
            return [];
        }

        $today = now()->toDateString();
        $completedIds = [];

        ExecutionTask::query()
            ->where('project_id', $project->id)
            ->whereIn('id', $execIds)
            ->whereNotIn('status', ['cancelled', 'blocked'])
            ->get()
            ->each(function (ExecutionTask $execTask) use ($today, &$completedIds) {
                $execTask->status = 'completed';
                $execTask->progress_percent = 100;
                $execTask->actual_end_date = $execTask->actual_end_date ?? $today;
                $execTask->save();
                $completedIds[] = (int) $execTask->id;
            });

        return $completedIds;
    }

    private function markUnifiedTasksCompleted(Project $project, array $unifiedIds, ?Model $actor): array
    {
        if (empty($unifiedIds)) {
            return [];
        }

        $now = now();
        $completedIds = [];

        Task::query()
            ->where('project_id', $project->id)
            ->whereIn('id', $unifiedIds)
            ->whereNotIn('status', ['cancelled', 'blocked'])
            ->get()
            ->each(function (Task $task) use ($now, $actor, &$completedIds) {
                $task->status = 'completed';
                $task->progress_percent = 100;
                if ($task->planned_qty > 0 && ($task->completed_qty === null || (float) $task->completed_qty < (float) $task->planned_qty)) {
                    $task->completed_qty = $task->planned_qty;
                }
                $task->completed_at = $task->completed_at ?? $now;
                $task->client_review_status = ClientReviewStatus::APPROVED;
                if ($actor && empty($task->approved_by_id)) {
                    $task->approved_by_type = $actor::class;
                    $task->approved_by_id = $actor->getKey();
                }
                $task->save();
                $completedIds[] = (int) $task->id;
            });

        return $completedIds;
    }
}
