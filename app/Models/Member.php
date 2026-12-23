<?php

namespace App\Models;

use App\Services\Performance\ReferenceCatalogCache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class Member extends Authenticatable
{
    use HasApiTokens, HasFactory, SoftDeletes, HasUuids, Notifiable;

    protected $fillable = [
        'uuid',
        'created_by',
        'assigned_admin_id',
        'is_calling_team',
        'name',
        'username',
        'email',
        'phone',
        'password',
        'must_change_password',
        'status',
        'roles',
        'departments',
        'designation',
        'slug',
        'otp',
        'otp_expire',
        'dob',
        'gender',
        'phone_verify_at',
        'fcm_token',
        'image',
        'candidate_profile',
        'resume_path',
        'resume_original_name',
        'resume_mime',
        'resume_size',
        'resume_uploaded_at',
        'latitude',
        'longitude',
        'current_address',
        'remember_token',
        'reset_password_token',
        'reset_password_token_expires_at',
        'reset_otp',
        'reset_otp_expires_at',
        'reset_otp_verified_at',
        'company_name',
        'state',
        'city',
        'registration_source',
        'approved_by',
        'approved_at',
        'approval_remark',
        'rejected_at',
    ];

    protected $casts = [
        'roles' => 'array',
        'departments' => 'array',
        'designation' => 'array',
        'otp_expire' => 'datetime',
        'dob' => 'date',
        'phone_verify_at' => 'datetime',
        'reset_password_token_expires_at' => 'datetime',
        'reset_otp_expires_at' => 'datetime',
        'reset_otp_verified_at' => 'datetime',
        'password' => 'hashed',
        'candidate_profile' => 'array',
        'resume_uploaded_at' => 'datetime',
        'resume_size' => 'integer',
        'latitude' => 'float',
        'longitude' => 'float',
        'is_calling_team' => 'boolean',
        'must_change_password' => 'boolean',
        'status' => 'integer',
        'latitude' => 'float',
        'longitude' => 'float',
        'location_captured_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    protected static int $globalRoleStateEpoch = 0;

    /**
     * Per-member epoch counters bumped immediately by observers when assignments change.
     *
     * @var array<int, int>
     */
    protected static array $memberRoleStateEpoch = [];

    protected int $resolvedRoleStateEpoch = -1;
    protected ?bool $memoHasRoleAssignmentHistory = null;
    protected ?array $memoRoles = null;
    protected ?array $memoAssignedRoleDetails = null;
    protected ?bool $memoIsDriver = null;
    protected ?bool $memoIsAdmin = null;
    protected ?bool $memoIsSuperAdmin = null;
    protected ?array $memoAssignedRoles = null;
    protected ?array $memoAssignedRoleNames = null;
    protected ?array $memoRoleBadges = null;
    protected ?string $memoEmployeeCode = null;

    /**
     * Invalidate cached role computation state on loaded Member instances immediately after role mutations.
     */
    public static function clearInstanceCacheForMember(?int $memberId = null): void
    {
        if ($memberId === null) {
            static::$globalRoleStateEpoch++;
            return;
        }

        static::$memberRoleStateEpoch[$memberId] = (static::$memberRoleStateEpoch[$memberId] ?? 0) + 1;
    }

    public function flushRoleMemoization(bool $unsetLoadedRelations = false): void
    {
        $this->memoHasRoleAssignmentHistory = null;
        $this->memoRoles = null;
        $this->memoAssignedRoleDetails = null;
        $this->memoIsDriver = null;
        $this->memoIsAdmin = null;
        $this->memoIsSuperAdmin = null;
        $this->memoAssignedRoles = null;
        $this->memoAssignedRoleNames = null;
        $this->memoRoleBadges = null;
        $this->memoEmployeeCode = null;
        $this->resolvedRoleStateEpoch = static::$globalRoleStateEpoch + (static::$memberRoleStateEpoch[(int) ($this->id ?? 0)] ?? 0);

        if ($unsetLoadedRelations) {
            $this->unsetRelation('roleAssignments');
            $this->unsetRelation('activeRoleAssignments');
        }
    }

    protected function syncRoleMemoEpoch(): void
    {
        $currentEpoch = static::$globalRoleStateEpoch + (static::$memberRoleStateEpoch[(int) ($this->id ?? 0)] ?? 0);
        if ($this->resolvedRoleStateEpoch !== $currentEpoch) {
            $shouldUnsetRelations = $this->resolvedRoleStateEpoch !== -1;
            $this->flushRoleMemoization($shouldUnsetRelations);
            $this->resolvedRoleStateEpoch = $currentEpoch;
        }
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(MemberRoleAssignment::class, 'member_id');
    }

    public function activeRoleAssignments(): HasMany
    {
        return $this->hasMany(MemberRoleAssignment::class, 'member_id')->where('status', 1);
    }

    /**
     * Resolve all role assignments using eager-loaded relations when present, firing at most 1 query.
     */
    protected function resolveAllRoleAssignments(): Collection
    {
        $this->syncRoleMemoEpoch();

        if ($this->relationLoaded('roleAssignments')) {
            return $this->getRelation('roleAssignments');
        }

        if (!$this->exists || !$this->id) {
            return collect();
        }

        try {
            $rows = MemberRoleAssignment::where('member_id', $this->id)
                ->get(['id', 'member_id', 'role_id', 'project_id', 'status']);
            $this->setRelation('roleAssignments', $rows);
            return $rows;
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Resolve active (status = 1) role assignments without duplicate SQL queries.
     */
    protected function resolveActiveRoleAssignments(): Collection
    {
        $this->syncRoleMemoEpoch();

        if ($this->relationLoaded('activeRoleAssignments')) {
            return $this->getRelation('activeRoleAssignments');
        }

        return $this->resolveAllRoleAssignments()
            ->filter(fn ($assignment) => (int) ($assignment->status ?? 0) === 1)
            ->values();
    }

    /**
     * Resolve a legacy system `roles.id` for a given slug, preferring cached database records before static fallbacks.
     */
    protected static function resolveSystemRoleIdForSlug(string $slug): ?int
    {
        $normalized = strtolower(trim($slug));
        if ($normalized === '') {
            return null;
        }

        $sysRoles = ReferenceCatalogCache::instance()->systemRoles();
        $idBySlug = $sysRoles['id_by_slug'] ?? [];

        if (isset($idBySlug[$normalized])) {
            return (int) $idBySlug[$normalized];
        }

        $aliasSlugs = match ($normalized) {
            'super_admin', 'superadmin' => ['super_admin', 'superadmin'],
            'project_admin', 'project-admin' => ['project_admin', 'project-admin'],
            'senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man' => ['senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'],
            'driver', 'vehicle_driver', 'vehicle driver' => ['vehicle_driver', 'driver'],
            'draft_person', 'draftsman', 'draft man', 'draft_man' => ['draft_person', 'draftsman', 'draft_man'],
            default => [],
        };
        foreach ($aliasSlugs as $alias) {
            if (isset($idBySlug[$alias])) {
                return (int) $idBySlug[$alias];
            }
        }

        return match ($normalized) {
            'super_admin', 'superadmin' => 2,
            'member' => 1,
            'admin' => 9,
            'project_admin', 'project-admin' => 3,
            'driver', 'vehicle_driver', 'vehicle driver' => 6,
            'surveyor' => 4,
            'draft_person', 'draftsman', 'draft man', 'draft_man' => 5,
            'review_approver' => 7,
            'site_employee' => 8,
            default => null,
        };
    }

    public function setRolesAttribute($value): void
    {
        $raw = is_array($value) ? $value : (is_string($value) ? (json_decode($value, true) ?: [$value]) : []);
        $cleanRoles = collect($raw)->map(function ($r) {
            if (is_numeric($r)) {
                return (int) $r;
            }
            if (is_string($r) && !empty(trim($r))) {
                return self::resolveSystemRoleIdForSlug($r);
            }
            return null;
        })->filter()->unique()->values()->all();

        $this->attributes['roles'] = json_encode($cleanRoles);
        $this->flushRoleMemoization();
    }

    protected function hasRoleAssignmentHistory(): bool
    {
        $this->syncRoleMemoEpoch();
        if ($this->memoHasRoleAssignmentHistory !== null) {
            return $this->memoHasRoleAssignmentHistory;
        }

        if (!$this->exists || !$this->id) {
            return $this->memoHasRoleAssignmentHistory = false;
        }

        if ($this->relationLoaded('roleAssignments')) {
            return $this->memoHasRoleAssignmentHistory = $this->getRelation('roleAssignments')->isNotEmpty();
        }

        if ($this->relationLoaded('activeRoleAssignments') && $this->getRelation('activeRoleAssignments')->isNotEmpty()) {
            return $this->memoHasRoleAssignmentHistory = true;
        }

        return $this->memoHasRoleAssignmentHistory = $this->resolveAllRoleAssignments()->isNotEmpty();
    }

    public function getRolesAttribute($value): array
    {
        $this->syncRoleMemoEpoch();
        if ($this->memoRoles !== null && !$this->isDirty(['roles', 'designation'])) {
            return $this->memoRoles;
        }

        $raw = is_array($value) ? $value : (json_decode($value ?? '', true) ?: []);

        $assignmentRoleIds = [];
        $constructionCatalog = ReferenceCatalogCache::instance()->constructionRoles()['by_id'] ?? [];
        $activeAssignments = $this->resolveActiveRoleAssignments();

        foreach ($activeAssignments as $assignment) {
            $slug = null;
            if (isset($constructionCatalog[(int) $assignment->role_id])) {
                $slug = $constructionCatalog[(int) $assignment->role_id]['slug'] ?? null;
            } elseif ($assignment->relationLoaded('role') && $assignment->role) {
                $slug = $assignment->role->slug ?? null;
            } elseif ($assignment->role) {
                $slug = $assignment->role->slug ?? null;
            }

            if (!empty($slug)) {
                $roleId = self::resolveSystemRoleIdForSlug($slug);
                if ($roleId) {
                    $assignmentRoleIds[] = $roleId;
                }
            }
        }

        // Fallback: Only resolve role from designation for legacy members with no role assignment history
        $hasRoleAssignmentHistory = $this->hasRoleAssignmentHistory();

        if ($hasRoleAssignmentHistory) {
            // Active sub-roles are strictly governed by member_role_assignments; only preserve admin roles from raw JSON.
            $adminRoleSlugs = ['super_admin', 'superadmin', 'admin', 'project_admin', 'project-admin', 'senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'];
            $sysRoles = ReferenceCatalogCache::instance()->systemRoles();
            $allowedAdminRoleIds = !empty($sysRoles['all_admin_ids']) ? $sysRoles['all_admin_ids'] : [2, 3, 9];

            $raw = array_values(array_filter($raw, function ($entry) use ($allowedAdminRoleIds, $adminRoleSlugs) {
                if (is_numeric($entry)) {
                    return in_array((int) $entry, $allowedAdminRoleIds, true);
                }

                return is_string($entry) && in_array(strtolower(trim($entry)), $adminRoleSlugs, true);
            }));
        }

        if (empty($assignmentRoleIds) && !$hasRoleAssignmentHistory && !empty($this->designation)) {
            $desigs = is_array($this->designation) ? $this->designation : [$this->designation];
            foreach ($desigs as $d) {
                if (is_string($d) && str_contains(strtolower($d), 'driver')) {
                    $assignmentRoleIds[] = 6;
                } elseif (is_string($d) && str_contains(strtolower($d), 'surveyor')) {
                    $assignmentRoleIds[] = 4;
                } elseif (is_string($d) && (str_contains(strtolower($d), 'draft') || str_contains(strtolower($d), 'cad'))) {
                    $assignmentRoleIds[] = 5;
                }
            }
        }

        $allRoleIds = array_values(array_unique(array_filter(array_merge($assignmentRoleIds, $raw))));

        // If specific roles exist (like 6 for Driver), prefer them over generic fallback 1 (member)
        if (count($allRoleIds) > 1 && in_array(1, $allRoleIds, true)) {
            $specificRoles = array_values(array_diff($allRoleIds, [1]));
            $result = !empty($specificRoles) ? $specificRoles : $allRoleIds;
        } else {
            $result = !empty($allRoleIds) ? $allRoleIds : [1];
        }

        return $this->memoRoles = $result;
    }

    public function getIsDriverAttribute(): int
    {
        return $this->isDriver() ? 1 : 0;
    }

    public function isDriver(): bool
    {
        $this->syncRoleMemoEpoch();
        if ($this->memoIsDriver !== null && !$this->isDirty(['roles', 'designation'])) {
            return $this->memoIsDriver;
        }

        $constructionRoles = ReferenceCatalogCache::instance()->constructionRoles();
        $driverRoleIds = $constructionRoles['driver_ids'] ?? [];

        if (!empty($driverRoleIds) && $this->exists && $this->id) {
            $activeAssignments = $this->resolveActiveRoleAssignments();
            if ($activeAssignments->contains(fn ($a) => in_array((int) $a->role_id, $driverRoleIds, true))) {
                return $this->memoIsDriver = true;
            }
        }

        $sysRolesById = ReferenceCatalogCache::instance()->systemRoles()['by_id'] ?? [];
        if (!empty($this->roles)) {
            $rolesArr = is_array($this->roles) ? $this->roles : [$this->roles];
            foreach ($rolesArr as $r) {
                if (is_string($r) && in_array(strtolower(trim($r)), ['vehicle_driver', 'driver', 'vehicle driver'], true)) {
                    return $this->memoIsDriver = true;
                }
                if (is_numeric($r)) {
                    $rName = $sysRolesById[(int) $r]['name'] ?? null;
                    if ($rName && str_contains(strtolower($rName), 'driver')) {
                        return $this->memoIsDriver = true;
                    }
                }
            }
        }

        if (!$this->hasRoleAssignmentHistory() && !empty($this->designation)) {
            $designationsById = ReferenceCatalogCache::instance()->designationsById();
            if (is_array($this->designation)) {
                foreach ($this->designation as $d) {
                    if (is_string($d) && str_contains(strtolower($d), 'driver')) {
                        return $this->memoIsDriver = true;
                    }
                    if (is_numeric($d)) {
                        $desigName = $designationsById[(int) $d] ?? null;
                        if ($desigName && str_contains(strtolower($desigName), 'driver')) {
                            return $this->memoIsDriver = true;
                        }
                    }
                }
            } elseif (is_string($this->designation) && str_contains(strtolower($this->designation), 'driver')) {
                return $this->memoIsDriver = true;
            }
        }

        return $this->memoIsDriver = false;
    }

    public const STATUS_PENDING = 0;
    public const STATUS_ACTIVE = 1;
    public const STATUS_REJECTED = 2;

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeRejected($query)
    {
        return $query->where('status', self::STATUS_REJECTED);
    }

    public function scopeSelfRegistered($query)
    {
        return $query->whereIn('registration_source', ['web', 'mobile_api']);
    }

    public function isPending(): bool
    {
        return (int) $this->status === self::STATUS_PENDING;
    }

    public function isActive(): bool
    {
        return (int) $this->status === self::STATUS_ACTIVE;
    }

    public function isRejected(): bool
    {
        return (int) $this->status === self::STATUS_REJECTED;
    }

    public function approver()
    {
        return $this->belongsTo(SuperAdmin::class, 'approved_by');
    }

    public function uniqueIds()
    {
        return ['uuid'];
    }


    public function creator()
    {
        return $this->belongsTo(Member::class, 'created_by');
    }

    public function assignedAdmin()
    {
        return $this->belongsTo(Member::class, 'assigned_admin_id');
    }

    public function callingTeamAssignments()
    {
        return $this->hasMany(JobApplication::class, 'assigned_calling_team_member_id');
    }


    protected $appends = [
        'profile_photo_url',
        'resume_url',
        'current_age',
        'department_names',
        'designation_names',
        'role_names',
        'employee_code',
        'is_driver',
        'is_admin',
        'assigned_roles',
        'assigned_role_names',
        'role_badges',
        'roles_formatted',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'otp',
        'reset_otp',
        'reset_password_token',
    ];

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'member_roles', 'member_id', 'role_id');
    }

    /**
     * Scope to filter members by role ID
     */
    public function scopeHasRole($query, $roleId)
    {
        return $query->where(function($q) use ($roleId) {
            $q->whereJsonContains('roles', (int) $roleId)
              ->orWhereJsonContains('roles', (string) $roleId);
        });
    }

    /**
     * Scope to filter members by role slug
     */
    public function scopeHasRoleBySlug($query, $slug)
    {
        return $query->whereHas('roles', function($q) use ($slug) {
            $q->where('slug', $slug);
        });
    }

    public function dob(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                return $value ? Carbon::parse($value)->format('Y-m-d') : null;
            }
        );
    }

    public static function resolvePublicBaseUrl(): string
    {
        return ReferenceCatalogCache::instance()->publicBaseUrl();
    }

    public function profilePhotoUrl(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (!empty($this->image)) {
                    if (filter_var($this->image, FILTER_VALIDATE_URL)) {
                        return $this->image;
                    }

                    $cleanPath = ltrim((string) $this->image, '/');
                    if (str_starts_with($cleanPath, 'storage/')) {
                        $cleanPath = substr($cleanPath, 8);
                    }

                    $base = self::resolvePublicBaseUrl();
                    return $base . '/storage/' . $cleanPath;
                }

                $base = self::resolvePublicBaseUrl();
                return $base . '/images/profileimg.png';
            }
        );
    }

    public function resumeUrl(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (empty($this->resume_path)) {
                    return null;
                }

                if (filter_var($this->resume_path, FILTER_VALIDATE_URL)) {
                    return $this->resume_path;
                }

                $cleanPath = ltrim((string) $this->resume_path, '/');
                if (str_starts_with($cleanPath, 'storage/')) {
                    $cleanPath = substr($cleanPath, 8);
                }

                $base = self::resolvePublicBaseUrl();
                return $base . '/storage/' . $cleanPath;
            }
        );
    }

    public function skills(): Attribute
    {
        return Attribute::make(
            get: function () {
                $candidate = is_array($this->candidate_profile) ? $this->candidate_profile : [];
                $skills = $candidate['skills'] ?? null;

                return is_array($skills) ? $skills : null;
            }
        );
    }

    public function experience(): Attribute
    {
        return Attribute::make(
            get: function () {
                $candidate = is_array($this->candidate_profile) ? $this->candidate_profile : [];

                return $candidate['experience'] ?? ($candidate['experience_label'] ?? null);
            }
        );
    }
    public function notify_tokens()
    {
        return $this->hasMany(FcmToken::class, 'user_id')
            ->where('guard', 'member');
    }

    public function fcm_token()
    {
        return $this->hasOne(FcmToken::class, 'user_id')
            ->where('guard', 'member')
            ->latestOfMany();
    }

    public static function hasFcmTokenColumn(): bool
    {
        try {
            $instance = new static();

            return Schema::connection($instance->getConnectionName())
                ->hasColumn($instance->getTable(), 'fcm_token');
        } catch (\Throwable) {
            return false;
        }
    }

    public function currentAge(): Attribute
    {
        return Attribute::make(
            get: function () {
                return $this->dob ? (int)Carbon::parse($this->dob)->diffInYears(Carbon::now()) : 0;
            }
        );
    }
    public function isAdmin(): bool
    {
        if (session()->has('impersonator')) {
            $assignedSlugs = $this->assigned_role_details['slugs'] ?? [];
            return in_array('admin', $assignedSlugs, true) || in_array('project_admin', $assignedSlugs, true) || in_array('senior_survey_men', $assignedSlugs, true) || in_array('super_admin', $assignedSlugs, true);
        }

        $this->syncRoleMemoEpoch();
        if ($this->memoIsAdmin !== null && !$this->isDirty(['roles', 'slug'])) {
            return $this->memoIsAdmin;
        }

        if ($this->slug === 'admin' || $this->slug === 'super-admin' || $this->slug === 'super_admin') {
            return $this->memoIsAdmin = true;
        }

        $assignedSlugs = $this->assigned_role_details['slugs'] ?? [];
        if (is_array($assignedSlugs) && !empty($assignedSlugs)) {
            if (in_array('admin', $assignedSlugs, true) || in_array('project_admin', $assignedSlugs, true) || in_array('senior_survey_men', $assignedSlugs, true) || in_array('super_admin', $assignedSlugs, true)) {
                return $this->memoIsAdmin = true;
            }
            return $this->memoIsAdmin = false;
        }

        if (is_array($this->roles) && !empty($this->roles)) {
            $sysRoles = ReferenceCatalogCache::instance()->systemRoles();
            $idBySlug = $sysRoles['id_by_slug'] ?? [];
            $adminRoleIds = array_values(array_filter([
                $idBySlug['admin'] ?? null,
                $idBySlug['project_admin'] ?? null,
                $idBySlug['senior_survey_men'] ?? null,
                $idBySlug['super_admin'] ?? null,
            ]));
            if (!empty($adminRoleIds) && !empty(array_intersect($this->roles, $adminRoleIds))) {
                return $this->memoIsAdmin = true;
            }
            if (in_array('admin', $this->roles, true) || in_array('project_admin', $this->roles, true) || in_array('senior_survey_men', $this->roles, true) || in_array('super_admin', $this->roles, true)) {
                return $this->memoIsAdmin = true;
            }
        }

        return $this->memoIsAdmin = false;
    }

    public function isSuperAdmin(): bool
    {
        if (session()->has('impersonator')) {
            return false;
        }

        $this->syncRoleMemoEpoch();
        if ($this->memoIsSuperAdmin !== null && !$this->isDirty(['roles', 'slug'])) {
            return $this->memoIsSuperAdmin;
        }

        if ($this->slug === 'super-admin' || $this->slug === 'super_admin') {
            return $this->memoIsSuperAdmin = true;
        }

        $assignedSlugs = $this->assigned_role_details['slugs'] ?? [];
        if (is_array($assignedSlugs) && (in_array('super_admin', $assignedSlugs, true) || in_array('superadmin', $assignedSlugs, true))) {
            return $this->memoIsSuperAdmin = true;
        }

        if (is_array($this->roles) && !empty($this->roles)) {
            $superAdminRoleIds = ReferenceCatalogCache::instance()->systemRoles()['super_admin_ids'] ?? [];
            if (!empty($superAdminRoleIds) && !empty(array_intersect($this->roles, $superAdminRoleIds))) {
                return $this->memoIsSuperAdmin = true;
            }
            if (in_array('super_admin', $this->roles, true) || in_array('superadmin', $this->roles, true) || in_array('super-admin', $this->roles, true)) {
                return $this->memoIsSuperAdmin = true;
            }
        }

        return $this->memoIsSuperAdmin = false;
    }

    /**
     * Check if the role is a member role
     */
    public function isMember(): bool
    {
        return !$this->isAdmin() && !$this->isSuperAdmin();
    }

    public function isCallingTeam(): bool
    {
        return (bool) $this->is_calling_team;
    }

    /**
     * Check whether this member holds a construction or system role slug.
     */
    public function hasRole(string $slug, ?int $projectId = null, bool $includeProjectAssignments = true): bool
    {
        $normalized = strtolower(trim($slug));
        if ($normalized === '') {
            return false;
        }

        $aliases = match ($normalized) {
            'super_admin', 'superadmin', 'super-admin' => ['super_admin', 'superadmin', 'super-admin'],
            'admin' => ['admin'],
            'project_admin', 'project-admin' => ['project_admin', 'project-admin'],
            'senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man' => ['senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'],
            'driver', 'vehicle_driver', 'vehicle driver' => ['vehicle_driver', 'driver'],
            'draft_person', 'draftsman', 'draft man', 'draft_man' => ['draft_person', 'draftsman', 'draft_man'],
            'surveyor', 'survey_man', 'survey-man' => ['surveyor', 'survey_man', 'survey-man'],
            default => [$normalized],
        };

        $memberSlug = strtolower(trim((string) ($this->slug ?? '')));
        if ($memberSlug !== '' && in_array($memberSlug, $aliases, true)) {
            return true;
        }

        $constructionCatalog = ReferenceCatalogCache::instance()->constructionRoles()['by_id'] ?? [];
        foreach ($this->resolveActiveRoleAssignments() as $assignment) {
            if ($projectId !== null) {
                if ($assignment->project_id !== null && (int) $assignment->project_id !== $projectId) {
                    continue;
                }
            } elseif (! $includeProjectAssignments && $assignment->project_id !== null) {
                continue;
            }

            $cRole = $constructionCatalog[(int) $assignment->role_id] ?? null;
            $assignedSlug = strtolower(trim((string) ($cRole['slug'] ?? $assignment->role?->slug ?? '')));
            if ($assignedSlug !== '' && in_array($assignedSlug, $aliases, true)) {
                return true;
            }
        }

        $hasAssignmentHistory = $this->hasRoleAssignmentHistory();
        $isAdminSlugCheck = array_intersect($aliases, ['super_admin', 'superadmin', 'super-admin', 'admin', 'project_admin', 'project-admin', 'senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man']) !== [];

        if (! $hasAssignmentHistory || $isAdminSlugCheck) {
            $rawRoles = $this->attributes['roles'] ?? $this->getRawOriginal('roles');
            $decodedRoles = is_array($rawRoles) ? $rawRoles : (json_decode((string) ($rawRoles ?? ''), true) ?: []);
            $targetIds = array_values(array_unique(array_filter(array_map(
                static fn (string $alias): ?int => self::resolveSystemRoleIdForSlug($alias),
                $aliases
            ))));

            foreach ($decodedRoles as $entry) {
                if (is_numeric($entry) && in_array((int) $entry, $targetIds, true)) {
                    return true;
                }
                if (is_string($entry) && in_array(strtolower(trim($entry)), $aliases, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function getRoleName($roleId)
    {
        // Get role name from relationship
        return $this->roles()->where('id', $roleId)->value('name');
    }

    public function getGuardName(): string
    {
        if ($this->is_calling_team) {
            return 'callingteam';
        }

        return 'member';
    }

    /**
     * Get the dashboard route for this role
     */
    public function getDashboardRoute(): string
    {
        if ($this->is_calling_team) {
            return 'callingteam.dashboard';
        }

        return match ($this->id) {
            1 => 'admin.dashboard',
            3 => 'member.dashboard',
            default => 'home',
        };
    }
    public function employee()
    {
        return $this->hasOne(Employee::class, 'member_id');
    }

    public function latestLocation()
    {
        return $this->hasOne(EmployeeLocation::class, 'member_id')->latestOfMany('captured_at');
    }

    public function latestAttendanceLocation()
    {
        return $this->hasOne(AttendanceRecord::class, 'member_id')
            ->where(function ($query) {
                $query->where(function ($checkIn) {
                    $checkIn->whereNotNull('check_in_latitude')
                        ->whereNotNull('check_in_longitude')
                        ->whereBetween('check_in_latitude', [-90, 90])
                        ->whereBetween('check_in_longitude', [-180, 180]);
                })->orWhere(function ($checkOut) {
                    $checkOut->whereNotNull('check_out_latitude')
                        ->whereNotNull('check_out_longitude')
                        ->whereBetween('check_out_latitude', [-90, 90])
                        ->whereBetween('check_out_longitude', [-180, 180]);
                });
            })
            ->latestOfMany('attendance_date');
    }

    public function departmentList()
    {
        return $this->belongsToMany(Department::class, 'member_department', 'member_id', 'department_id')
            ->withTimestamps();
    }

    public function designationList()
    {
        return $this->belongsToMany(Designation::class, 'member_designation', 'member_id', 'designation_id')
            ->withTimestamps();
    }
    public function getDepartmentNamesAttribute()
    {
        if (is_array($this->departments)) {
            $ids = array_values(array_filter($this->departments, 'is_numeric'));
            $names = array_values(array_filter($this->departments, 'is_string'));
            if (!empty($ids)) {
                $catalog = ReferenceCatalogCache::instance()->departmentsById();
                foreach ($ids as $id) {
                    if (isset($catalog[(int) $id])) {
                        $names[] = $catalog[(int) $id];
                    }
                }
            }
            return implode(', ', array_unique($names));
        }
        return is_string($this->departments) ? $this->departments : '';
    }

    public function getAssignedRoleDetailsAttribute(): array
    {
        $this->syncRoleMemoEpoch();
        if ($this->memoAssignedRoleDetails !== null) {
            return $this->memoAssignedRoleDetails;
        }

        $assignments = $this->resolveActiveRoleAssignments();
        $constructionCatalog = ReferenceCatalogCache::instance()->constructionRoles()['by_id'] ?? [];

        $assignedSlugs = [];
        $assignedNames = [];

        foreach ($assignments as $assignment) {
            $cRole = $constructionCatalog[(int) $assignment->role_id] ?? null;
            $roleSlugRaw = $cRole['slug'] ?? ($assignment->relationLoaded('role') && $assignment->role ? $assignment->role->slug : null);
            $roleNameRaw = $cRole['name'] ?? ($assignment->relationLoaded('role') && $assignment->role ? $assignment->role->name : null);

            if ($roleSlugRaw !== null || $roleNameRaw !== null) {
                $slug = strtolower(trim((string) ($roleSlugRaw ?? '')));

                $formattedName = match ($slug) {
                    'surveyor' => 'Survey Man',
                    'vehicle_driver' => 'Driver',
                    'draft_person' => 'Draft Man',
                    'admin' => 'Admin',
                    'project_admin' => 'Project Admin',
                    'senior_survey_men' => 'Senior Survey Men',
                    'super_admin', 'superadmin' => 'Super Admin',
                    default => (string) $roleNameRaw,
                };
                if ($roleSlugRaw !== null) {
                    $assignedSlugs[] = $roleSlugRaw;
                }
                if ($formattedName !== '') {
                    $assignedNames[] = $formattedName;
                }
            }
        }

        return $this->memoAssignedRoleDetails = [
            'slugs' => array_values(array_unique($assignedSlugs)),
            'names' => array_values(array_unique($assignedNames)),
        ];
    }

    public function getIsAdminAttribute(): bool
    {
        if (array_key_exists('is_admin', $this->attributes)) {
            return (bool) $this->attributes['is_admin'];
        }

        return $this->isAdmin();
    }

    public function getAssignedRolesAttribute(): array
    {
        if (array_key_exists('assigned_roles', $this->attributes) && is_array($this->attributes['assigned_roles'])) {
            return array_values($this->attributes['assigned_roles']);
        }

        $this->syncRoleMemoEpoch();
        if ($this->memoAssignedRoles !== null && !$this->isDirty(['roles', 'slug'])) {
            return $this->memoAssignedRoles;
        }

        $slugs = $this->assigned_role_details['slugs'] ?? [];
        if (!empty($slugs)) {
            return $this->memoAssignedRoles = $slugs;
        }

        if (is_array($this->roles) && !empty($this->roles)) {
            $byId = ReferenceCatalogCache::instance()->systemRoles()['by_id'] ?? [];
            $sysRoleSlugs = [];
            foreach ($this->roles as $rId) {
                if (is_numeric($rId)) {
                    if (isset($byId[(int) $rId]) && !empty($byId[(int) $rId]['slug'])) {
                        $rawSlug = strtolower(trim((string) $byId[(int) $rId]['slug']));
                        $sysRoleSlugs[] = match ($rawSlug) {
                            'senior-survey-men', 'senior_survey_man', 'senior-survey-man' => 'senior_survey_men',
                            'project-admin' => 'project_admin',
                            default => $rawSlug,
                        };
                    }
                } elseif (is_string($rId) && trim($rId) !== '') {
                    $rawSlug = strtolower(trim($rId));
                    $sysRoleSlugs[] = match ($rawSlug) {
                        'senior-survey-men', 'senior_survey_man', 'senior-survey-man' => 'senior_survey_men',
                        'project-admin' => 'project_admin',
                        default => $rawSlug,
                    };
                }
            }
            if (!empty($sysRoleSlugs)) {
                return $this->memoAssignedRoles = array_values(array_unique($sysRoleSlugs));
            }
        }

        if ($this->isAdmin() || $this->slug === 'admin') {
            return $this->memoAssignedRoles = ['admin'];
        }

        return $this->memoAssignedRoles = ['member'];
    }

    public function getAssignedRoleNamesAttribute(): array
    {
        if (array_key_exists('assigned_role_names', $this->attributes) && is_array($this->attributes['assigned_role_names'])) {
            return array_values($this->attributes['assigned_role_names']);
        }

        $this->syncRoleMemoEpoch();
        if ($this->memoAssignedRoleNames !== null && !$this->isDirty(['roles', 'slug'])) {
            return $this->memoAssignedRoleNames;
        }

        $names = $this->assigned_role_details['names'] ?? [];
        if (!empty($names)) {
            return $this->memoAssignedRoleNames = $names;
        }

        if (is_array($this->roles) && !empty($this->roles)) {
            $byId = ReferenceCatalogCache::instance()->systemRoles()['by_id'] ?? [];
            $mappedNames = [];
            foreach ($this->roles as $rId) {
                if (is_numeric($rId)) {
                    $sr = $byId[(int) $rId] ?? null;
                    if (!$sr) {
                        continue;
                    }
                    $srSlug = strtolower(trim($sr['slug'] ?? ''));
                    if (in_array($srSlug, ['admin', 'project_admin', 'project-admin', 'senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man', 'super_admin', 'superadmin'], true)) {
                        $mappedNames[] = $sr['name'];
                    }
                } elseif (is_string($rId) && trim($rId) !== '') {
                    $label = match (strtolower(trim($rId))) {
                        'senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man' => 'Senior Survey Men',
                        'project_admin', 'project-admin' => 'Project Admin',
                        'admin' => 'Admin',
                        'super_admin', 'superadmin' => 'Super Admin',
                        default => null,
                    };
                    if ($label !== null) {
                        $mappedNames[] = $label;
                    }
                }
            }
            if (!empty($mappedNames)) {
                return $this->memoAssignedRoleNames = array_values(array_unique($mappedNames));
            }
        }

        if ($this->isAdmin() || $this->slug === 'admin') {
            return $this->memoAssignedRoleNames = ['Admin'];
        }

        return $this->memoAssignedRoleNames = ['Member'];
    }

    public function getRoleNamesAttribute()
    {
        $assignedNames = $this->assigned_role_names;
        if (!empty($assignedNames)) {
            return implode(', ', $assignedNames);
        }

        if ($this->isAdmin() || $this->slug === 'admin') {
            return 'Admin';
        }

        if (is_array($this->roles) && !empty($this->roles)) {
            $byId = ReferenceCatalogCache::instance()->systemRoles()['by_id'] ?? [];
            $names = [];
            foreach ($this->roles as $rId) {
                if (isset($byId[(int) $rId]['name'])) {
                    $names[] = $byId[(int) $rId]['name'];
                }
            }
            return implode(', ', $names);
        }

        return 'Member';
    }

    public function getDesignationNamesAttribute()
    {
        if (is_array($this->designation)) {
            $ids = array_values(array_filter($this->designation, 'is_numeric'));
            $names = array_values(array_filter($this->designation, 'is_string'));
            if (!empty($ids)) {
                $catalog = ReferenceCatalogCache::instance()->designationsById();
                foreach ($ids as $id) {
                    if (isset($catalog[(int) $id])) {
                        $names[] = $catalog[(int) $id];
                    }
                }
            }
            return implode(', ', array_unique($names));
        }
        return is_string($this->designation) ? $this->designation : '';
    }

    public function getRoleBadgesAttribute(): array
    {
        if (array_key_exists('role_badges', $this->attributes) && is_array($this->attributes['role_badges'])) {
            return array_values($this->attributes['role_badges']);
        }

        $this->syncRoleMemoEpoch();
        if ($this->memoRoleBadges !== null && !$this->isDirty(['roles', 'slug', 'designation'])) {
            return $this->memoRoleBadges;
        }

        $badges = [];

        $superAdminSlugs = ['super_admin', 'superadmin'];
        $adminOnlySlugs = ['admin', 'project_admin', 'project-admin', 'senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'];
        $sysRoles = ReferenceCatalogCache::instance()->systemRoles();
        $superAdminRoleIds = !empty($sysRoles['super_admin_ids']) ? $sysRoles['super_admin_ids'] : [2];
        $adminOnlyRoleIds = !empty($sysRoles['admin_only_ids']) ? $sysRoles['admin_only_ids'] : [3, 9];
        $byId = $sysRoles['by_id'] ?? [];

        // 1. Super Admin
        $memberRoles = is_array($this->roles) ? $this->roles : [];
        $isSuperAdmin = $this->slug === 'super-admin';
        if (!$isSuperAdmin) {
            foreach ($memberRoles as $r) {
                if (is_numeric($r) && in_array((int) $r, $superAdminRoleIds, true)) {
                    $isSuperAdmin = true;
                    break;
                }
                if (is_string($r) && in_array(strtolower(trim($r)), $superAdminSlugs, true)) {
                    $isSuperAdmin = true;
                    break;
                }
            }
        }
        if ($isSuperAdmin) {
            $badges[] = 'Super Admin';
        }

        // 2. Admin (skip redundant Admin badge for Super Admin accounts)
        $isAdmin = false;
        if (!$isSuperAdmin) {
            if ($this->isAdmin() || $this->slug === 'admin') {
                $isAdmin = true;
            } else {
                foreach ($memberRoles as $r) {
                    if (is_numeric($r) && in_array((int) $r, $adminOnlyRoleIds, true)) {
                        $isAdmin = true;
                        break;
                    }
                    if (is_string($r) && in_array(strtolower(trim($r)), $adminOnlySlugs, true)) {
                        $isAdmin = true;
                        break;
                    }
                }
            }
        }
        if ($isAdmin) {
            $badges[] = 'Admin';
        }

        // 3. Assigned roles from MemberRoleAssignment
        $hasAssignmentHistory = $this->hasRoleAssignmentHistory();
        if (!empty($this->assigned_role_names)) {
            foreach ($this->assigned_role_names as $rName) {
                if (!empty($rName)) {
                    $badges[] = trim($rName);
                }
            }
        }

        // 4. Mapped from legacy system `roles` column (only admin roles if assignment history exists)
        if (!empty($memberRoles)) {
            foreach ($memberRoles as $rId) {
                if (!is_numeric($rId)) {
                    continue;
                }
                $sr = $byId[(int) $rId] ?? null;
                if (!$sr) {
                    continue;
                }
                if ($hasAssignmentHistory && !in_array(strtolower(trim($sr['slug'])), ['super_admin', 'superadmin', 'admin', 'project_admin', 'project-admin', 'senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'], true)) {
                    continue;
                }
                if (!empty($sr['name'])) {
                    $badges[] = $sr['name'];
                }
            }
        }

        // Clean & Deduplicate (strictly roles only; no designations or duplicate aliases)
        $unique = [];
        $seen = [];
        foreach ($badges as $b) {
            $cleaned = trim((string) $b);
            if ($cleaned === '' || strcasecmp($cleaned, 'Member') === 0 || strcasecmp($cleaned, 'Team Member') === 0) {
                continue;
            }
            $norm = strtolower(preg_replace('/[^a-z0-9]/', '', $cleaned));
            if (!isset($seen[$norm])) {
                $seen[$norm] = true;
                $unique[] = $cleaned;
            }
        }

        // Deduplicate aliases
        $hasBadge = static function (string $target) use ($unique): bool {
            foreach ($unique as $u) {
                if (strcasecmp((string) $u, $target) === 0) {
                    return true;
                }
            }
            return false;
        };

        if ($hasBadge('Vehicle Driver')) {
            $unique = array_values(array_filter($unique, fn ($u) => strcasecmp($u, 'Driver') !== 0));
        }
        if ($hasBadge('Surveyor')) {
            $unique = array_values(array_filter($unique, fn ($u) => strcasecmp($u, 'Survey Man') !== 0));
        }
        if ($hasBadge('Draft Person')) {
            $unique = array_values(array_filter($unique, fn ($u) => strcasecmp($u, 'Draft Man') !== 0));
        }

        return $this->memoRoleBadges = $unique;
    }

    public function getRolesFormattedAttribute(): string
    {
        if (array_key_exists('roles_formatted', $this->attributes) && is_string($this->attributes['roles_formatted'])) {
            return $this->attributes['roles_formatted'];
        }

        $badges = $this->role_badges;
        return !empty($badges) ? '[' . implode('] [', $badges) . ']' : '';
    }

    public function appNotifications(string $model = 'member'): HasMany
    {
        return $this->hasMany(Notification::class, 'listing_id')
            ->where('model', $model);
    }

    public function unreadAppNotifications(string $model = 'member'): HasMany
    {
        return $this->appNotifications($model)
            ->where('status', 'unread')
            ->whereNull('viewed_at');
    }

    public function unreadAppNotificationsCount(string $model = 'member'): int
    {
        return $this->unreadAppNotifications($model)->count();
    }

    public function markAppNotificationAsRead(string $uuid, string $model = 'member'): bool
    {
        $notification = $this->appNotifications($model)->where('uuid', $uuid)->first();
        if (!$notification) {
            return false;
        }

        $notification->update([
            'status' => 'read',
            'viewed_at' => $notification->viewed_at ?? now(),
        ]);

        return true;
    }

    public function markAppNotificationAsUnread(string $uuid, string $model = 'member'): bool
    {
        $notification = $this->appNotifications($model)->where('uuid', $uuid)->first();
        if (!$notification) {
            return false;
        }

        $notification->update([
            'status' => 'unread',
            'viewed_at' => null,
        ]);

        return true;
    }

    public function markAllAppNotificationsAsRead(string $model = 'member'): int
    {
        return $this->unreadAppNotifications($model)->update([
            'status' => 'read',
            'viewed_at' => now(),
        ]);
    }

    public function deleteAppNotification(string $uuid, string $model = 'member'): bool
    {
        $notification = $this->appNotifications($model)->where('uuid', $uuid)->first();
        if (!$notification) {
            return false;
        }

        $notification->delete();
        return true;
    }

    public function deleteAllAppNotifications(string $model = 'member'): int
    {
        return $this->appNotifications($model)->delete();
    }

    public function generatePasswordResetToken()
    {
        $this->reset_password_token = Str::random(60);
        $this->reset_password_token_expires_at = now()->addMinutes(10);
        $this->save();

        return $this->reset_password_token;
    }

    public function clearPasswordResetToken()
    {
        $this->reset_password_token = null;
        $this->reset_password_token_expires_at = null;
        $this->save();
    }

    public function relationsToArray(): array
    {
        if ($this->relationLoaded('employee')) {
            $emp = $this->getRelation('employee');
            if ($emp instanceof Employee) {
                $emp->setCachedMemberImage($this->image);
            }
        }

        return parent::relationsToArray();
    }

    public function getEmployeeCodeAttribute(): string
    {
        if ($this->memoEmployeeCode !== null) {
            return $this->memoEmployeeCode;
        }

        if ($this->relationLoaded('employee')) {
            $emp = $this->getRelation('employee');
            if ($emp && !empty($emp->employee_id)) {
                return $this->memoEmployeeCode = 'Employee ID: ' . $emp->employee_id;
            }
        } elseif ($this->exists && $this->id) {
            try {
                $employeeId = Employee::where('member_id', $this->id)->value('employee_id');
                if (!empty($employeeId)) {
                    return $this->memoEmployeeCode = 'Employee ID: ' . $employeeId;
                }
            } catch (\Throwable) {
                // Defensive guard when database is not connected or in test mock mode
            }
        }

        // Standardized fallback formatted as shown in screenshot (e.g. EMP00125)
        $cleanId = sprintf('%05d', abs(crc32((string) $this->id)) % 100000);
        return $this->memoEmployeeCode = 'Employee ID: EMP' . $cleanId;
    }
}
