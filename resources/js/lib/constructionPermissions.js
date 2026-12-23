export const RESTRICTED_NON_ADMIN_EXCLUDED_ROLES = [
    "super_admin",
    "superadmin",
    "crm_super_admin",
    "admin",
    "project_admin",
    "senior_survey_men",
    "senior-survey-men",
    "senior_survey_man",
    "senior-survey-man",
];

export const PERMISSION_ALIASES = {
    "drawing_approval.manage": ["drafting.manage", "drafting.view", "document.manage", "drawing_approval.view"],
    "drafting.manage": ["drawing_approval.manage", "drawing_approval.view", "document.manage", "drafting.view"],
    "survey_plan.manage": ["survey.manage", "survey_submission.review", "survey_plan.view", "survey.view"],
    "survey.manage": ["survey_plan.manage", "survey.view", "survey_plan.view"],
    "vehicle_tracking.manage": ["vehicle.manage", "vehicle_assignment.manage", "vehicle_tracking.view"],
    "vehicle.manage": ["vehicle_tracking.manage", "vehicle.view"],
    "equipment_category.manage": ["equipment.manage", "equipment_category.view"],
    "equipment.manage": [
        "equipment_category.manage",
        "equipment_usage.manage",
        "equipment_allocation.manage",
        "equipment_tracking.manage",
        "equipment_tracking.view",
        "equipment.view",
    ],
    "equipment_tracking.manage": [
        "equipment.manage",
        "equipment_allocation.manage",
        "equipment_usage.manage",
        "equipment_tracking.view",
    ],
    "billing.manage": ["billing_invoice.manage", "billing_payment.manage", "billing.view"],
    "handover.manage": ["project_closure.manage", "handover.view"],
    "execution.manage": ["execution_task.manage", "execution.view", "execution.task.view"],
    "execution_task.manage": ["execution.manage", "execution.task.view", "execution.view"],
};

export function resolveActiveRoleSlug(pageProps) {
    const activeRole = pageProps?.active_role || pageProps?.auth?.active_role;
    return String(typeof activeRole === "string" ? activeRole : activeRole?.slug || "")
        .toLowerCase()
        .trim();
}

export function isRestrictedActiveRole(pageProps) {
    const slug = resolveActiveRoleSlug(pageProps);
    return Boolean(slug && !RESTRICTED_NON_ADMIN_EXCLUDED_ROLES.includes(slug));
}

export function hasConstructionPermission(userPermissions, requiredPermissions, bypassAsAdmin = false) {
    if (bypassAsAdmin) return true;
    if (!requiredPermissions || (Array.isArray(requiredPermissions) && requiredPermissions.length === 0)) {
        return true;
    }
    if (!Array.isArray(userPermissions) || userPermissions.length === 0) {
        return false;
    }
    if (userPermissions.includes("*")) {
        return true;
    }

    const targets = Array.isArray(requiredPermissions) ? requiredPermissions : [requiredPermissions];

    return targets.some((permSlug) => {
        const permsToCheck = [permSlug, ...(PERMISSION_ALIASES[permSlug] || [])];

        return permsToCheck.some((slug) => {
            if (userPermissions.includes(slug)) return true;

            const prefix = String(slug).split(".")[0];
            if (userPermissions.includes(`${prefix}.*`)) return true;

            if (slug.endsWith(".manage")) {
                const base = slug.slice(0, -".manage".length);
                return (
                    userPermissions.includes(`${base}.view`) ||
                    userPermissions.includes(`${base}.create`) ||
                    userPermissions.includes(`${base}.edit`) ||
                    userPermissions.includes(`${base}.delete`)
                );
            }

            if (slug.endsWith(".view")) {
                const base = slug.slice(0, -".view".length);
                return userPermissions.includes(`${base}.manage`);
            }

            return false;
        });
    });
}

export function resolvePermissionState(pageProps, { variant = null, excludeProjectAdminBypass = false } = {}) {
    const auth = pageProps?.auth || {};
    const user = auth?.user;
    const guard = auth?.guard;
    const isImpersonating = Boolean(pageProps?.is_impersonating || auth?.is_impersonating);
    const activeRoleSlug = resolveActiveRoleSlug(pageProps);
    const isProjectAdmin = activeRoleSlug === "project_admin";
    const seniorSurveyBlocked =
        activeRoleSlug === "senior_survey_men" ||
        activeRoleSlug === "senior-survey-men" ||
        activeRoleSlug === "senior_survey_man" ||
        activeRoleSlug === "senior-survey-man";
    const isRestrictedRole = isRestrictedActiveRole(pageProps);
    const projectAdminBlocked = excludeProjectAdminBypass && isProjectAdmin;

    const isProjectOwner =
        !isImpersonating &&
        !isRestrictedRole &&
        !projectAdminBlocked &&
        !seniorSurveyBlocked &&
        Boolean(
            user?.is_project_owner == 1 ||
                user?.is_project_owner === true ||
                (guard === "superadmin" && (user?.id == 1 || user?.id === "1")) ||
                (guard === "superadmin" && user?.email === "superadmin@gmail.com") ||
                user?.role === "project_owner" ||
                user?.slug === "project-owner" ||
                (!user?.company_id && guard === "superadmin")
        );

    const isSuperAdmin =
        !isImpersonating &&
        !isRestrictedRole &&
        !projectAdminBlocked &&
        !seniorSurveyBlocked &&
        (isProjectOwner ||
            guard === "superadmin" ||
            user?.email === "superadmin@gmail.com" ||
            Boolean(user?.is_super_admin) ||
            user?.slug === "super-admin" ||
            user?.slug === "super_admin" ||
            (Array.isArray(user?.assigned_roles) &&
                (user.assigned_roles.includes("super_admin") || user.assigned_roles.includes("superadmin"))) ||
            (Array.isArray(user?.roles) &&
                (user.roles.includes("super_admin") || user.roles.includes("superadmin"))));

    const isAdminUser =
        !isRestrictedRole &&
        (isSuperAdmin ||
            Boolean(user?.is_admin) ||
            user?.slug === "admin" ||
            seniorSurveyBlocked ||
            (Array.isArray(user?.assigned_roles) &&
                (user.assigned_roles.includes("admin") ||
                    user.assigned_roles.includes("project_admin") ||
                    user.assigned_roles.includes("senior_survey_men"))) ||
            (Array.isArray(user?.roles) &&
                (user.roles.includes("admin") ||
                    user.roles.includes("project_admin") ||
                    user.roles.includes("senior_survey_men") ||
                    user.roles.includes(9) ||
                    user.roles.includes("9") ||
                    user.roles.includes(3) ||
                    user.roles.includes("3"))));

    const userPermissions =
        variant === "member"
            ? pageProps?.permissions ?? auth?.permissions ?? auth?.construction_permissions ?? []
            : auth?.permissions ?? auth?.construction_permissions ?? pageProps?.permissions ?? [];

    const hasPerm = (itemPerms) =>
        hasConstructionPermission(userPermissions, itemPerms, isProjectOwner || isSuperAdmin);

    return {
        auth,
        user,
        guard,
        activeRoleSlug,
        isProjectAdmin,
        isImpersonating,
        isRestrictedRole,
        isProjectOwner,
        isSuperAdmin,
        isAdminUser,
        userPermissions,
        hasPerm,
    };
}
