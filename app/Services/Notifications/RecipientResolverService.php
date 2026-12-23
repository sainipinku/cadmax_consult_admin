<?php

namespace App\Services\Notifications;

use App\Models\Construction\Project as ConstructionProject;
use App\Models\ConstructionRole;
use App\Models\ExecutionTask;
use App\Models\ExecutionTaskAssignee;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\VehicleAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Resolves role-based notification recipients (Supervisor, Admin, Surveyor, Team, Driver)
 * strictly scoped to the relevant project and company.
 */
class RecipientResolverService
{
    /** @var array<int, string> */
    public const SUPERVISOR_ROLE_SLUGS = ['manager', 'project_admin', 'review_approver'];

    /** @var array<int, string> */
    public const ADMIN_ROLE_SLUGS = ['admin', 'project_admin', 'senior_survey_men'];

    /** @var array<int, string> */
    public const PROJECT_ADMIN_ROLE_SLUGS = ['admin', 'project_admin', 'project-admin'];

    /** @var array<int, string> */
    public const SENIOR_SURVEY_MEN_ROLE_SLUGS = ['senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'];

    /**
     * Resolve Supervisor recipients for a project/company:
     * project-assigned manager/project_admin/review_approver + project creator (if Member) + company-level supervisors if project has none.
     *
     * @return Collection<int, Model>
     */
    public function resolveSupervisors(Project|ConstructionProject|null $project = null, ?int $companyId = null, ?Model $excludeActor = null): Collection
    {
        $recipients = collect();
        $resolvedCompanyId = $companyId ?? ($project?->company_id ? (int) $project->company_id : null);

        if ($project) {
            // 1. Project team members holding supervisor roles
            $projectTeam = ProjectTeamMember::query()
                ->with(['member', 'role'])
                ->where('project_id', $project->id)
                ->where('status', 'active')
                ->get();

            foreach ($projectTeam as $ptm) {
                $slug = strtolower((string) ($ptm->role?->slug ?? $ptm->role ?? ''));
                if ($ptm->member && in_array($slug, self::SUPERVISOR_ROLE_SLUGS, true)) {
                    $recipients->push($ptm->member);
                }
            }

            // 2. MemberRoleAssignment scoped to project
            $roleIds = $this->roleIdsForSlugs(self::SUPERVISOR_ROLE_SLUGS, $resolvedCompanyId);
            if ($roleIds !== []) {
                $assignedMemberIds = MemberRoleAssignment::query()
                    ->where('project_id', $project->id)
                    ->where('status', 1)
                    ->whereIn('role_id', $roleIds)
                    ->pluck('member_id')
                    ->all();

                if ($assignedMemberIds !== []) {
                    $recipients = $recipients->merge(Member::query()->whereIn('id', $assignedMemberIds)->get());
                }
            }

            // 3. Project creator/lead if Member (or SuperAdmin fallback below)
            if ($project->created_by_type === Member::class && $project->created_by_id) {
                $creator = Member::query()->find($project->created_by_id);
                if ($creator) {
                    $recipients->push($creator);
                }
            }
        }

        // 4. Fallback to company-wide supervisors when no project-specific supervisor was resolved
        if ($recipients->isEmpty() && $resolvedCompanyId) {
            $recipients = $recipients->merge($this->membersByRoleSlugsInCompany(self::SUPERVISOR_ROLE_SLUGS, $resolvedCompanyId));
        }

        // 5. Fallback to project creator SuperAdmin if still empty
        if ($recipients->isEmpty() && $project && $project->created_by_type === SuperAdmin::class && $project->created_by_id) {
            $sa = SuperAdmin::query()->find($project->created_by_id);
            if ($sa) {
                $recipients->push($sa);
            }
        }

        return $this->filterActiveAndUnique($recipients, $excludeActor);
    }

    /**
     * Resolve Admin recipients for a company/project (`admin`, `project_admin` Members + project/company SuperAdmins).
     *
     * @return Collection<int, Model>
     */
    public function resolveAdmins(Project|ConstructionProject|null $project = null, ?int $companyId = null, bool $includeSuperAdmin = true, ?Model $excludeActor = null): Collection
    {
        $resolvedCompanyId = $companyId ?? ($project?->company_id ? (int) $project->company_id : null);
        $recipients = collect();

        if ($project) {
            // 1. Project team members explicitly holding admin or project_admin roles on this project
            $projectTeam = ProjectTeamMember::query()
                ->with(['member', 'role'])
                ->where('project_id', $project->id)
                ->where('status', 'active')
                ->get();

            foreach ($projectTeam as $ptm) {
                $slug = strtolower((string) ($ptm->role?->slug ?? $ptm->role ?? ''));
                if ($ptm->member && in_array($slug, self::ADMIN_ROLE_SLUGS, true)) {
                    $recipients->push($ptm->member);
                }
            }

            // 2. Project-scoped MemberRoleAssignment for admin / project_admin
            $adminRoleIds = $this->roleIdsForSlugs(self::ADMIN_ROLE_SLUGS, $resolvedCompanyId);
            if ($adminRoleIds !== []) {
                $assignedAdminIds = MemberRoleAssignment::query()
                    ->where('project_id', $project->id)
                    ->where('status', 1)
                    ->whereIn('role_id', $adminRoleIds)
                    ->pluck('member_id')
                    ->all();

                if ($assignedAdminIds !== []) {
                    $recipients = $recipients->merge(Member::query()->whereIn('id', $assignedAdminIds)->get());
                }
            }
        }

        if ($resolvedCompanyId) {
            $recipients = $recipients->merge($this->membersByRoleSlugsInCompany(self::ADMIN_ROLE_SLUGS, $resolvedCompanyId));

            if ($includeSuperAdmin) {
                $recipients = $recipients->merge(
                    SuperAdmin::query()->where('company_id', $resolvedCompanyId)->get()
                );
            }
        }

        if ($includeSuperAdmin && $project) {
            if ($project->created_by_type === SuperAdmin::class && $project->created_by_id) {
                $sa = SuperAdmin::query()->find($project->created_by_id);
                if ($sa) {
                    $recipients->push($sa);
                }
            }

            if ($project->company_id && \Illuminate\Support\Facades\Schema::hasColumn('construction_companies', 'created_by_id')) {
                $company = $project->relationLoaded('company') ? $project->company : $project->company()->first();
                if ($company && ($company->created_by_type ?? null) === SuperAdmin::class && ! empty($company->created_by_id)) {
                    $companyOwnerSa = SuperAdmin::query()->find($company->created_by_id);
                    if ($companyOwnerSa) {
                        $recipients->push($companyOwnerSa);
                    }
                }
            }
        }

        return $this->filterActiveAndUnique($recipients, $excludeActor);
    }

    /**
     * Resolve Senior Survey Men assigned to a specific project.
     * Falls back to a sole company Senior Survey Man when no explicit project assignment exists yet.
     *
     * @return Collection<int, Model>
     */
    public function resolveProjectSeniorSurveyMen(Project|ConstructionProject|null $project = null, ?int $companyId = null, ?Model $excludeActor = null): Collection
    {
        $resolvedCompanyId = $companyId ?? ($project?->company_id ? (int) $project->company_id : null);
        $recipients = collect();

        if ($project) {
            // 1. Project team members assigned as Senior Survey Men (by assignment_scope or role slug)
            $projectTeam = ProjectTeamMember::query()
                ->with(['member', 'role'])
                ->where('project_id', $project->id)
                ->where('status', 'active')
                ->get();

            foreach ($projectTeam as $ptm) {
                $scope = strtolower(trim((string) ($ptm->assignment_scope ?? '')));
                $slug = strtolower(trim((string) ($ptm->role?->slug ?? $ptm->role ?? '')));
                if (
                    $ptm->member
                    && ($scope === 'senior_survey_men' || in_array($slug, self::SENIOR_SURVEY_MEN_ROLE_SLUGS, true))
                ) {
                    $recipients->push($ptm->member);
                }
            }

            // 2. Project-scoped MemberRoleAssignment for senior_survey_men
            $seniorRoleIds = $this->roleIdsForSlugs(self::SENIOR_SURVEY_MEN_ROLE_SLUGS, $resolvedCompanyId);
            if ($seniorRoleIds !== []) {
                $assignedMemberIds = MemberRoleAssignment::query()
                    ->where('project_id', $project->id)
                    ->where('status', 1)
                    ->whereIn('role_id', $seniorRoleIds)
                    ->pluck('member_id')
                    ->all();

                if ($assignedMemberIds !== []) {
                    $recipients = $recipients->merge(Member::query()->whereIn('id', $assignedMemberIds)->get());
                }
            }
        }

        // 3. Company fallback: when there is no project context, or when the company has exactly 1 Senior Survey Man
        if ($recipients->isEmpty() && $resolvedCompanyId) {
            $companySeniors = $this->membersByRoleSlugsInCompany(['senior_survey_men'], $resolvedCompanyId);
            if ($project === null || $companySeniors->count() === 1) {
                $recipients = $recipients->merge($companySeniors);
            }
        }

        return $this->filterActiveAndUnique($recipients, $excludeActor);
    }

    /**
     * Resolve all task oversight recipients for a project:
     * Project Admins, Super Admins, assigned Senior Survey Men, and Supervisors (deduplicated).
     *
     * @return Collection<int, Model>
     */
    public function resolveTaskOversightRecipients(Project|ConstructionProject|null $project = null, ?int $companyId = null, ?Model $excludeActor = null): Collection
    {
        $resolvedCompanyId = $companyId ?? ($project?->company_id ? (int) $project->company_id : null);
        $recipients = collect();

        // 1. Project Admins (admin / project_admin)
        if ($project) {
            $projectTeam = ProjectTeamMember::query()
                ->with(['member', 'role'])
                ->where('project_id', $project->id)
                ->where('status', 'active')
                ->get();

            foreach ($projectTeam as $ptm) {
                $slug = strtolower(trim((string) ($ptm->role?->slug ?? $ptm->role ?? '')));
                if ($ptm->member && in_array($slug, self::PROJECT_ADMIN_ROLE_SLUGS, true)) {
                    $recipients->push($ptm->member);
                }
            }

            $projectAdminRoleIds = $this->roleIdsForSlugs(self::PROJECT_ADMIN_ROLE_SLUGS, $resolvedCompanyId);
            if ($projectAdminRoleIds !== []) {
                $assignedAdminIds = MemberRoleAssignment::query()
                    ->where('project_id', $project->id)
                    ->where('status', 1)
                    ->whereIn('role_id', $projectAdminRoleIds)
                    ->pluck('member_id')
                    ->all();

                if ($assignedAdminIds !== []) {
                    $recipients = $recipients->merge(Member::query()->whereIn('id', $assignedAdminIds)->get());
                }
            }
        }

        if ($resolvedCompanyId) {
            $recipients = $recipients->merge($this->membersByRoleSlugsInCompany(['admin', 'project_admin'], $resolvedCompanyId));

            // 2. Super Admins in company
            $recipients = $recipients->merge(
                SuperAdmin::query()->where('company_id', $resolvedCompanyId)->get()
            );
        }

        if ($project) {
            if ($project->created_by_type === SuperAdmin::class && $project->created_by_id) {
                $sa = SuperAdmin::query()->find($project->created_by_id);
                if ($sa) {
                    $recipients->push($sa);
                }
            }

            if ($project->company_id && \Illuminate\Support\Facades\Schema::hasColumn('construction_companies', 'created_by_id')) {
                $company = $project->relationLoaded('company') ? $project->company : $project->company()->first();
                if ($company && ($company->created_by_type ?? null) === SuperAdmin::class && ! empty($company->created_by_id)) {
                    $companyOwnerSa = SuperAdmin::query()->find($company->created_by_id);
                    if ($companyOwnerSa) {
                        $recipients->push($companyOwnerSa);
                    }
                }
            }
        }

        // 3. Senior Survey Men assigned to this project (or sole company fallback)
        $recipients = $recipients->merge($this->resolveProjectSeniorSurveyMen($project, $resolvedCompanyId, $excludeActor));

        // 4. Supervisors (preserve existing supervisor delivery)
        $recipients = $recipients->merge($this->resolveSupervisors($project, $resolvedCompanyId, $excludeActor));

        return $this->filterActiveAndUnique($recipients, $excludeActor);
    }

    /**
     * Resolve all active project team members.
     *
     * @return Collection<int, Member>
     */
    public function resolveProjectTeam(Project|ConstructionProject $project, ?Model $excludeActor = null): Collection
    {
        $memberIds = ProjectTeamMember::query()
            ->where('project_id', $project->id)
            ->where('status', 'active')
            ->pluck('member_id')
            ->all();

        $members = $memberIds !== []
            ? Member::query()->whereIn('id', $memberIds)->get()
            : collect();

        return $this->filterActiveAndUnique($members, $excludeActor);
    }

    /**
     * Resolve active assignees on a Task.
     *
     * @return Collection<int, Member>
     */
    public function resolveTaskAssignees(Task|ExecutionTask $task, ?Model $excludeActor = null): Collection
    {
        if ($task instanceof ExecutionTask) {
            $memberIds = ExecutionTaskAssignee::query()
                ->where('execution_task_id', $task->id)
                ->where('status', 'active')
                ->pluck('member_id')
                ->filter()
                ->unique()
                ->all();

            if ($memberIds === [] && $task->supervisor_member_id) {
                $memberIds = [(int) $task->supervisor_member_id];
            }
        } else {
            $memberIds = TaskAssignment::query()
                ->where('task_id', $task->id)
                ->whereNotIn('status', ['revoked', 'rejected', 'transferred'])
                ->pluck('assigned_to')
                ->filter()
                ->unique()
                ->all();

            if ($memberIds === [] && $task->assigned_to) {
                $memberIds = [(int) $task->assigned_to];
            }
        }

        $members = $memberIds !== []
            ? Member::query()->whereIn('id', $memberIds)->get()
            : collect();

        return $this->filterActiveAndUnique($members, $excludeActor);
    }

    /**
     * Resolve Surveyors on a project (or specific task assignees).
     *
     * @return Collection<int, Member>
     */
    public function resolveProjectSurveyors(Project|ConstructionProject $project, ?Model $excludeActor = null): Collection
    {
        $projectTeam = ProjectTeamMember::query()
            ->with(['member', 'role'])
            ->where('project_id', $project->id)
            ->where('status', 'active')
            ->get();

        $surveyors = collect();
        foreach ($projectTeam as $ptm) {
            $slug = strtolower((string) ($ptm->role?->slug ?? $ptm->role ?? ''));
            if ($ptm->member && ($slug === 'surveyor' || $ptm->member->hasRole('surveyor', $project->id))) {
                $surveyors->push($ptm->member);
            }
        }

        return $this->filterActiveAndUnique($surveyors, $excludeActor);
    }

    /**
     * Resolve Drivers assigned to a project or specific VehicleAssignment.
     *
     * @return Collection<int, Member>
     */
    public function resolveDriversForProject(Project|ConstructionProject $project, ?Model $excludeActor = null): Collection
    {
        $driverIds = VehicleAssignment::query()
            ->where('project_id', $project->id)
            ->where('status', 'active')
            ->pluck('driver_member_id')
            ->filter()
            ->unique()
            ->all();

        $members = $driverIds !== []
            ? Member::query()->whereIn('id', $driverIds)->get()
            : collect();

        return $this->filterActiveAndUnique($members, $excludeActor);
    }

    /**
     * @param  array<int, string>  $slugs
     * @return Collection<int, Member>
     */
    public function membersByRoleSlugsInCompany(array $slugs, int $companyId): Collection
    {
        $roleIds = $this->roleIdsForSlugs($slugs, $companyId);
        $companySpecificRoleIds = ConstructionRole::query()
            ->whereIn('slug', array_map(static fn (string $s): string => strtolower(trim($s)), $slugs))
            ->where('company_id', $companyId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $superAdminIds = SuperAdmin::query()->where('company_id', $companyId)->pluck('id')->all();

        $memberIdsFromAssignments = $roleIds !== []
            ? MemberRoleAssignment::query()
                ->where('status', 1)
                ->whereNull('project_id')
                ->whereIn('role_id', $roleIds)
                ->pluck('member_id')
                ->all()
            : [];

        $memberIdsFromCompanyScopedRoles = $companySpecificRoleIds !== []
            ? MemberRoleAssignment::query()
                ->where('status', 1)
                ->whereNull('project_id')
                ->whereIn('role_id', $companySpecificRoleIds)
                ->pluck('member_id')
                ->all()
            : [];

        $query = Member::query()->where('status', Member::STATUS_ACTIVE);

        if ($superAdminIds !== []) {
            $query->where(function ($sub) use ($superAdminIds, $memberIdsFromCompanyScopedRoles) {
                $sub->whereIn('created_by', $superAdminIds);
                if ($memberIdsFromCompanyScopedRoles !== []) {
                    $sub->orWhereIn('id', $memberIdsFromCompanyScopedRoles);
                }
            });
        } elseif ($memberIdsFromCompanyScopedRoles !== []) {
            $query->whereIn('id', $memberIdsFromCompanyScopedRoles);
        } elseif ($memberIdsFromAssignments !== []) {
            $query->whereIn('id', $memberIdsFromAssignments);
        } else {
            return collect();
        }

        return $query->get()->filter(static function (Member $member) use ($slugs, $memberIdsFromAssignments): bool {
            if (in_array($member->id, $memberIdsFromAssignments, true)) {
                return true;
            }

            foreach ($slugs as $slug) {
                if ($member->hasRole($slug, null, false)) {
                    return true;
                }
            }

            return false;
        })->values();
    }

    /**
     * @param  array<int, string>  $slugs
     * @return array<int, int>
     */
    private function roleIdsForSlugs(array $slugs, ?int $companyId): array
    {
        $normalized = array_map(static fn (string $s): string => strtolower(trim($s)), $slugs);

        return ConstructionRole::query()
            ->whereIn('slug', $normalized)
            ->when(
                $companyId !== null,
                static fn ($q) => $q->where(function ($sub) use ($companyId) {
                    $sub->where('company_id', $companyId)->orWhereNull('company_id');
                }),
                static fn ($q) => $q->whereNull('company_id')
            )
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  Collection<int, Model>  $candidates
     * @return Collection<int, Model>
     */
    private function filterActiveAndUnique(Collection $candidates, ?Model $excludeActor = null): Collection
    {
        $seen = [];
        $result = collect();

        foreach ($candidates as $candidate) {
            if (! $candidate instanceof Model || ! $candidate->getKey()) {
                continue;
            }

            if ($excludeActor && $candidate::class === $excludeActor::class && (int) $candidate->getKey() === (int) $excludeActor->getKey()) {
                continue;
            }

            if ($candidate instanceof Member && $candidate->status !== null && (int) $candidate->status !== Member::STATUS_ACTIVE) {
                continue;
            }

            if ($candidate instanceof SuperAdmin && isset($candidate->status) && (int) $candidate->status === 0) {
                continue;
            }

            $key = $candidate::class . ':' . $candidate->getKey();
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $result->push($candidate);
        }

        return $result;
    }
}
