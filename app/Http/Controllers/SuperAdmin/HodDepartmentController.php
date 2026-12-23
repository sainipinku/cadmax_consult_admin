<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\HodDepartment;
use App\Models\Member;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Construction\CompanyRoleProvisioningService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Construction\ProjectSeniorSurveyAssignmentService;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class HodDepartmentController extends Controller
{
    private const SENIOR_ROLE_SLUGS = [
        'senior_survey_men',
        'senior-survey-men',
        'senior_survey_man',
        'senior-survey-man',
        'senior_surveyor',
        'senior-surveyor',
    ];

    private function isProductOwner(SuperAdmin $actor): bool
    {
        return (int) $actor->id === 1
            || (string) $actor->id === '1'
            || (int) ($actor->is_project_owner ?? 0) === 1;
    }

    private function authenticatedSuperAdmin(): SuperAdmin
    {
        $user = Auth::guard('superadmin')->user();
        abort_unless(
            $user instanceof SuperAdmin && ($this->isProductOwner($user) || !empty($user->company_id)),
            403,
            'Only a Super Admin can manage Senior Surveyors.'
        );

        return $user;
    }

    private function companySuperAdmin(): SuperAdmin
    {
        $user = Auth::guard('superadmin')->user();
        abort_unless($user instanceof SuperAdmin && $user->company_id, 403, 'Only a Company Super Admin can manage HOD Departments.');

        return $user;
    }

    private function log(SuperAdmin $actor, string $action, string $description, ?int $hodMemberId = null, ?int $companyId = null): void
    {
        $resolvedCompanyId = $companyId ?: ($actor->company_id ? (int) $actor->company_id : null);
        if ($resolvedCompanyId === null || !Schema::hasTable('hod_activity_logs')) {
            return;
        }

        DB::table('hod_activity_logs')->insert([
            'company_id' => $resolvedCompanyId,
            'actor_super_admin_id' => $actor->id,
            'hod_member_id' => $hodMemberId,
            'action' => $action,
            'description' => $description,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function hodForCompany(SuperAdmin $actor, int $memberId): HodDepartment
    {
        $hod = HodDepartment::where('company_id', $actor->company_id)->where('member_id', $memberId)->firstOrFail();
        abort_unless($hod->super_admin_id === $actor->id, 403);

        return $hod;
    }

    /**
     * Ensure the default senior_survey_men role exists and return [Role, ConstructionRole].
     *
     * @return array{0: Role, 1: ConstructionRole}
     */
    private function ensureSeniorSurveyRoleForCompanyId(?int $companyId, bool $syncAllCompanies = false): array
    {
        app(CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned(
            $companyId,
            syncAllCompanies: $syncAllCompanies
        );

        $legacyRole = Role::where('slug', 'senior_survey_men')->firstOrFail();
        $companyRole = ($companyId
            ? ConstructionRole::where('company_id', $companyId)->where('slug', 'senior_survey_men')->first()
            : null)
            ?? ConstructionRole::whereNull('company_id')->where('slug', 'senior_survey_men')->first()
            ?? ConstructionRole::where('slug', 'senior_survey_men')->orderBy('id')->firstOrFail();

        return [$legacyRole, $companyRole];
    }

    private function assignSeniorSurveyMenRole(Member $member, Role $legacyRole, ConstructionRole $companyRole): void
    {
        $member->roles = [$legacyRole->id];
        $member->save();

        DB::table('construction_member_role_assignments')->updateOrInsert(
            [
                'member_id' => $member->id,
                'role_id' => $companyRole->id,
                'project_id' => null,
            ],
            [
                'status' => 1,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        Member::clearInstanceCacheForMember((int) $member->id);
        ReferenceCatalogCache::forgetSystemRoles();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
    }

    /**
     * Decode the raw `roles` column without triggering Member::getRolesAttribute().
     *
     * @return array<int, mixed>
     */
    private function rawMemberRoles(Member $member): array
    {
        $raw = $member->getRawOriginal('roles');
        if ($raw === null) {
            $raw = $member->getAttributes()['roles'] ?? null;
        }
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private function memberActivelyHoldsSeniorSurveyRole(
        Member $member,
        array $legacySeniorRoleIds,
        array $activeAssignedMemberIds,
        array $deactivatedAssignedMemberIds,
        array $hodListedMemberIds
    ): bool {
        $memberId = (int) $member->id;

        if (in_array($memberId, $activeAssignedMemberIds, true)) {
            return true;
        }

        // Explicitly deactivated/removed assignment takes precedence over stale or colliding legacy role IDs (e.g. [1]).
        if (in_array($memberId, $deactivatedAssignedMemberIds, true)) {
            return false;
        }

        $rawRoles = $this->rawMemberRoles($member);
        foreach ($rawRoles as $entry) {
            if (is_numeric($entry) && in_array((int) $entry, $legacySeniorRoleIds, true)) {
                return true;
            }
            if (is_string($entry) && in_array(strtolower(trim($entry)), self::SENIOR_ROLE_SLUGS, true)) {
                return true;
            }
        }

        $isOnlyDefaultMemberRole = count($rawRoles) === 1
            && (is_numeric($rawRoles[0]) ? (int) $rawRoles[0] === 1 : trim((string) $rawRoles[0]) === '1');

        $matchesListingOrSlug = in_array($memberId, $hodListedMemberIds, true)
            || str_starts_with((string) $member->slug, 'senior-survey');

        if (
            $matchesListingOrSlug
            && !in_array($memberId, $deactivatedAssignedMemberIds, true)
            && !$isOnlyDefaultMemberRole
        ) {
            return true;
        }

        return false;
    }

    /**
     * Resolve [?Company, ?string $companyName, ?int $ownerSuperAdminId] for a member.
     *
     * @param array<int, int> $roleCompanyMap
     * @param array<int, array{company_id: ?int, hod_member_id: ?int, company_name: ?string}> $hodCompanyMap
     * @return array{0: ?Company, 1: ?string, 2: ?int}
     */
    private function resolveCompanyForMember(
        Member $member,
        ?Collection $companiesById = null,
        ?Collection $companiesByLowerName = null,
        ?Collection $superAdminsById = null,
        ?Collection $membersWalkMap = null,
        array $roleCompanyMap = [],
        array $hodCompanyMap = []
    ): array {
        $companiesById = $companiesById ?? Company::get(['id', 'name'])->keyBy('id');
        $companiesByLowerName = $companiesByLowerName ?? $companiesById->keyBy(fn (Company $c) => strtolower(trim((string) $c->name)));
        $superAdminsById = $superAdminsById ?? SuperAdmin::get(['id', 'company_id'])->keyBy('id');
        $membersWalkMap = $membersWalkMap ?? collect();

        $company = null;
        $ownerSuperAdminId = null;
        $fallbackCompanyName = $member->company_name ?: null;
        $memberId = (int) $member->id;

        // 1. Explicit company_id attribute on member (if column exists/loaded)
        if (!empty($member->company_id)) {
            $company = $companiesById->get((int) $member->company_id);
        }

        // 2. Active company-scoped senior_survey_men assignment
        if (!$company && isset($roleCompanyMap[$memberId])) {
            $company = $companiesById->get((int) $roleCompanyMap[$memberId]);
        }

        // 3. Walk created_by chain through SuperAdmins / Members
        if ($member->created_by) {
            $currentCreatorId = (int) $member->created_by;
            $visited = [];
            while ($currentCreatorId && !in_array($currentCreatorId, $visited, true)) {
                $visited[] = $currentCreatorId;
                $sa = $superAdminsById->get($currentCreatorId);
                if ($sa) {
                    if ($ownerSuperAdminId === null && $sa->company_id) {
                        $ownerSuperAdminId = (int) $sa->id;
                    }
                    if (!$company && $sa->company_id) {
                        $company = $companiesById->get((int) $sa->company_id);
                    }
                    if ($company) {
                        break;
                    }
                }

                $parentMember = $membersWalkMap->get($currentCreatorId);
                if (!$parentMember) {
                    break;
                }
                if (empty($fallbackCompanyName) && !empty($parentMember->company_name)) {
                    $fallbackCompanyName = $parentMember->company_name;
                }
                $currentCreatorId = (int) ($parentMember->created_by ?? 0);
            }
        }

        // 4. Existing hod_senior_surveyors mapping
        $hodMeta = $hodCompanyMap[$memberId] ?? null;
        if ($hodMeta) {
            if (!$company && !empty($hodMeta['company_id'])) {
                $company = $companiesById->get((int) $hodMeta['company_id']);
            }
            if ($ownerSuperAdminId === null && !empty($hodMeta['hod_member_id'])) {
                $hodSa = $superAdminsById->get((int) $hodMeta['hod_member_id']);
                if ($hodSa && (!$company || (int) $hodSa->company_id === (int) $company->id)) {
                    $ownerSuperAdminId = (int) $hodSa->id;
                }
            }
            if (empty($fallbackCompanyName) && !empty($hodMeta['company_name'])) {
                $fallbackCompanyName = $hodMeta['company_name'];
            }
        }

        // 5. Match company_name case-insensitively
        if (!$company && !empty($member->company_name)) {
            $company = $companiesByLowerName->get(strtolower(trim((string) $member->company_name)));
        }
        if (!$company && !empty($fallbackCompanyName)) {
            $company = $companiesByLowerName->get(strtolower(trim((string) $fallbackCompanyName)));
        }

        if ($company && $ownerSuperAdminId === null) {
            $companySa = $superAdminsById
                ->filter(fn (SuperAdmin $sa) => (int) ($sa->company_id ?? 0) === (int) $company->id)
                ->sortBy('id')
                ->first();
            if ($companySa) {
                $ownerSuperAdminId = (int) $companySa->id;
            }
        }

        $companyName = $company?->name ?: $fallbackCompanyName;

        return [$company, $companyName, $ownerSuperAdminId];
    }

    /**
     * @return array{0: ?Company, 1: ?string, 2: ?int}
     */
    private function resolveSingleMemberCompany(Member $member): array
    {
        $roleCompanyMap = [];
        $seniorRoleIds = ConstructionRole::whereIn('slug', self::SENIOR_ROLE_SLUGS)
            ->whereNotNull('company_id')
            ->pluck('company_id', 'id')
            ->all();

        if (!empty($seniorRoleIds) && Schema::hasTable('construction_member_role_assignments')) {
            $assignedCompanyRoleId = DB::table('construction_member_role_assignments')
                ->where('member_id', $member->id)
                ->whereIn('role_id', array_keys($seniorRoleIds))
                ->where('status', 1)
                ->value('role_id');
            if ($assignedCompanyRoleId && isset($seniorRoleIds[$assignedCompanyRoleId])) {
                $roleCompanyMap[(int) $member->id] = (int) $seniorRoleIds[$assignedCompanyRoleId];
            }
        }

        $hodCompanyMap = [];
        if (Schema::hasTable('hod_senior_surveyors')) {
            $hodRow = DB::table('hod_senior_surveyors')
                ->where('senior_surveyor_member_id', $member->id)
                ->orderByDesc('id')
                ->first(['senior_surveyor_member_id', 'company_id', 'hod_member_id', 'company_name']);
            if ($hodRow) {
                $hodCompanyMap[(int) $member->id] = [
                    'company_id' => $hodRow->company_id ? (int) $hodRow->company_id : null,
                    'hod_member_id' => $hodRow->hod_member_id ? (int) $hodRow->hod_member_id : null,
                    'company_name' => $hodRow->company_name ?: null,
                ];
            }
        }

        $membersWalkMap = Member::withTrashed()->get(['id', 'created_by', 'company_name'])->keyBy('id');

        return $this->resolveCompanyForMember(
            $member,
            roleCompanyMap: $roleCompanyMap,
            hodCompanyMap: $hodCompanyMap,
            membersWalkMap: $membersWalkMap
        );
    }

    private function syncSeniorSurveyorTeamRow(?int $hodSuperAdminId, ?Company $company, ?string $companyName, Member $member): void
    {
        if (!Schema::hasTable('hod_senior_surveyors') || !$hodSuperAdminId) {
            return;
        }

        DB::table('hod_senior_surveyors')->updateOrInsert(
            [
                'hod_member_id' => $hodSuperAdminId,
                'senior_surveyor_member_id' => $member->id,
            ],
            [
                'company_id' => $company?->id,
                'company_name' => $company?->name ?? $companyName,
                'name' => $member->name,
                'username' => $member->username,
                'email' => $member->email,
                'phone' => $member->phone,
                'role' => 'Senior Surveyor / Survey Man',
                'status' => (int) $member->status,
                'member_created_at' => $member->created_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    private function memberHoldsSeniorRoleCurrently(Member $member, ?int $companyId): bool
    {
        $legacySeniorRoleIds = Role::withTrashed()
            ->whereIn('slug', self::SENIOR_ROLE_SLUGS)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $cRoleIds = ConstructionRole::whereIn('slug', self::SENIOR_ROLE_SLUGS)
            ->when($companyId, function ($q) use ($companyId) {
                $q->where(function ($sq) use ($companyId) {
                    $sq->where('company_id', $companyId)->orWhereNull('company_id');
                });
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $activeIds = [];
        $deactivatedIds = [];
        if (!empty($cRoleIds) && Schema::hasTable('construction_member_role_assignments')) {
            $activeIds = DB::table('construction_member_role_assignments')
                ->where('member_id', $member->id)
                ->whereIn('role_id', $cRoleIds)
                ->where('status', 1)
                ->pluck('member_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $deactivatedIds = DB::table('construction_member_role_assignments')
                ->where('member_id', $member->id)
                ->whereIn('role_id', $cRoleIds)
                ->where('status', 0)
                ->pluck('member_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $hodIds = [];
        if (Schema::hasTable('hod_senior_surveyors')) {
            $hodIds = DB::table('hod_senior_surveyors')
                ->where('senior_surveyor_member_id', $member->id)
                ->pluck('senior_surveyor_member_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return $this->memberActivelyHoldsSeniorSurveyRole($member, $legacySeniorRoleIds, $activeIds, $deactivatedIds, $hodIds);
    }

    public function index(Request $request)
    {
        $actor = $this->authenticatedSuperAdmin();
        $isProductOwner = $this->isProductOwner($actor);
        $actorCompanyId = $actor->company_id ? (int) $actor->company_id : null;

        [$legacyRole] = $this->ensureSeniorSurveyRoleForCompanyId(
            $isProductOwner ? $actorCompanyId : $actorCompanyId,
            syncAllCompanies: $isProductOwner
        );

        $search = trim((string) $request->input('search', ''));
        $filterCompanyId = $request->filled('company_id') ? (int) $request->input('company_id') : null;

        $legacySeniorRoleIds = Role::withTrashed()
            ->whereIn('slug', self::SENIOR_ROLE_SLUGS)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if (!in_array((int) $legacyRole->id, $legacySeniorRoleIds, true)) {
            $legacySeniorRoleIds[] = (int) $legacyRole->id;
        }

        $seniorCRoles = ConstructionRole::whereIn('slug', self::SENIOR_ROLE_SLUGS)
            ->when(!$isProductOwner && $actorCompanyId, function ($q) use ($actorCompanyId) {
                $q->where(function ($sq) use ($actorCompanyId) {
                    $sq->where('company_id', $actorCompanyId)->orWhereNull('company_id');
                });
            })
            ->get(['id', 'company_id']);

        $seniorRoleIds = $seniorCRoles->pluck('id')->map(fn ($id) => (int) $id)->all();
        $cRoleCompanyById = $seniorCRoles->pluck('company_id', 'id')->all();

        $activeAssignedMemberIds = [];
        $deactivatedAssignedMemberIds = [];
        $roleCompanyMap = [];

        if (!empty($seniorRoleIds) && Schema::hasTable('construction_member_role_assignments')) {
            $assignments = DB::table('construction_member_role_assignments')
                ->whereIn('role_id', $seniorRoleIds)
                ->get(['member_id', 'role_id', 'status']);

            foreach ($assignments as $assignment) {
                $mId = (int) $assignment->member_id;
                $rId = (int) $assignment->role_id;
                if ((int) $assignment->status === 1) {
                    $activeAssignedMemberIds[] = $mId;
                    if (!isset($roleCompanyMap[$mId]) && !empty($cRoleCompanyById[$rId])) {
                        $roleCompanyMap[$mId] = (int) $cRoleCompanyById[$rId];
                    }
                } else {
                    $deactivatedAssignedMemberIds[] = $mId;
                }
            }

            $activeAssignedMemberIds = array_values(array_unique($activeAssignedMemberIds));
            $deactivatedAssignedMemberIds = array_values(array_unique($deactivatedAssignedMemberIds));
        }

        $companiesById = Company::get(['id', 'name'])->keyBy('id');
        $companiesByLowerName = $companiesById->keyBy(fn (Company $c) => strtolower(trim((string) $c->name)));
        $superAdminsById = SuperAdmin::get(['id', 'company_id'])->keyBy('id');
        $actorCompanySuperAdminIds = (!$isProductOwner && $actorCompanyId)
            ? $superAdminsById
                ->filter(fn (SuperAdmin $sa) => (int) ($sa->company_id ?? 0) === $actorCompanyId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $hodListedMemberIds = [];
        $hodCompanyMap = [];
        if (Schema::hasTable('hod_senior_surveyors')) {
            $hodQuery = DB::table('hod_senior_surveyors');
            if (!$isProductOwner && $actorCompanyId) {
                $hodQuery->where(function ($q) use ($actorCompanyId, $actorCompanySuperAdminIds) {
                    $q->where('company_id', $actorCompanyId);
                    if (!empty($actorCompanySuperAdminIds)) {
                        $q->orWhereIn('hod_member_id', $actorCompanySuperAdminIds);
                    }
                });
            }

            $hodRows = $hodQuery->get(['senior_surveyor_member_id', 'company_id', 'hod_member_id', 'company_name']);
            foreach ($hodRows as $row) {
                $mId = (int) $row->senior_surveyor_member_id;
                $hodListedMemberIds[] = $mId;
                $hodCompanyMap[$mId] = [
                    'company_id' => $row->company_id ? (int) $row->company_id : null,
                    'hod_member_id' => $row->hod_member_id ? (int) $row->hod_member_id : null,
                    'company_name' => $row->company_name ?: null,
                ];
            }
            $hodListedMemberIds = array_values(array_unique($hodListedMemberIds));
        }

        $candidates = Member::query()
            ->where(function ($query) use ($legacySeniorRoleIds, $activeAssignedMemberIds, $hodListedMemberIds) {
                foreach ($legacySeniorRoleIds as $roleId) {
                    $query->orWhereJsonContains('roles', $roleId)
                        ->orWhereJsonContains('roles', (string) $roleId);
                }
                foreach (self::SENIOR_ROLE_SLUGS as $slug) {
                    $query->orWhereJsonContains('roles', $slug);
                }
                $query->orWhere('slug', 'like', 'senior-survey%');

                if (!empty($activeAssignedMemberIds)) {
                    $query->orWhereIn('id', $activeAssignedMemberIds);
                }
                if (!empty($hodListedMemberIds)) {
                    $query->orWhereIn('id', $hodListedMemberIds);
                }
            })
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%");
            }))
            ->latest()
            ->get();

        $membersWalkMap = Member::withTrashed()->get(['id', 'created_by', 'company_name'])->keyBy('id');

        $seniorSurveyors = $candidates->filter(function (Member $member) use (
            $isProductOwner,
            $actor,
            $actorCompanyId,
            $filterCompanyId,
            $legacySeniorRoleIds,
            $activeAssignedMemberIds,
            $deactivatedAssignedMemberIds,
            $hodListedMemberIds,
            $companiesById,
            $companiesByLowerName,
            $superAdminsById,
            $membersWalkMap,
            $roleCompanyMap,
            $hodCompanyMap
        ): bool {
            $memberId = (int) $member->id;
            $holdsRole = $this->memberActivelyHoldsSeniorSurveyRole(
                $member,
                $legacySeniorRoleIds,
                $activeAssignedMemberIds,
                $deactivatedAssignedMemberIds,
                $hodListedMemberIds
            );

            if (!$holdsRole) {
                if (in_array($memberId, $hodListedMemberIds, true) && Schema::hasTable('hod_senior_surveyors')) {
                    DB::table('hod_senior_surveyors')
                        ->where('senior_surveyor_member_id', $memberId)
                        ->delete();
                }
                return false;
            }

            [$resolvedCompany, $resolvedCompanyName, $ownerSuperAdminId] = $this->resolveCompanyForMember(
                $member,
                $companiesById,
                $companiesByLowerName,
                $superAdminsById,
                $membersWalkMap,
                $roleCompanyMap,
                $hodCompanyMap
            );

            if (!$isProductOwner) {
                $matchesCompany = ($resolvedCompany && $actorCompanyId && (int) $resolvedCompany->id === $actorCompanyId)
                    || (!$resolvedCompany && $actor->company?->name && strcasecmp((string) $resolvedCompanyName, (string) $actor->company->name) === 0)
                    || (!$resolvedCompany && (int) $member->created_by === (int) $actor->id);

                if (!$matchesCompany) {
                    return false;
                }
            } elseif ($filterCompanyId) {
                if ((int) ($resolvedCompany?->id ?? 0) !== $filterCompanyId) {
                    return false;
                }
            }

            if ($resolvedCompany) {
                $member->setRelation('company', $resolvedCompany);
            }
            $member->setAttribute('resolved_company_id', $resolvedCompany?->id ? (int) $resolvedCompany->id : null);
            $member->setAttribute('resolved_company_name', $resolvedCompanyName ?: '-');

            $this->syncSeniorSurveyorTeamRow($ownerSuperAdminId, $resolvedCompany, $resolvedCompanyName, $member);

            return true;
        })->values();

        $companies = $isProductOwner
            ? Company::where('status', 'active')->orderBy('name')->get(['id', 'name'])
            : [];

        return Inertia::render('SuperAdmin/HodDepartment/Index', [
            'seniorSurveyors' => $seniorSurveyors,
            'company' => $actor->company,
            'isProjectOwner' => $isProductOwner,
            'companies' => $companies,
            'filters' => [
                'search' => $request->input('search', ''),
                'company_id' => $request->input('company_id', ''),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $actor = $this->companySuperAdmin();
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('members', 'email')],
            'phone' => ['nullable', 'string', 'digits:10', Rule::unique('members', 'phone')],
            'username' => ['required', 'string', 'max:255', Rule::unique('members', 'username')],
            'password' => 'required|string|min:6|confirmed',
            'department' => 'nullable|string|max:255',
            'designation' => 'nullable|string|max:255',
            'profile_photo' => 'nullable|image|max:2048',
            'permissions' => 'nullable|array',
        ]);

        $image = $request->hasFile('profile_photo')
            ? $request->file('profile_photo')->store('members_photos', 'public')
            : null;

        $member = Member::create([
            'created_by' => $actor->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'username' => $data['username'],
            'password' => $data['password'],
            'status' => 1,
            'roles' => ['hod'],
            'slug' => 'hod-' . uniqid(),
            'company_name' => $actor->company?->name,
            'image' => $image,
        ]);

        HodDepartment::create([
            'company_id' => $actor->company_id,
            'super_admin_id' => $actor->id,
            'member_id' => $member->id,
            'department' => $data['department'] ?? 'HOD Department',
            'designation' => $data['designation'] ?? null,
            'permissions' => $data['permissions'] ?? [],
        ]);

        $this->log($actor, 'hod.created', "Created HOD {$member->name}", $member->id);
        return back()->with('success', 'HOD account created successfully.');
    }

    public function update(Request $request, HodDepartment $hodDepartment)
    {
        $actor = $this->companySuperAdmin();
        $hod = $this->hodForCompany($actor, $hodDepartment->member_id);
        $member = $hod->member;
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('members', 'email')->ignore($member->id)],
            'phone' => ['nullable', 'string', 'max:30', Rule::unique('members', 'phone')->ignore($member->id)],
            'username' => ['required', 'string', 'max:255', Rule::unique('members', 'username')->ignore($member->id)],
            'password' => 'nullable|string|min:6',
            'department' => 'nullable|string|max:255',
            'designation' => 'nullable|string|max:255',
            'profile_photo' => 'nullable|image|max:2048',
            'permissions' => 'nullable|array',
        ]);

        $member->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'username' => $data['username'],
        ]);
        if (!empty($data['password'])) {
            $member->password = $data['password'];
        }
        if ($request->hasFile('profile_photo')) {
            if ($member->image) Storage::disk('public')->delete($member->image);
            $member->image = $request->file('profile_photo')->store('members_photos', 'public');
        }
        $member->save();

        $hod->update([
            'department' => $data['department'] ?? $hod->department,
            'designation' => $data['designation'] ?? null,
            'permissions' => $data['permissions'] ?? [],
        ]);
        $this->log($actor, 'hod.updated', "Updated HOD {$member->name}", $member->id);

        return back()->with('success', 'HOD account updated successfully.');
    }

    public function toggleStatus(HodDepartment $hodDepartment)
    {
        $actor = $this->companySuperAdmin();
        $hod = $this->hodForCompany($actor, $hodDepartment->member_id);
        $member = $hod->member;
        $member->status = (int) $member->status === 1 ? 0 : 1;
        $member->save();
        $this->log($actor, 'hod.status_changed', "Changed HOD {$member->name} status", $member->id);

        return back()->with('success', 'HOD status updated.');
    }

    public function storeSenior(Request $request)
    {
        $actor = $this->authenticatedSuperAdmin();
        $isProductOwner = $this->isProductOwner($actor);

        if ($request->filled('phone')) {
            $request->merge(['phone' => preg_replace('/\D/', '', (string) $request->phone) ?: null]);
        }

        $data = $request->validate([
            'company_id' => ($isProductOwner && empty($actor->company_id))
                ? ['required', 'integer', Rule::exists('construction_companies', 'id')]
                : ['nullable', 'integer', Rule::exists('construction_companies', 'id')],
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('members', 'email')],
            'phone' => ['nullable', 'string', 'digits:10', Rule::unique('members', 'phone')],
            'role' => 'required|string|in:Senior Surveyor / Survey Man',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $targetCompanyId = ($isProductOwner && !empty($data['company_id']))
            ? (int) $data['company_id']
            : (int) $actor->company_id;
        $targetCompany = Company::findOrFail($targetCompanyId);

        $owningSuperAdmin = (!$isProductOwner && (int) $actor->company_id === (int) $targetCompany->id)
            ? $actor
            : (SuperAdmin::where('company_id', $targetCompany->id)->orderBy('id')->first() ?? $actor);

        $baseUsername = preg_replace('/[^a-z0-9._-]+/i', '-', strtolower((string) strstr($data['email'], '@', true)));
        $username = trim($baseUsername ?: 'senior-surveyor', '-');
        $counter = 1;
        while (Member::where('username', $username)->exists()) {
            $username = trim($baseUsername ?: 'senior-surveyor', '-') . '-' . $counter++;
        }

        [$legacyRole, $companyRole] = $this->ensureSeniorSurveyRoleForCompanyId((int) $targetCompany->id);

        $member = Member::create([
            'created_by' => $owningSuperAdmin->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'username' => $username,
            'password' => $data['password'],
            'status' => 1,
            'roles' => [$legacyRole->id],
            'slug' => 'senior-survey-men-' . uniqid(),
            'company_name' => $targetCompany->name,
            'registration_source' => 'admin_created',
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);

        $this->assignSeniorSurveyMenRole($member, $legacyRole, $companyRole);
        $this->syncSeniorSurveyorTeamRow((int) $owningSuperAdmin->id, $targetCompany, $targetCompany->name, $member);
        app(ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects((int) $targetCompany->id, $actor);
        $this->log($actor, 'senior_surveyor.created', "Created Senior Surveyor / Survey Man {$member->name}", null, (int) $targetCompany->id);

        return back()->with('success', 'Senior Surveyor created and assigned.');
    }

    public function toggleSeniorStatus(Member $member)
    {
        $actor = $this->authenticatedSuperAdmin();
        $isProductOwner = $this->isProductOwner($actor);

        [$memberCompany, $memberCompanyName, $ownerSuperAdminId] = $this->resolveSingleMemberCompany($member);
        if (!$isProductOwner) {
            abort_unless(
                ($memberCompany && (int) $memberCompany->id === (int) $actor->company_id)
                    || (int) $member->created_by === (int) $actor->id,
                404
            );
        }

        $targetCompanyId = $memberCompany?->id ? (int) $memberCompany->id : ($actor->company_id ? (int) $actor->company_id : null);
        $this->ensureSeniorSurveyRoleForCompanyId($targetCompanyId);
        abort_unless($this->memberHoldsSeniorRoleCurrently($member, $targetCompanyId), 404);

        $member->status = (int) $member->status === 1 ? 0 : 1;
        $member->save();

        $this->syncSeniorSurveyorTeamRow($ownerSuperAdminId ?: ($actor->id), $memberCompany, $memberCompanyName, $member);
        if ($targetCompanyId) {
            app(ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects($targetCompanyId, $actor);
        }
        $this->log($actor, 'senior_surveyor.status_changed', "Changed Senior Surveyor {$member->name} status", null, $targetCompanyId);

        return back()->with('success', 'Senior Surveyor status updated.');
    }

    public function updateSenior(Request $request, Member $member)
    {
        $actor = $this->authenticatedSuperAdmin();
        $isProductOwner = $this->isProductOwner($actor);

        [$memberCompany, $memberCompanyName, $ownerSuperAdminId] = $this->resolveSingleMemberCompany($member);
        if (!$isProductOwner) {
            abort_unless(
                ($memberCompany && (int) $memberCompany->id === (int) $actor->company_id)
                    || (int) $member->created_by === (int) $actor->id,
                404
            );
        }

        if ($request->filled('phone')) {
            $request->merge(['phone' => preg_replace('/\D/', '', (string) $request->phone) ?: null]);
        }

        $targetCompanyId = $memberCompany?->id ? (int) $memberCompany->id : ($actor->company_id ? (int) $actor->company_id : null);
        [$legacyRole, $companyRole] = $this->ensureSeniorSurveyRoleForCompanyId($targetCompanyId);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('members', 'email')->ignore($member->id)],
            'phone' => ['nullable', 'string', 'digits:10', Rule::unique('members', 'phone')->ignore($member->id)],
            'role' => 'required|string|in:Senior Surveyor / Survey Man',
            'password' => 'nullable|string|min:6',
        ]);

        $member->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
        ]);
        if (!empty($data['password'])) {
            $member->password = $data['password'];
        }
        $this->assignSeniorSurveyMenRole($member, $legacyRole, $companyRole);
        $this->syncSeniorSurveyorTeamRow($ownerSuperAdminId ?: ($actor->id), $memberCompany, $memberCompanyName, $member);
        if ($targetCompanyId) {
            app(ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects($targetCompanyId, $actor);
        }
        $this->log($actor, 'senior_surveyor.updated', "Updated Senior Surveyor {$member->name}", null, $targetCompanyId);

        return back()->with('success', 'Senior Surveyor updated.');
    }

    public function removeSenior(Member $member)
    {
        $actor = $this->authenticatedSuperAdmin();
        $isProductOwner = $this->isProductOwner($actor);

        [$memberCompany] = $this->resolveSingleMemberCompany($member);
        if (!$isProductOwner) {
            abort_unless(
                ($memberCompany && (int) $memberCompany->id === (int) $actor->company_id)
                    || (int) $member->created_by === (int) $actor->id,
                404
            );
        }

        $targetCompanyId = $memberCompany?->id ? (int) $memberCompany->id : ($actor->company_id ? (int) $actor->company_id : null);

        if (Schema::hasTable('hod_senior_surveyors')) {
            DB::table('hod_senior_surveyors')
                ->where('senior_surveyor_member_id', $member->id)
                ->delete();
        }

        if (Schema::hasTable('construction_project_team_members')) {
            $seniorRoleIds = ConstructionRole::withTrashed()
                ->whereIn('slug', self::SENIOR_ROLE_SLUGS)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            DB::table('construction_project_team_members')
                ->where('member_id', $member->id)
                ->where(function ($q) use ($seniorRoleIds) {
                    $q->where('assignment_scope', 'senior_survey_men');
                    if (!empty($seniorRoleIds)) {
                        $q->orWhereIn('role_id', $seniorRoleIds);
                    }
                })
                ->update(['status' => 'inactive', 'updated_at' => now()]);
        }

        $memberName = $member->name;
        $member->delete();

        if ($targetCompanyId) {
            app(ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects($targetCompanyId, $actor);
        }
        $this->log($actor, 'senior_surveyor.removed', "Removed Senior Surveyor {$memberName}", null, $targetCompanyId);

        return back()->with('success', 'Senior Surveyor removed.');
    }
}
