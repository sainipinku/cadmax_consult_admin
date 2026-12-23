<?php

namespace App\Services\Construction;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ProjectSeniorSurveyAssignmentService
{
    public const ROLE_SLUG = 'senior_survey_men';
    public const ASSIGNMENT_SCOPE = 'senior_survey_men';

    /**
     * Return all active company-wide Senior Survey Men members for a given company.
     *
     * @return array<int, array{id: int, name: string, email: string, phone: string, employee_code: string}>
     */
    public function getCompanySeniorSurveyMen(?int $companyId): array
    {
        if (!$companyId || $companyId <= 0 || !Schema::hasTable('members')) {
            return [];
        }

        if (class_exists(CompanyRoleProvisioningService::class)) {
            app(CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned($companyId);
        }

        $company = Company::find($companyId);
        $companyNames = array_values(array_unique(array_filter([
            $company?->name ? trim((string) $company->name) : null,
            $company?->legal_name ? trim((string) $company->legal_name) : null,
        ])));

        $companySuperAdminIds = Schema::hasTable('super_admins')
            ? SuperAdmin::where('company_id', $companyId)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];

        $seniorConstructionRoleIds = ConstructionRole::where('slug', self::ROLE_SLUG)
            ->where(function ($q) use ($companyId) {
                $q->where('company_id', $companyId)->orWhereNull('company_id');
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $companyRoleId = ConstructionRole::where('company_id', $companyId)
            ->where('slug', self::ROLE_SLUG)
            ->value('id');

        $assignedMemberIds = [];
        if ($seniorConstructionRoleIds !== [] && Schema::hasTable('construction_member_role_assignments')) {
            $assignedMemberIds = MemberRoleAssignment::whereIn('role_id', $seniorConstructionRoleIds)
                ->whereNull('project_id')
                ->where('status', 1)
                ->pluck('member_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all();
        }

        $legacySeniorRoleId = Schema::hasTable('roles')
            ? Role::where('slug', self::ROLE_SLUG)->value('id')
            : null;

        $query = Member::query()
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->where(function ($q) use ($companySuperAdminIds, $companyNames, $companyRoleId) {
                if ($companySuperAdminIds !== []) {
                    $q->orWhereIn('created_by', $companySuperAdminIds);
                }
                if ($companyNames !== []) {
                    $q->orWhereIn('company_name', $companyNames);
                }
                if ($companyRoleId && Schema::hasTable('construction_member_role_assignments')) {
                    $directCompanyMemberIds = MemberRoleAssignment::where('role_id', (int) $companyRoleId)
                        ->whereNull('project_id')
                        ->where('status', 1)
                        ->pluck('member_id')
                        ->all();
                    if ($directCompanyMemberIds !== []) {
                        $q->orWhereIn('id', $directCompanyMemberIds);
                    }
                }
            });

        if (Schema::hasTable('employees')) {
            $query->with('employee');
        }

        $members = $query->orderBy('name')->get();

        $candidates = [];
        $seenIds = [];
        foreach ($members as $member) {
            $mId = (int) $member->id;
            if (isset($seenIds[$mId])) {
                continue;
            }

            $isCandidate = in_array($mId, $assignedMemberIds, true);
            if (!$isCandidate) {
                $roles = is_array($member->roles) ? $member->roles : [];
                $hasLegacyMatch = ($legacySeniorRoleId && in_array((int) $legacySeniorRoleId, array_map('intval', array_filter($roles, 'is_numeric')), true))
                    || in_array(self::ROLE_SLUG, $roles, true)
                    || in_array('senior-survey-men', $roles, true)
                    || in_array('senior_survey_man', $roles, true)
                    || in_array('senior-survey-man', $roles, true);

                if ($hasLegacyMatch) {
                    $isCandidate = true;
                } elseif ($member->hasRole(self::ROLE_SLUG, null, false)) {
                    $isCandidate = true;
                }
            }

            if (!$isCandidate) {
                continue;
            }

            $seenIds[$mId] = true;
            $candidates[] = [
                'id' => $mId,
                'name' => (string) $member->name,
                'email' => (string) ($member->email ?? ''),
                'phone' => (string) ($member->phone ?? ''),
                'employee_code' => Schema::hasTable('employees') ? (string) ($member->employee?->employee_id ?? '') : '',
            ];
        }

        usort($candidates, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $candidates;
    }

    /**
     * Determine whether the actor is permitted to manually assign/reassign Senior Survey Men on a project.
     */
    public function canManageSeniorSurveyAssignment(?Model $actor, Project $project): bool
    {
        if (!$actor) {
            return false;
        }

        $activeRole = strtolower(trim((string) (session('active_role') ?? request()?->query('role') ?? '')));
        if (in_array($activeRole, [self::ROLE_SLUG, 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'], true)) {
            return false;
        }

        if ($actor instanceof SuperAdmin) {
            $isOwner = (int) $actor->id === 1
                || (int) ($actor->is_project_owner ?? 0) === 1
                || empty($actor->company_id);

            return $isOwner || (int) $actor->company_id === (int) $project->company_id;
        }

        if ($actor instanceof Member) {
            if (
                $actor->hasRole(self::ROLE_SLUG)
                && !$actor->hasRole('admin')
                && !$actor->hasRole('project_admin')
                && !$actor->hasRole('super_admin')
            ) {
                return false;
            }

            $authz = app(ConstructionAuthorizationService::class);
            $actorCompanyId = $authz->resolveCompanyId($actor);
            if ($actorCompanyId !== null && $project->company_id !== null && (int) $actorCompanyId !== (int) $project->company_id) {
                return false;
            }

            return $authz->hasAnyPermission($actor, [
                'project.manage',
                'project_team.manage',
                'project_team.create',
                'project_team.edit',
            ], (int) $project->id);
        }

        return false;
    }

    /**
     * Assign a company Senior Survey Men member to a project (optionally replacing any previous Senior Survey Men).
     */
    public function assignToProject(
        Project $project,
        int $memberId,
        ?Model $actor = null,
        bool $replaceExisting = true,
        bool $logActivity = true
    ): ?ProjectTeamMember {
        $companyId = (int) ($project->company_id ?? 0);
        if ($companyId <= 0) {
            throw ValidationException::withMessages([
                'member_id' => 'Project does not belong to a valid company.',
            ]);
        }

        $candidates = $this->getCompanySeniorSurveyMen($companyId);
        $validMemberIds = array_column($candidates, 'id');

        if (!in_array($memberId, $validMemberIds, true)) {
            throw ValidationException::withMessages([
                'member_id' => 'Selected user is not an active Senior Survey Men in this company.',
            ]);
        }

        $seniorRole = ConstructionRole::where('company_id', $companyId)
            ->where('slug', self::ROLE_SLUG)
            ->first()
            ?? ConstructionRole::whereNull('company_id')
                ->where('slug', self::ROLE_SLUG)
                ->first();

        if (!$seniorRole) {
            app(CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned($companyId);
            $seniorRole = ConstructionRole::where('company_id', $companyId)
                ->where('slug', self::ROLE_SLUG)
                ->firstOrFail();
        }

        $allSeniorRoleIds = ConstructionRole::withTrashed()
            ->where('slug', self::ROLE_SLUG)
            ->where(function ($q) use ($companyId) {
                $q->where('company_id', $companyId)->orWhereNull('company_id');
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $teamMember = DB::transaction(function () use ($project, $memberId, $seniorRole, $allSeniorRoleIds, $actor, $replaceExisting) {
            if ($replaceExisting) {
                if (Schema::hasTable('construction_project_team_members')) {
                    DB::table('construction_project_team_members')
                        ->where('project_id', $project->id)
                        ->where('member_id', '!=', $memberId)
                        ->where(function ($q) use ($allSeniorRoleIds) {
                            $q->where('assignment_scope', self::ASSIGNMENT_SCOPE);
                            if ($allSeniorRoleIds !== []) {
                                $q->orWhereIn('role_id', $allSeniorRoleIds);
                            }
                        })
                        ->update(['status' => 'inactive', 'updated_at' => now()]);
                }

                if ($allSeniorRoleIds !== [] && Schema::hasTable('construction_member_role_assignments')) {
                    DB::table('construction_member_role_assignments')
                        ->where('project_id', $project->id)
                        ->where('member_id', '!=', $memberId)
                        ->whereIn('role_id', $allSeniorRoleIds)
                        ->update(['status' => 0, 'updated_at' => now()]);
                }
            }

            if (Schema::hasTable('construction_member_role_assignments')) {
                MemberRoleAssignment::updateOrCreate(
                    [
                        'member_id' => $memberId,
                        'role_id' => $seniorRole->id,
                        'project_id' => $project->id,
                    ],
                    ['status' => 1]
                );

                MemberRoleAssignment::updateOrCreate(
                    [
                        'member_id' => $memberId,
                        'role_id' => $seniorRole->id,
                        'project_id' => null,
                    ],
                    ['status' => 1]
                );
            }

            if (!Schema::hasTable('construction_project_team_members')) {
                return null;
            }

            return ProjectTeamMember::updateOrCreate(
                [
                    'project_id' => $project->id,
                    'member_id' => $memberId,
                    'role_id' => $seniorRole->id,
                ],
                [
                    'assignment_scope' => self::ASSIGNMENT_SCOPE,
                    'status' => 'active',
                    'assigned_by_type' => $actor ? $actor::class : null,
                    'assigned_by_id' => $actor?->getKey(),
                ]
            );
        });

        Member::clearInstanceCacheForMember($memberId);
        ConstructionAuthorizationService::clearInMemoryCaches();
        ReferenceCatalogCache::bumpConstructionDashboardVersion();

        if ($logActivity) {
            $assignedMember = Member::find($memberId);
            if (Schema::hasTable('construction_activity_logs')) {
                try {
                    app(ConstructionActivityService::class)->log(
                        module: 'project_team',
                        action: 'senior_survey_assigned',
                        actor: $actor,
                        reference: $teamMember ?? $project,
                        companyId: $companyId,
                        projectId: $project->id,
                        description: "Assigned " . ($assignedMember?->name ?? "Member #{$memberId}") . " as Senior Survey Men on {$project->name}",
                        meta: [
                            'member_id' => $memberId,
                            'role_slug' => self::ROLE_SLUG,
                        ]
                    );
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            if ($assignedMember) {
                try {
                    app(\App\Services\Notifications\SurveyNotificationCoordinator::class)
                        ->notifyProjectAssigned($project, $assignedMember, $actor);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $teamMember;
    }

    /**
     * Batch-load active assigned Senior Survey Men per project ID.
     *
     * @param array<int, int> $projectIds
     * @return array<int, array<int, array{id: int, name: string, email: string}>>
     */
    public function getAssignedSeniorSurveyMenForProjects(array $projectIds, ?int $companyId = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $projectIds))));
        if ($ids === []) {
            return [];
        }

        $seniorRoleIds = ConstructionRole::withTrashed()
            ->where('slug', self::ROLE_SLUG)
            ->when($companyId !== null, fn ($q) => $q->where(fn ($cq) => $cq->where('company_id', $companyId)->orWhereNull('company_id')))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $byProject = [];

        if (Schema::hasTable('construction_project_team_members')) {
            $teamRows = ProjectTeamMember::with('member')
                ->whereIn('project_id', $ids)
                ->where('status', 'active')
                ->where(function ($q) use ($seniorRoleIds) {
                    $q->where('assignment_scope', self::ASSIGNMENT_SCOPE);
                    if ($seniorRoleIds !== []) {
                        $q->orWhereIn('role_id', $seniorRoleIds);
                    }
                })
                ->orderByDesc('updated_at')
                ->get();

            foreach ($teamRows as $row) {
                $member = $row->member;
                if (!$member || (int) $member->status !== 1 || $member->trashed()) {
                    continue;
                }
                $pId = (int) $row->project_id;
                $mId = (int) $member->id;
                $byProject[$pId][$mId] = [
                    'id' => $mId,
                    'name' => (string) $member->name,
                    'email' => (string) ($member->email ?? ''),
                ];
            }
        }

        if ($seniorRoleIds !== [] && Schema::hasTable('construction_member_role_assignments')) {
            $assignRows = MemberRoleAssignment::with('member')
                ->whereIn('project_id', $ids)
                ->where('status', 1)
                ->whereIn('role_id', $seniorRoleIds)
                ->orderByDesc('updated_at')
                ->get();

            foreach ($assignRows as $row) {
                $member = $row->member;
                if (!$member || (int) $member->status !== 1 || $member->trashed()) {
                    continue;
                }
                $pId = (int) $row->project_id;
                $mId = (int) $member->id;
                $byProject[$pId][$mId] = [
                    'id' => $mId,
                    'name' => (string) $member->name,
                    'email' => (string) ($member->email ?? ''),
                ];
            }
        }

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = isset($byProject[$id]) ? array_values($byProject[$id]) : [];
        }

        return $result;
    }

    /**
     * Reconcile Senior Survey Men assignments across all projects of a company:
     * - Removes stale assignments for users who are no longer active Senior Survey Men.
     * - If the company has EXACTLY 1 active Senior Survey Men, auto-assigns them to every project.
     */
    public function reconcileCompanyProjects(?int $companyId, ?Model $actor = null): void
    {
        if (!$companyId || $companyId <= 0 || !Schema::hasTable('construction_projects')) {
            return;
        }

        $candidates = $this->getCompanySeniorSurveyMen($companyId);
        $validIds = array_column($candidates, 'id');

        $projectIds = Project::where('company_id', $companyId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($projectIds === []) {
            return;
        }

        $seniorRoleIds = ConstructionRole::withTrashed()
            ->where('slug', self::ROLE_SLUG)
            ->where(function ($q) use ($companyId) {
                $q->where('company_id', $companyId)->orWhereNull('company_id');
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $changed = false;

        // Deactivate stale project assignments for members no longer holding active senior_survey_men
        if (Schema::hasTable('construction_project_team_members')) {
            $staleTeamQuery = DB::table('construction_project_team_members')
                ->whereIn('project_id', $projectIds)
                ->where('status', 'active')
                ->where(function ($q) use ($seniorRoleIds) {
                    $q->where('assignment_scope', self::ASSIGNMENT_SCOPE);
                    if ($seniorRoleIds !== []) {
                        $q->orWhereIn('role_id', $seniorRoleIds);
                    }
                });

            if ($validIds !== []) {
                $staleTeamQuery->whereNotIn('member_id', $validIds);
            }

            if ($staleTeamQuery->update(['status' => 'inactive', 'updated_at' => now()]) > 0) {
                $changed = true;
            }
        }

        if ($seniorRoleIds !== [] && Schema::hasTable('construction_member_role_assignments')) {
            $staleAssignQuery = DB::table('construction_member_role_assignments')
                ->whereIn('project_id', $projectIds)
                ->where('status', 1)
                ->whereIn('role_id', $seniorRoleIds);

            if ($validIds !== []) {
                $staleAssignQuery->whereNotIn('member_id', $validIds);
            }

            if ($staleAssignQuery->update(['status' => 0, 'updated_at' => now()]) > 0) {
                $changed = true;
            }
        }

        // Exactly 1 Senior Survey Men => auto-assign to every project in the company
        if (count($candidates) === 1) {
            $soleId = (int) $candidates[0]['id'];
            $assignedByProject = $this->getAssignedSeniorSurveyMenForProjects($projectIds, $companyId);
            $projects = Project::whereIn('id', $projectIds)->get();

            foreach ($projects as $project) {
                $current = $assignedByProject[(int) $project->id] ?? [];
                $alreadySoleAssigned = count($current) === 1 && (int) $current[0]['id'] === $soleId;
                if (!$alreadySoleAssigned) {
                    $this->assignToProject($project, $soleId, $actor, true, false);
                    $changed = true;
                }
            }
        }

        if ($changed) {
            ConstructionAuthorizationService::clearInMemoryCaches();
            ReferenceCatalogCache::bumpConstructionDashboardVersion();
        }
    }

    /**
     * Handle Senior Survey Men assignment when a new project is created.
     */
    public function reconcileProjectOnCreate(Project $project, ?Model $actor = null, ?int $preferredMemberId = null): void
    {
        if (!$project->company_id) {
            return;
        }

        $candidates = $this->getCompanySeniorSurveyMen((int) $project->company_id);
        if (count($candidates) === 1) {
            $this->assignToProject($project, (int) $candidates[0]['id'], $actor, true, false);
        } elseif (count($candidates) >= 2 && $preferredMemberId !== null) {
            $this->assignToProject($project, $preferredMemberId, $actor, true, true);
        }
    }

    /**
     * Enrich a collection of projects with Senior Survey Men candidates, active assignment, and permission flag.
     */
    public function enrichProjectsCollection(EloquentCollection $projects, ?Model $actor = null): EloquentCollection
    {
        if ($projects->isEmpty()) {
            return $projects;
        }

        $actor = $actor ?? app(ConstructionAuthorizationService::class)->resolveActor();

        $companyIds = $projects->pluck('company_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $candidatesByCompany = [];
        foreach ($companyIds as $cid) {
            $this->reconcileCompanyProjects($cid);
            $candidatesByCompany[$cid] = $this->getCompanySeniorSurveyMen($cid);
        }

        $projectIds = $projects->pluck('id')->map(fn ($id) => (int) $id)->all();
        $assignedByProject = $this->getAssignedSeniorSurveyMenForProjects($projectIds);

        foreach ($projects as $project) {
            $cid = (int) ($project->company_id ?? 0);
            $assigned = $assignedByProject[(int) $project->id] ?? [];
            $candidates = $candidatesByCompany[$cid] ?? [];

            $project->setAttribute('assigned_senior_survey_men', $assigned);
            $project->setAttribute('assigned_senior_survey_man', $assigned[0] ?? null);
            $project->setAttribute('company_senior_survey_men', $candidates);
            $project->setAttribute('company_senior_survey_men_count', count($candidates));
            $project->setAttribute('can_assign_senior_survey', $this->canManageSeniorSurveyAssignment($actor, $project));
        }

        return $projects;
    }
}
