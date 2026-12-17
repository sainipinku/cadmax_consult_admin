import React from "react";
import { Link, usePage } from "@inertiajs/react";
import SidebarBrandLogo from "@/Components/SidebarBrandLogo";
import {
    FaBuilding,
    FaUsers,
    FaProjectDiagram,
    FaBoxes,
    FaTruck,
    FaCogs,
    FaHandshake,
    FaTachometerAlt,
    FaCity,
    FaLayerGroup,
    FaRoute,
    FaTools,
    FaMoneyBillWave,
    FaShieldAlt,
    FaMapMarkerAlt,
    FaHistory,
    FaCalendarCheck,
    FaGasPump,
    FaBell,
} from "react-icons/fa";

const safeRoute = (routeName, fallback = "#") => {
    try {
        return route(routeName);
    } catch {
        return fallback;
    }
};

const navigation = [
    {
        section: "Overview",
        items: [
            {
                label: "ERP Dashboard",
                permissions: ["dashboard.view"],
                getHref: () => safeRoute("admin.dashboard", safeRoute("admin.construction.dashboard")),
                active: ["admin.dashboard", "admin.construction.dashboard", "super.dashboard"],
                icon: FaTachometerAlt,
            },
            {
                label: "Activity & Audit Logs",
                permissions: ["audit_log.view", "dashboard.view"],
                getHref: () => safeRoute("admin.audit_logs.index", "#"),
                active: ["admin.audit_logs.*"],
                icon: FaHistory,
            },
            {
                label: "Notifications",
                permissions: ["notification.manage", "notification.view"],
                getHref: () =>
                    safeRoute(
                        "admin.notifications.settings.index",
                        safeRoute("super.notifications.settings.index", "/admin/notification-controls")
                    ),
                active: ["admin.notifications.settings.*", "super.notifications.settings.*"],
                icon: FaBell,
            },
            {
                label: "Admin & Super Admins",
                permissions: ["super_admin.manage", "super_admin.view"],
                adminOnly: true,
                getHref: () => safeRoute("super.super_admins.index"),
                active: ["super.super_admins.*"],
                icon: FaUsers,
            },
            {
                label: "Role Management",
                permissions: ["role.manage", "role.view", "role.assign_permissions", "role.create", "role.edit"],
                getHref: () => safeRoute("super.role.list"),
                active: ["super.role.*"],
                icon: FaShieldAlt,
            },
        ],
    },
    {
        section: "Foundation",
        items: [
            {
                label: "Employee Management",
                permissions: ["employee.manage", "employee.view"],
                getHref: () => safeRoute("super.employees.list"),
                active: ["super.employees.*"],
                icon: FaUsers,
            },
            {
                label: "Client Registration",
                permissions: ["client.manage", "client.view"],
                getHref: () => safeRoute("super.construction.clients.index"),
                active: ["super.construction.clients.*"],
                icon: FaCity,
            },
        ],
    },
    {
        section: "Project Lifecycle",
        items: [
            {
                label: "Projects & Budget",
                permissions: ["project.manage", "project.view"],
                getHref: () => safeRoute("admin.construction.projects.index", safeRoute("super.construction.projects.index")),
                active: ["admin.construction.projects.*", "super.construction.projects.*"],
                icon: FaProjectDiagram,
            },
            {
                label: "Attendance Logs",
                permissions: ["attendance.view", "attendance.review", "attendance.details"],
                getHref: () => safeRoute("admin.construction.attendance.index", safeRoute("super.construction.attendance.index")),
                active: ["admin.construction.attendance.*", "super.construction.attendance.*"],
                icon: FaCalendarCheck,
            },
        ],
    },
    {
        section: "Fleet & Equipment",
        items: [
            {
                label: "Vehicle Management",
                permissions: ["vehicle.manage", "vehicle.view"],
                getHref: () => safeRoute("super.vehicles.list"),
                active: ["super.vehicles.*"],
                icon: FaTruck,
            },
            {
                label: "Vehicle Tracking",
                permissions: ["vehicle_tracking.manage", "vehicle.manage", "vehicle_assignment.manage", "vehicle_tracking.view"],
                getHref: () => safeRoute("admin.construction.vehicles.index", safeRoute("super.construction.vehicles.index")),
                active: ["admin.construction.vehicles.*", "super.construction.vehicles.*"],
                icon: FaRoute,
            },
            {
                label: "Fuel History Logs",
                permissions: ["fuel_entry.view", "fuel_entry.verify", "fuel_entry.details"],
                getHref: () => safeRoute("admin.construction.fuel.index", safeRoute("super.construction.fuel.index")),
                active: ["admin.construction.fuel.*", "super.construction.fuel.*"],
                icon: FaGasPump,
            },
            {
                label: "Equipment Categories",
                permissions: ["equipment_category.manage", "equipment.manage", "equipment_category.view"],
                getHref: () => safeRoute("super.equipment.categories.list"),
                active: ["super.equipment.categories.*"],
                icon: FaLayerGroup,
            },
            {
                label: "Equipment Management",
                permissions: ["equipment.manage", "equipment_usage.manage", "equipment_allocation.manage", "equipment.view"],
                getHref: () => safeRoute("super.equipment.list"),
                active: ["super.equipment.*"],
                exclude: ["super.equipment.categories.*"],
                icon: FaTools,
            },
            {
                label: "Equipment Tracking",
                permissions: [
                    "equipment_tracking.manage",
                    "equipment_tracking.view",
                    "equipment.manage",
                    "equipment_allocation.manage",
                    "equipment_usage.manage",
                    "equipment.view",
                ],
                getHref: () => safeRoute("admin.construction.equipment.index", safeRoute("super.construction.equipment.index")),
                active: ["admin.construction.equipment.*", "super.construction.equipment.*"],
                icon: FaMapMarkerAlt,
            },
        ],
    },
    {
        section: "Finance & Closure",
        items: [
            {
                label: "Accounts & Billing",
                permissions: ["billing.manage", "billing.view", "billing_invoice.manage", "billing_payment.manage"],
                getHref: () => safeRoute("admin.construction.billing.index", safeRoute("super.construction.billing.index")),
                active: ["admin.construction.billing.*", "super.construction.billing.*"],
                icon: FaMoneyBillWave,
            },
            {
                label: "Handover & Closure",
                permissions: ["handover.manage", "project_closure.manage", "handover.view"],
                getHref: () => safeRoute("admin.construction.handover.index", safeRoute("super.construction.handover.index")),
                active: ["admin.construction.handover.*", "super.construction.handover.*"],
                icon: FaHandshake,
            },
        ],
    },
];

const stageLabels = {
    budget_pending: "Budget Pending",
    budget_approved: "Budget Approved",
    team_assigned: "Team Assigned",
    planning: "Planning",
    survey: "Survey",
    foundation: "Foundation",
    structure: "Structure",
    finishing: "Finishing",
    handover: "Handover",
    completed: "Completed",
};

const statusColors = {
    draft: "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300",
    active: "bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300",
    completed: "bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300",
    on_hold: "bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300",
    cancelled: "bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300",
};

export default function Sidebar({ isOpen, onClose }) {
    const { props } = usePage();
    const auth = props?.auth;
    const user = auth?.user;
    const guard = auth?.guard;
    const isImpersonating = Boolean(props?.is_impersonating || auth?.is_impersonating);
    const currentProject = props?.current_project;
    const userPermissions = auth?.permissions || auth?.construction_permissions || [];

    const activeRole = props?.active_role;
    const roleDisplayName = 
        activeRole?.name ||
        (Array.isArray(user?.assigned_roles) && user.assigned_roles[0] ? user.assigned_roles[0].replace(/_/g, ' ') : null);

    const isSuperAdminUnimpersonated = !isImpersonating && (
        guard === "superadmin" ||
        user?.email === "superadmin@gmail.com" ||
        Boolean(user?.is_super_admin) || 
        user?.slug === "super-admin" || 
        user?.slug === "super_admin" ||
        (Array.isArray(user?.assigned_roles) && (user.assigned_roles.includes("super_admin") || user.assigned_roles.includes("superadmin"))) ||
        (Array.isArray(user?.roles) && (user.roles.includes("super_admin") || user.roles.includes("superadmin")))
    );
    const isAdminUser = 
        isSuperAdminUnimpersonated ||
        Boolean(user?.is_admin) || 
        user?.slug === "admin" || 
        (Array.isArray(user?.assigned_roles) && (user.assigned_roles.includes("admin") || user.assigned_roles.includes("project_admin"))) ||
        (Array.isArray(user?.roles) && (user.roles.includes("admin") || user.roles.includes("project_admin") || user.roles.includes(9) || user.roles.includes("9") || user.roles.includes(3) || user.roles.includes("3")));
    const isSuperAdmin = isSuperAdminUnimpersonated;

    const isEmployeeView = isImpersonating && !isAdminUser;

    const permissionAliases = {
        "drawing_approval.manage": ["drafting.manage", "drafting.view", "document.manage", "drawing_approval.view"],
        "drafting.manage": ["drawing_approval.manage", "drawing_approval.view", "document.manage", "drafting.view"],
        "survey_plan.manage": ["survey.manage", "survey_submission.review", "survey_plan.view", "survey.view"],
        "survey.manage": ["survey_plan.manage", "survey.view", "survey_plan.view"],
        "vehicle_tracking.manage": ["vehicle.manage", "vehicle_assignment.manage", "vehicle_tracking.view"],
        "vehicle.manage": ["vehicle_tracking.manage", "vehicle.view"],
        "equipment_category.manage": ["equipment.manage", "equipment_category.view"],
        "equipment.manage": ["equipment_category.manage", "equipment_usage.manage", "equipment_allocation.manage", "equipment_tracking.manage", "equipment_tracking.view", "equipment.view"],
        "equipment_tracking.manage": ["equipment.manage", "equipment_allocation.manage", "equipment_usage.manage", "equipment_tracking.view"],
        "billing.manage": ["billing_invoice.manage", "billing_payment.manage", "billing.view"],
        "handover.manage": ["project_closure.manage", "handover.view"],
        "execution.manage": ["execution_task.manage", "execution.view", "execution.task.view"],
        "execution_task.manage": ["execution.manage", "execution.task.view", "execution.view"],
    };

    const hasPerm = (target) => {
        if (!target) return true;
        if (isSuperAdmin) return true;
        if (!Array.isArray(userPermissions) || userPermissions.length === 0) return false;

        const targets = Array.isArray(target) ? target : [target];

        return targets.some((permSlug) => {
            const permsToCheck = [permSlug, ...(permissionAliases[permSlug] || [])];

            return permsToCheck.some((slug) => {
                if (userPermissions.includes(slug)) return true;
                const viewSlug = slug.endsWith(".manage") ? slug.replace(".manage", ".view") : slug;
                const createSlug = slug.endsWith(".manage") ? slug.replace(".manage", ".create") : slug;
                const editSlug = slug.endsWith(".manage") ? slug.replace(".manage", ".edit") : slug;
                const deleteSlug = slug.endsWith(".manage") ? slug.replace(".manage", ".delete") : slug;
                const manageSlug = slug.endsWith(".view") ? slug.replace(".view", ".manage") : slug;

                return (
                    userPermissions.includes(viewSlug) ||
                    userPermissions.includes(createSlug) ||
                    userPermissions.includes(editSlug) ||
                    userPermissions.includes(deleteSlug) ||
                    userPermissions.includes(manageSlug)
                );
            });
        });
    };

    const isProjectOwner = user?.is_project_owner == 1 || (user && (user.id == 1 || user.id === '1'));

    const visibleNavigation = navigation
        .map((group) => {
            const items = group.items
                .filter((item) => {
                    if (isSuperAdmin) return true;
                    if (item.adminOnly && !isAdminUser) return false;
                    return hasPerm(item.permissions || item.permission);
                })
                .map((item) => {
                    if (item.label === "Admin & Super Admins" && !isProjectOwner) {
                        return { ...item, label: "Admin" };
                    }
                    return item;
                });
            return { ...group, items };
        })
        .filter((group) => group.items.length > 0);

    return (
        <>
            {/* Backdrop overlay - closes sidebar when clicking outside */}
            {isOpen && (
                <div
                    className="fixed inset-0 z-30 bg-black/40 backdrop-blur-sm xl:hidden"
                    onClick={onClose}
                />
            )}

            <aside
                className={`fixed left-0 top-0 z-40 flex h-screen w-[288px] flex-col bg-white text-slate-900 shadow-md transition-transform duration-300 ease-in-out dark:bg-slate-950 dark:text-white ${
                    isOpen ? "translate-x-0" : "-translate-x-full"
                }`}
            >
                {/* ── Brand Header ─────────────────────────────── */}
                <SidebarBrandLogo onClose={onClose} />

                {/* ── Workspace & User Profile Header (Draft Person parity) ── */}
                <div className="shrink-0 border-b border-gray-200 px-4 py-3 dark:border-emerald-500/20">
                    <p className="text-[10px] font-semibold uppercase tracking-[0.22em] text-emerald-600 dark:text-emerald-400">
                        {isSuperAdmin
                            ? "Super Admin Workspace"
                            : roleDisplayName
                              ? `${roleDisplayName} Workspace`
                              : isAdminUser
                                ? "Admin ERP Workspace"
                                : "Employee Workspace"}
                    </p>
                    <p className="mt-1.5 text-sm text-slate-600 dark:text-slate-300">
                        Assigned projects, survey review, drafting approvals and execution.
                    </p>
                    {user?.name ? (
                        <div className="mt-3 flex items-center gap-2.5">
                            <div className="relative shrink-0">
                                <span className="flex h-8 w-8 items-center justify-center overflow-hidden rounded-full border border-emerald-200 bg-emerald-100 text-sm font-bold text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300">
                                    {user.profile_photo_url ? (
                                        <img
                                            src={user.profile_photo_url}
                                            alt={user.name}
                                            className="h-full w-full object-cover"
                                            onError={(e) => {
                                                e.currentTarget.src = "/images/profileimg.png";
                                            }}
                                        />
                                    ) : (
                                        (user.name || "U").charAt(0).toUpperCase()
                                    )}
                                </span>
                                <span className="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-white bg-emerald-500 dark:border-slate-950" />
                            </div>
                            <div className="min-w-0">
                                <p className="truncate text-sm font-semibold text-slate-900 dark:text-white">
                                    {user.name}
                                </p>
                                {user.email ? (
                                    <p className="truncate text-[11px] text-slate-500 dark:text-slate-400">
                                        {user.email}
                                    </p>
                                ) : null}
                            </div>
                        </div>
                    ) : null}
                </div>

                {/* ── Current Project ──────────────────────────── */}
                {currentProject && (
                    <div className="shrink-0 border-b border-gray-200/80 px-4 py-3 dark:border-emerald-500/20">
                        <div className="rounded-xl bg-gradient-to-r from-emerald-50 to-teal-50 p-3 dark:from-emerald-500/15 dark:to-teal-500/10">
                            <p className="text-[10px] font-bold uppercase tracking-[0.18em] text-emerald-600 dark:text-emerald-300">
                                Active Project
                            </p>
                            <p className="mt-1 truncate text-[13px] font-semibold text-slate-900 dark:text-white">
                                {currentProject.name}
                            </p>
                            <div className="mt-2 flex flex-wrap items-center gap-1.5">
                                <span className="rounded-full bg-white px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-900 dark:text-slate-300">
                                    {currentProject.project_code}
                                </span>
                                {currentProject.current_stage ? (
                                    <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                        {stageLabels[currentProject.current_stage] || currentProject.current_stage}
                                    </span>
                                ) : null}
                                {currentProject.status ? (
                                    <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                        statusColors[currentProject.status] || statusColors.draft
                                    }`}>
                                        {currentProject.status}
                                    </span>
                                ) : null}
                            </div>
                        </div>
                    </div>
                )}

                {/* ── Scrollable Navigation ────────────────────── */}
                <nav className="flex-1 overflow-y-auto overflow-x-hidden px-[10px] py-[12px] sidebar-scroll">
                    {visibleNavigation.map((group) => (
                        <div key={group.section} className="mb-4 last:mb-0">
                            <p className="mb-1.5 px-3 text-[10px] font-bold uppercase tracking-[0.2em] text-slate-400 dark:text-slate-500">
                                {group.section}
                            </p>
                            <div className="space-y-1">
                                {group.items.map((item) => {
                                    const isActive =
                                        item.active.some((pattern) => route().current(pattern)) &&
                                        (!item.exclude || !item.exclude.some((pattern) => route().current(pattern)));
                                    const Icon = item.icon;
                                    const href = item.getHref();

                                    return (
                                        <Link
                                            key={item.label}
                                            href={href}
                                            className={`flex items-center gap-3 rounded-xl px-[12px] py-[11px] text-[14px] font-medium transition-all duration-200 ${
                                                isActive
                                                    ? "bg-emerald-600 text-white shadow-md shadow-emerald-500/20"
                                                    : "text-[#52525B] hover:bg-emerald-50 hover:text-emerald-700 dark:text-slate-300 dark:hover:bg-slate-900 dark:hover:text-emerald-300"
                                            }`}
                                        >
                                            <Icon className="w-[17px] h-[17px] shrink-0" />
                                            <span className="flex-1 truncate">{item.label}</span>
                                            {isActive && <span className="ml-auto w-1.5 h-6 rounded-full bg-white/80" />}
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </nav>

                {/* ── Bottom Emerald Summary Card ──────────────── */}
                <div className="shrink-0 mt-auto px-4 pt-2 pb-5">
                    <div className="rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 p-4 text-white shadow-md">
                        <p className="text-[10px] uppercase tracking-wider opacity-80">Project Operations</p>
                        <p className="mt-1 text-sm font-semibold">Survey &amp; Approval Flow</p>
                        <p className="mt-2 text-[11px] opacity-80 leading-relaxed">
                            Projects → Survey → Drafting → Execution
                        </p>
                    </div>
                </div>
            </aside>

            {/* Custom scrollbar styles */}
            <style>{`
                .sidebar-scroll::-webkit-scrollbar {
                    width: 4px;
                }
                .sidebar-scroll::-webkit-scrollbar-track {
                    background: transparent;
                }
                .sidebar-scroll::-webkit-scrollbar-thumb {
                    background: rgba(5, 150, 105, 0.3);
                    border-radius: 9999px;
                }
                .sidebar-scroll::-webkit-scrollbar-thumb:hover {
                    background: rgba(5, 150, 105, 0.5);
                }
                .sidebar-scroll {
                    scrollbar-width: thin;
                    scrollbar-color: rgba(5, 150, 105, 0.3) transparent;
                }
            `}</style>
        </>
    );
}
