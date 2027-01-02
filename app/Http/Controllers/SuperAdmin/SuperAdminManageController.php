<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\Role;
use App\Models\SuperAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SuperAdminManageController extends Controller
{
    public function index(Request $request)
    {
        $currentUser = Auth::guard('superadmin')->user()
            ?? Auth::guard('admin')->user()
            ?? Auth::guard('member')->user()
            ?? Auth::guard('callingteam')->user()
            ?? Auth::user();

        $isProjectOwner = false;
        if (Auth::guard('superadmin')->check() && $currentUser instanceof SuperAdmin) {
            $isProjectOwner = ((int) $currentUser->id === 1 || (string) $currentUser->id === '1' || (isset($currentUser->is_project_owner) && (int) $currentUser->is_project_owner === 1));
        }

        $authSvc = app(\App\Services\Construction\ConstructionAuthorizationService::class);
        if (!$isProjectOwner && !$authSvc->hasAnyPermission($currentUser, ['super_admin.view', 'super_admin.manage', 'super_admin.create', 'super_admin.edit'])) {
            abort(403, 'You do not have permission to view Admin Account Management.');
        }

        $rawSearch = trim((string) $request->input('search', ''));
        $isSearchActive = (mb_strlen($rawSearch) >= 3);

        $superAdmins = SuperAdmin::query()
            ->with('company')
            ->when(!$isProjectOwner && $currentUser, function ($q) use ($currentUser) {
                if ($currentUser instanceof SuperAdmin) {
                    if ($currentUser->company_id) {
                        $q->where('company_id', $currentUser->company_id);
                    } else {
                        $q->where('id', $currentUser->id);
                    }
                } elseif ($currentUser instanceof Member) {
                    if ($currentUser->created_by) {
                        $creator = SuperAdmin::find($currentUser->created_by);
                        if ($creator && $creator->company_id) {
                            $q->where('company_id', $creator->company_id);
                        } else {
                            $q->where('id', $currentUser->created_by);
                        }
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                }
            })
            ->when($isSearchActive, function ($q) use ($rawSearch) {
                $q->where(function ($sq) use ($rawSearch) {
                    $sq->where('name', 'like', "%{$rawSearch}%")
                      ->orWhere('email', 'like', "%{$rawSearch}%")
                      ->orWhere('username', 'like', "%{$rawSearch}%")
                      ->orWhere('phone', 'like', "%{$rawSearch}%")
                      ->orWhereHas('company', function ($cq) use ($rawSearch) {
                          $cq->where('name', 'like', "%{$rawSearch}%");
                      });
                });
            })
            ->latest()
            ->get();

        $actorCompanyId = null;
        if ($currentUser instanceof SuperAdmin && $currentUser->company_id) {
            $actorCompanyId = (int) $currentUser->company_id;
        } elseif ($currentUser instanceof Member && $currentUser->created_by) {
            $creator = SuperAdmin::find($currentUser->created_by);
            $actorCompanyId = $creator?->company_id ? (int) $creator->company_id : null;
        }
        app(\App\Services\Construction\CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned($actorCompanyId);

        // Admins are Members with role project_admin (id: 3), admin (id: 9), or senior_survey_men, or active admin role assignments
        $adminConstructionRoleIds = \App\Models\ConstructionRole::whereIn('slug', ['admin', 'project_admin', 'senior_survey_men'])->pluck('id')->toArray();
        $adminAssignedMemberIds = !empty($adminConstructionRoleIds)
            ? \App\Models\MemberRoleAssignment::whereIn('role_id', $adminConstructionRoleIds)->where('status', 1)->pluck('member_id')->toArray()
            : [];

        $adminLegacyRoleIds = Role::whereIn('slug', ['admin', 'project_admin', 'senior_survey_men'])->pluck('id')->toArray();
        if (empty($adminLegacyRoleIds)) {
            $adminLegacyRoleIds = [3, 9];
        }

        $superAdminRoleIds = Role::whereIn('slug', ['super_admin', 'superadmin', 'super-admin'])->pluck('id')->toArray();
        if (!in_array(2, $superAdminRoleIds)) {
            $superAdminRoleIds[] = 2;
        }

        $admins = Member::query()
            ->where(function ($q) use ($adminAssignedMemberIds, $adminLegacyRoleIds) {
                foreach ($adminLegacyRoleIds as $rId) {
                    $q->orWhereJsonContains('roles', $rId)
                      ->orWhereJsonContains('roles', (string)$rId);
                }
                $q->orWhereJsonContains('roles', 'admin')
                  ->orWhereJsonContains('roles', 'project_admin')
                  ->orWhereJsonContains('roles', 'senior_survey_men')
                  ->orWhere('slug', 'admin')
                  ->orWhere('slug', 'project-admin');

                if (!empty($adminAssignedMemberIds)) {
                    $q->orWhereIn('id', $adminAssignedMemberIds);
                }
            })
            // Exclude super admins
            ->where(function ($q) use ($superAdminRoleIds) {
                foreach ($superAdminRoleIds as $saId) {
                    $q->whereJsonDoesntContain('roles', $saId)
                      ->whereJsonDoesntContain('roles', (string)$saId);
                }
                $q->whereJsonDoesntContain('roles', 'super_admin')
                  ->whereJsonDoesntContain('roles', 'superadmin')
                  ->where('slug', 'not like', 'super-admin%');
            })
            // Exclude current superadmin's email so they never show in the Admins list
            ->when($currentUser, function ($q) use ($currentUser) {
                if (!empty($currentUser->email)) {
                    $q->where('email', '!=', $currentUser->email);
                }
            })
            ->when(!$isProjectOwner && $currentUser, function ($q) use ($currentUser) {
                if ($currentUser instanceof SuperAdmin) {
                    $q->where('created_by', $currentUser->id);
                } elseif ($currentUser instanceof Member) {
                    $creatorId = $currentUser->created_by ?: $currentUser->id;
                    $q->where(function ($sq) use ($currentUser, $creatorId) {
                        $sq->where('created_by', $creatorId)
                          ->orWhere('created_by', $currentUser->id)
                          ->orWhere('assigned_admin_id', $currentUser->id)
                          ->orWhere('id', $currentUser->id);
                    });
                }
            })
            ->when($isSearchActive, function ($q) use ($rawSearch) {
                $matchingSuperAdminIds = SuperAdmin::whereHas('company', function ($cq) use ($rawSearch) {
                    $cq->where('name', 'like', "%{$rawSearch}%");
                })->pluck('id')->toArray();

                $q->where(function ($sq) use ($rawSearch, $matchingSuperAdminIds) {
                    $sq->where('name', 'like', "%{$rawSearch}%")
                      ->orWhere('email', 'like', "%{$rawSearch}%")
                      ->orWhere('username', 'like', "%{$rawSearch}%")
                      ->orWhere('phone', 'like', "%{$rawSearch}%")
                      ->orWhere('company_name', 'like', "%{$rawSearch}%");

                    if (!empty($matchingSuperAdminIds)) {
                        $sq->orWhereIn('created_by', $matchingSuperAdminIds);
                    }
                });
            })
            ->latest()
            ->get();

        $superAdminsMap = SuperAdmin::with('company')->get()->keyBy('id');
        $allMembersMap = Member::get(['id', 'created_by', 'company_name'])->keyBy('id');

        $admins->transform(function ($admin) use ($superAdminsMap, $allMembersMap) {
            $creatorCompany = null;
            $fallbackCompanyName = $admin->company_name;
            $current = $admin;
            $visited = [];

            while ($current && $current->created_by && !in_array($current->created_by, $visited)) {
                $visited[] = $current->created_by;

                $superAdmin = $superAdminsMap->get($current->created_by);
                if ($superAdmin && $superAdmin->company) {
                    $creatorCompany = $superAdmin->company;
                    break;
                }

                $current = $allMembersMap->get($current->created_by);
                if ($current && empty($fallbackCompanyName) && !empty($current->company_name)) {
                    $fallbackCompanyName = $current->company_name;
                }
            }

            if ($creatorCompany) {
                $admin->setRelation('company', $creatorCompany);
            } elseif (!empty($fallbackCompanyName)) {
                $comp = new \App\Models\Company();
                $comp->name = $fallbackCompanyName;
                $admin->setRelation('company', $comp);
            }

            return $admin;
        });

        $superAdmins->transform(function ($sa) {
            $firstRole = is_array($sa->roles) ? ($sa->roles[0] ?? null) : $sa->roles;
            if ($firstRole) {
                $cRole = \App\Models\ConstructionRole::where('slug', $firstRole)->first();
                $sa->role_name = $cRole?->name ?? ucwords(str_replace(['_', '-'], ' ', $firstRole));
            } else {
                $sa->role_name = 'Super Admin';
            }
            return $sa;
        });

        $constructionRoles = \App\Models\ConstructionRole::whereNull('company_id')->where('status', 'active')->get();
        if ($constructionRoles->isEmpty()) {
            $constructionRoles = \App\Models\ConstructionRole::where('status', 'active')->get()->unique('slug')->values();
        }
        $legacyRoles = \App\Models\Role::where('status', 1)->get();
        $companies = \App\Models\Company::where('status', 'active')->get();

        return Inertia::render('SuperAdmin/SuperAdmins/Index', [
            'superAdmins' => $superAdmins,
            'admins' => $admins,
            'companies' => $companies,
            'constructionRoles' => $constructionRoles,
            'legacyRoles' => $legacyRoles,
            'filters' => [
                'search' => $request->input('search', ''),
                'tab' => $request->input('tab', null),
            ],
        ]);
    }

    public function storeSuperAdmin(Request $request)
    {
        $currentUser = Auth::guard('superadmin')->user() ?? Auth::user();
        $isProjectOwner = $currentUser ? ((int) $currentUser->id === 1 || (string) $currentUser->id === '1' || (isset($currentUser->is_project_owner) && $currentUser->is_project_owner == 1)) : false;

        if (!$isProjectOwner) {
            return back()->with('error', 'Only the Project Owner can create new Super Admin accounts.');
        }

        if ($request->filled('phone')) {
            $request->merge(['phone' => preg_replace('/\D/', '', (string) $request->phone) ?: null]);
        }
        if ($request->filled('company_phone')) {
            $request->merge(['company_phone' => preg_replace('/\D/', '', (string) $request->company_phone) ?: null]);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:super_admins,email|unique:members,email',
            'username' => 'nullable|string|max:255|unique:super_admins,username|unique:members,username',
            'phone' => ['nullable', 'string', 'digits:10', 'unique:super_admins,phone', 'unique:members,phone'],
            'password' => 'required|string|min:6|confirmed',
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',

            // Merged company creation details
            'company_name' => 'required|string|max:255',
            'company_legal_name' => 'nullable|string|max:255',
            'company_email' => 'nullable|email|max:255',
            'company_phone' => ['nullable', 'string', 'digits:10'],
            'company_gst_number' => 'nullable|string|max:50',
            'company_address' => 'nullable|string',
        ], [
            'phone.digits' => 'The phone number must be exactly 10 digits (min and max 10 digits).',
            'company_phone.digits' => 'The company phone number must be exactly 10 digits (min and max 10 digits).',
        ]);

        $imagePath = null;
        if ($request->hasFile('profile_image')) {
            $imagePath = $request->file('profile_image')->store('superadmins_photos', 'public');
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($request, $imagePath) {
                $superAdmin = SuperAdmin::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'username' => $request->username ?: explode('@', $request->email)[0],
                    'phone' => $request->phone ?: null,
                    'password' => Hash::make($request->password),
                    'status' => 1,
                    'profile_image' => $imagePath,
                    'roles' => ['super_admin'],
                ]);

                $company = \App\Models\Company::create([
                    'name' => $request->company_name,
                    'legal_name' => $request->company_legal_name ?: $request->company_name,
                    'email' => $request->company_email ?: $request->email,
                    'phone' => $request->company_phone ?: $request->phone,
                    'gst_number' => $request->company_gst_number,
                    'address' => $request->company_address,
                    'status' => 'active',
                    'created_by_type' => SuperAdmin::class,
                    'created_by_id' => $superAdmin->id,
                ]);

                $superAdmin->update(['company_id' => $company->id]);

                // Automatically provision company-scoped construction roles from the canonical default permission matrix
                $provisioningService = app(\App\Services\Construction\CompanyRoleProvisioningService::class);
                $provisioningService->provisionCompanyRoles($company->id);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() == 23000 || str_contains($e->getMessage(), '1062')) {
                return back()->withErrors([
                    'phone' => 'This phone number or email is already registered in the system.',
                ])->withInput();
            }
            return back()->withErrors([
                'email' => 'Failed to create Super Admin account due to database error: ' . $e->getMessage(),
            ])->withInput();
        }

        return back()->with('success', 'Super Admin account and company created successfully.');
    }

    public function storeAdmin(Request $request)
    {
        if ($request->filled('phone')) {
            $request->merge(['phone' => preg_replace('/\D/', '', (string) $request->phone) ?: null]);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:members,email|unique:super_admins,email',
            'phone' => ['nullable', 'string', 'digits:10', 'unique:members,phone', 'unique:super_admins,phone'],
            'password' => 'required|string|min:6|confirmed',
            'role_slug' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ], [
            'phone.digits' => 'The phone number must be exactly 10 digits (min and max 10 digits).',
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('members_photos', 'public');
        }

        $superAdminId = Auth::guard('superadmin')->id() ?? 1;
        $superAdmin = SuperAdmin::with('company')->find($superAdminId);
        $companyName = $superAdmin?->company?->name;
        $companyId = $superAdmin?->company_id;

        $roleSlug = strtolower(trim($request->role_slug ?: 'project_admin'));
        if ($roleSlug === 'senior_survey_men') {
            app(\App\Services\Construction\CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned($companyId ? (int) $companyId : null);
        }
        $constructionRole = null;
        if ($companyId) {
            $constructionRole = \App\Models\ConstructionRole::where('company_id', $companyId)->where('slug', $roleSlug)->first();
        }
        if (!$constructionRole) {
            $constructionRole = \App\Models\ConstructionRole::whereNull('company_id')->where('slug', $roleSlug)->first();
        }
        if (!$constructionRole) {
            $constructionRole = \App\Models\ConstructionRole::where('slug', $roleSlug)->first()
                ?: \App\Models\ConstructionRole::whereIn('slug', ['project_admin', 'admin'])->first();
        }

        $adminRole = Role::where('slug', $roleSlug)->first()
            ?: ($roleSlug === 'senior_survey_men'
                ? Role::firstOrCreate(
                    ['slug' => 'senior_survey_men'],
                    [
                        'name' => 'Senior Survey Men',
                        'status' => 1,
                        'is_default' => 1,
                        'super_admin_id' => null,
                        'created_by' => $superAdminId,
                    ]
                )
                : (Role::where('slug', 'project_admin')->first() ?: Role::where('slug', 'admin')->first()));
        $adminRoleId = $adminRole ? $adminRole->id : 3;

        $baseUsername = \Illuminate\Support\Str::slug(explode('@', $request->email)[0], '_') ?: 'admin';
        $username = $baseUsername;
        $counter = 1;
        while (Member::where('username', $username)->exists() || SuperAdmin::where('username', $username)->exists()) {
            $username = $baseUsername . '_' . $counter;
            $counter++;
        }

        try {
            $member = Member::create([
                'name' => $request->name,
                'email' => $request->email,
                'username' => $username,
                'phone' => $request->phone ?: null,
                'password' => Hash::make($request->password),
                'status' => 1, // Active
                'roles' => [$adminRoleId],
                'image' => $imagePath,
                'slug' => \Illuminate\Support\Str::slug($request->name . '-' . \Illuminate\Support\Str::random(6)),
                'registration_source' => 'admin_created',
                'created_by' => $superAdminId,
                'company_name' => $companyName,
                'approved_by' => $superAdminId,
                'approved_at' => now(),
            ]);

            if ($constructionRole) {
                \Illuminate\Support\Facades\DB::table('construction_member_role_assignments')->updateOrInsert(
                    [
                        'member_id' => $member->id,
                        'role_id' => $constructionRole->id,
                    ],
                    [
                        'status' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() == 23000 || str_contains($e->getMessage(), '1062')) {
                return back()->withErrors([
                    'phone' => 'This phone number or email is already registered in the system.',
                ])->withInput();
            }
            return back()->withErrors([
                'email' => 'Failed to create Admin account due to database error: ' . $e->getMessage(),
            ])->withInput();
        }

        $actor = Auth::guard('superadmin')->user() ?? Auth::user();
        if ($superAdmin?->company_id) {
            app(\App\Services\Construction\ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects((int) $superAdmin->company_id);
        }

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'admin_management',
            action: 'admin_created',
            actor: $actor,
            reference: $member,
            companyId: $superAdmin?->company_id,
            description: "Created admin account for {$member->name} ({$member->email})",
            meta: [
                'member_id' => $member->id,
                'email' => $member->email,
                'role' => $roleSlug,
            ],
            request: $request
        );

        return back()->with('success', 'Admin account created successfully.');
    }

    public function toggleStatusSuperAdmin(SuperAdmin $superAdmin)
    {
        $superAdmin->update([
            'status' => (int)$superAdmin->status === 1 ? 0 : 1,
        ]);

        $actor = Auth::guard('superadmin')->user() ?? Auth::user();
        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'admin_management',
            action: 'status_toggled',
            actor: $actor,
            reference: $superAdmin,
            companyId: $superAdmin->company_id,
            description: "Toggled Super Admin {$superAdmin->name} status to " . ($superAdmin->status ? 'active' : 'inactive'),
            meta: [
                'super_admin_id' => $superAdmin->id,
                'status' => $superAdmin->status,
            ]
        );

        return back()->with('success', 'Super Admin account status updated.');
    }

    public function toggleStatusAdmin(Member $member)
    {
        $member->update([
            'status' => (int)$member->status === 1 ? 0 : 1,
        ]);

        if ((int) $member->status !== Member::STATUS_ACTIVE) {
            app(\App\Services\Auth\AccountActiveStatusService::class)->revokeMemberApiTokens($member);
        }

        $actor = Auth::guard('superadmin')->user() ?? Auth::user();
        $memberCompanyId = $member->created_by ? SuperAdmin::where('id', $member->created_by)->value('company_id') : null;
        if (!$memberCompanyId && !empty($member->company_name)) {
            $memberCompanyId = \App\Models\Company::where('name', $member->company_name)->value('id');
        }
        if ($memberCompanyId) {
            app(\App\Services\Construction\ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects((int) $memberCompanyId);
        }

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'admin_management',
            action: 'status_toggled',
            actor: $actor,
            reference: $member,
            description: "Toggled Admin {$member->name} status to " . ($member->status ? 'active' : 'inactive'),
            meta: [
                'member_id' => $member->id,
                'status' => $member->status,
            ]
        );

        return back()->with('success', 'Admin account status updated.');
    }

    public function updatePasswordSuperAdmin(Request $request, SuperAdmin $superAdmin)
    {
        $request->validate([
            'password' => 'required|string|min:6|confirmed',
        ]);

        $superAdmin->update([
            'password' => Hash::make($request->password),
        ]);

        return back()->with('success', 'Super Admin password updated successfully.');
    }

    public function updatePasswordAdmin(Request $request, Member $member)
    {
        $request->validate([
            'password' => 'required|string|min:6|confirmed',
        ]);

        $member->update([
            'password' => Hash::make($request->password),
        ]);

        return back()->with('success', 'Admin password updated successfully.');
    }

    public function updateRoleSuperAdmin(Request $request, SuperAdmin $superAdmin)
    {
        $request->validate([
            'role_slug' => 'required|string',
        ]);

        $superAdmin->update([
            'roles' => [$request->role_slug],
        ]);

        return back()->with('success', 'Super Admin role updated successfully.');
    }

    public function updateRoleAdmin(Request $request, Member $member)
    {
        $request->validate([
            'role_slug' => 'required|string',
        ]);

        $roleSlug = strtolower(trim($request->role_slug));
        
        $companyId = null;
        if ($member->created_by) {
            $creator = SuperAdmin::find($member->created_by);
            $companyId = $creator?->company_id;
        }
        if (!$companyId && !empty($member->company_name)) {
            $companyId = \App\Models\Company::where('name', $member->company_name)->value('id');
        }

        if ($roleSlug === 'senior_survey_men') {
            app(\App\Services\Construction\CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned($companyId ? (int) $companyId : null);
        }

        $roleObj = null;
        if ($companyId) {
            $roleObj = \App\Models\ConstructionRole::where('company_id', $companyId)->where('slug', $roleSlug)->first();
        }
        if (!$roleObj) {
            $roleObj = \App\Models\ConstructionRole::whereNull('company_id')->where('slug', $roleSlug)->first();
        }
        if (!$roleObj) {
            $roleObj = \App\Models\ConstructionRole::where('slug', $roleSlug)->first();
        }

        if ($roleObj) {
            \Illuminate\Support\Facades\DB::table('construction_member_role_assignments')
                ->where('member_id', $member->id)
                ->delete();

            \Illuminate\Support\Facades\DB::table('construction_member_role_assignments')->insert([
                'member_id' => $member->id,
                'role_id' => $roleObj->id,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sysRole = Role::where('slug', $roleSlug)->first()
                ?: ($roleSlug === 'senior_survey_men'
                    ? Role::firstOrCreate(
                        ['slug' => 'senior_survey_men'],
                        [
                            'name' => 'Senior Survey Men',
                            'status' => 1,
                            'is_default' => 1,
                            'super_admin_id' => null,
                            'created_by' => Auth::guard('superadmin')->id() ?? 1,
                        ]
                    )
                    : (Role::where('slug', 'admin')->first() ?: Role::where('slug', 'project_admin')->first()));
            if ($sysRole) {
                $member->update([
                    'roles' => [$sysRole->id],
                ]);
            }

            \App\Services\Performance\ReferenceCatalogCache::forgetSystemRoles();
            \App\Services\Performance\ReferenceCatalogCache::forgetConstructionRoles();
            \App\Services\Construction\ConstructionAuthorizationService::clearInMemoryCaches();

            if ($companyId) {
                app(\App\Services\Construction\ProjectSeniorSurveyAssignmentService::class)->reconcileCompanyProjects((int) $companyId);
            }
        }

        return back()->with('success', 'Admin account role updated successfully.');
    }
}
