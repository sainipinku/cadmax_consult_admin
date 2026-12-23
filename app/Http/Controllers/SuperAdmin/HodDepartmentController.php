<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\ConstructionRole;
use App\Models\HodDepartment;
use App\Models\Member;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Construction\CompanyRoleProvisioningService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class HodDepartmentController extends Controller
{
    private function companySuperAdmin(): SuperAdmin
    {
        $user = Auth::guard('superadmin')->user();
        abort_unless($user instanceof SuperAdmin && $user->company_id, 403, 'Only a Company Super Admin can manage HOD Departments.');

        return $user;
    }

    private function log(SuperAdmin $actor, string $action, string $description, ?int $hodMemberId = null): void
    {
        DB::table('hod_activity_logs')->insert([
            'company_id' => $actor->company_id,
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
     * Ensure the company's default senior_survey_men role exists and return [Role, ConstructionRole].
     *
     * @return array{0: Role, 1: ConstructionRole}
     */
    private function ensureSeniorSurveyRoleForCompany(SuperAdmin $actor): array
    {
        $companyId = (int) $actor->company_id;
        app(CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned($companyId);

        $legacyRole = Role::where('slug', 'senior_survey_men')->firstOrFail();
        $companyRole = ConstructionRole::where('company_id', $companyId)
            ->where('slug', 'senior_survey_men')
            ->first()
            ?? ConstructionRole::whereNull('company_id')
                ->where('slug', 'senior_survey_men')
                ->firstOrFail();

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

        ReferenceCatalogCache::forgetSystemRoles();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
    }

    private function isSeniorSurveyorMember(SuperAdmin $actor, Member $member, Role $legacyRole, ConstructionRole $companyRole): bool
    {
        $roles = is_array($member->roles) ? $member->roles : [];
        if (
            in_array($legacyRole->id, array_map('intval', array_filter($roles, 'is_numeric')), true)
            || in_array('senior_survey_men', $roles, true)
            || in_array('senior_surveyor', $roles, true)
            || str_starts_with((string) $member->slug, 'senior-survey')
        ) {
            return true;
        }

        $hasAssignment = DB::table('construction_member_role_assignments')
            ->where('member_id', $member->id)
            ->where('role_id', $companyRole->id)
            ->where('status', 1)
            ->exists();
        if ($hasAssignment) {
            return true;
        }

        return DB::table('hod_senior_surveyors')
            ->where('hod_member_id', $actor->id)
            ->where('senior_surveyor_member_id', $member->id)
            ->exists();
    }

    private function syncSeniorSurveyorTeamRow(SuperAdmin $actor, Member $member): void
    {
        DB::table('hod_senior_surveyors')->updateOrInsert(
            [
                'hod_member_id' => $actor->id,
                'senior_surveyor_member_id' => $member->id,
            ],
            [
                'company_id' => $actor->company_id,
                'company_name' => $actor->company?->name,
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

    public function index(Request $request)
    {
        $actor = $this->companySuperAdmin();
        [$legacyRole, $companyRole] = $this->ensureSeniorSurveyRoleForCompany($actor);
        $search = trim((string) $request->input('search', ''));

        $seniorRoleIds = ConstructionRole::where('slug', 'senior_survey_men')
            ->where(function ($q) use ($actor) {
                $q->where('company_id', $actor->company_id)->orWhereNull('company_id');
            })
            ->pluck('id')
            ->all();
        $assignedSeniorMemberIds = $seniorRoleIds !== []
            ? DB::table('construction_member_role_assignments')
                ->whereIn('role_id', $seniorRoleIds)
                ->where('status', 1)
                ->pluck('member_id')
                ->all()
            : [];
        $hodListedMemberIds = DB::table('hod_senior_surveyors')
            ->where('hod_member_id', $actor->id)
            ->pluck('senior_surveyor_member_id')
            ->all();

        $seniorSurveyors = Member::query()
            ->where('created_by', $actor->id)
            ->where(function ($query) use ($legacyRole, $assignedSeniorMemberIds, $hodListedMemberIds) {
                $query->whereJsonContains('roles', $legacyRole->id)
                    ->orWhereJsonContains('roles', (string) $legacyRole->id)
                    ->orWhereJsonContains('roles', 'senior_survey_men')
                    ->orWhereJsonContains('roles', 'senior_surveyor')
                    ->orWhere('slug', 'like', 'senior-survey%');

                if ($assignedSeniorMemberIds !== []) {
                    $query->orWhereIn('id', $assignedSeniorMemberIds);
                }
                if ($hodListedMemberIds !== []) {
                    $query->orWhereIn('id', $hodListedMemberIds);
                }
            })
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%");
            }))
            ->latest()
            ->get();

        foreach ($seniorSurveyors as $seniorSurveyor) {
            $this->syncSeniorSurveyorTeamRow($actor, $seniorSurveyor);
        }

        return Inertia::render('SuperAdmin/HodDepartment/Index', [
            'seniorSurveyors' => $seniorSurveyors,
            'company' => $actor->company,
            'filters' => ['search' => $request->input('search', '')],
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

        $hod = HodDepartment::create([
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
        $actor = $this->companySuperAdmin();
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('members', 'email')],
            'phone' => ['nullable', 'string', 'digits:10', Rule::unique('members', 'phone')],
            'role' => 'required|string|in:Senior Surveyor / Survey Man',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $baseUsername = preg_replace('/[^a-z0-9._-]+/i', '-', strtolower((string) strstr($data['email'], '@', true)));
        $username = trim($baseUsername ?: 'senior-surveyor', '-');
        $counter = 1;
        while (Member::where('username', $username)->exists()) {
            $username = trim($baseUsername ?: 'senior-surveyor', '-') . '-' . $counter++;
        }

        [$legacyRole, $companyRole] = $this->ensureSeniorSurveyRoleForCompany($actor);

        $member = Member::create([
            'created_by' => $actor->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'username' => $username,
            'password' => $data['password'],
            'status' => 1,
            'roles' => [$legacyRole->id],
            'slug' => 'senior-survey-men-' . uniqid(),
            'company_name' => $actor->company?->name,
            'registration_source' => 'admin_created',
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);
        $this->assignSeniorSurveyMenRole($member, $legacyRole, $companyRole);
        $this->syncSeniorSurveyorTeamRow($actor, $member);
        app(\App\Services\Construction\ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects((int) $actor->company_id, $actor);
        $this->log($actor, 'senior_surveyor.created', "Created Senior Surveyor / Survey Man {$member->name}");

        return back()->with('success', 'Senior Surveyor created and assigned.');
    }

    public function toggleSeniorStatus(Member $member)
    {
        $actor = $this->companySuperAdmin();
        abort_unless((int) $member->created_by === (int) $actor->id, 404);
        [$legacyRole, $companyRole] = $this->ensureSeniorSurveyRoleForCompany($actor);
        abort_unless($this->isSeniorSurveyorMember($actor, $member, $legacyRole, $companyRole), 404);
        $member->status = (int) $member->status === 1 ? 0 : 1;
        $member->save();
        $this->syncSeniorSurveyorTeamRow($actor, $member);
        app(\App\Services\Construction\ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects((int) $actor->company_id, $actor);
        $this->log($actor, 'senior_surveyor.status_changed', "Changed Senior Surveyor {$member->name} status");

        return back()->with('success', 'Senior Surveyor status updated.');
    }

    public function updateSenior(Request $request, Member $member)
    {
        $actor = $this->companySuperAdmin();
        abort_unless((int) $member->created_by === (int) $actor->id, 404);
        [$legacyRole, $companyRole] = $this->ensureSeniorSurveyRoleForCompany($actor);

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
        $this->syncSeniorSurveyorTeamRow($actor, $member);
        app(\App\Services\Construction\ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects((int) $actor->company_id, $actor);
        $this->log($actor, 'senior_surveyor.updated', "Updated Senior Surveyor {$member->name}");

        return back()->with('success', 'Senior Surveyor updated.');
    }

    public function removeSenior(Member $member)
    {
        $actor = $this->companySuperAdmin();
        abort_unless((int) $member->created_by === (int) $actor->id, 404);
        DB::table('hod_senior_surveyors')
            ->where('hod_member_id', $actor->id)
            ->where('senior_surveyor_member_id', $member->id)
            ->delete();
        $member->delete();
        app(\App\Services\Construction\ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects((int) $actor->company_id, $actor);
        $this->log($actor, 'senior_surveyor.removed', "Removed Senior Surveyor {$member->name}");

        return back()->with('success', 'Senior Surveyor removed.');
    }
}
