import React from "react";
import { Link, usePage } from "@inertiajs/react";
import SidebarBrandLogo from "@/Components/SidebarBrandLogo";
import { resolvePermissionState } from "@/lib/constructionPermissions";
import {
    FaTachometerAlt,
    FaProjectDiagram,
    FaCalendarCheck,
    FaTruck,
    FaCogs,
    FaHandshake,
    FaUserCircle,
    FaBell,
    FaHistory,
    FaUsers,
    FaShieldAlt,
    FaCity,
    FaRoute,
    FaGasPump,
    FaLayerGroup,
    FaTools,
    FaMoneyBillWave,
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
                label: "Project Dashboard",
                href: route("member.dashboard"),
                active: ["member.dashboard", "member.construction.dashboard"],
                icon: FaTachometerAlt,
                permissions: ["dashboard.view"],
            },
            {
                label: "Activity & Audit Logs",
                href: safeRoute("super.audit_logs.index", "/super/audit-logs"),
                active: ["super.audit_logs.*", "admin.audit_logs.*"],
                icon: FaHistory,
                permissions: ["audit_log.view", "audit_log.manage", "activity_log.view"],
            },
            {
                label: "Admin",
                href: safeRoute("super.super_admins.index", "/super/super-admins"),
                active: ["super.super_admins.*"],
                icon: FaUsers,
                permissions: ["super_admin.manage", "super_admin.view"],
            },
            {
                label: "Role Management",
                href: safeRoute("super.role.list", "/super/role/list"),
                active: ["super.role.*"],
                icon: FaShieldAlt,
                permissions: ["role.manage", "role.view", "role.assign_permissions", "role.create", "role.edit"],
            },
        ],
    },
    {
        section: "Foundation",
        items: [
            {
                label: "Employee Management",
                href: safeRoute("super.employees.list", "/super/employees/list"),
                active: ["super.employees.*"],
                icon: FaUsers,
                permissions: ["employee.manage", "employee.view"],
            },
            {
                label: "Client Registration",
                href: safeRoute("super.construction.clients.index", "/super/construction/clients"),
                active: ["super.construction.clients.*"],
                icon: FaCity,
                permissions: ["client.manage", "client.view"],
            },
        ],
    },
    {
        section: "Project Lifecycle",
        items: [
            {
                label: "Assigned Projects",
                href: route("member.construction.projects.index"),
                active: ["member.construction.projects.*"],
                icon: FaProjectDiagram,
                permissions: ["project.manage", "project.view"],
            },
            {
                label: "Attendance Logs",
                href: safeRoute("member.construction.attendance.index", "/member/construction/attendance"),
                active: ["member.construction.attendance.*"],
                icon: FaCalendarCheck,
                permissions: ["attendance.view", "attendance.review", "attendance.details", "attendance.manage", "attendance.mark"],
            },
        ],
    },
    {
        section: "Fleet & Equipment",
        items: [
            {
                label: "Vehicle Management",
                href: safeRoute("super.vehicles.list", "/super/vehicles/list"),
                active: ["super.vehicles.*"],
                icon: FaTruck,
                permissions: ["vehicle.manage", "vehicle.view"],
            },
            {
                label: "Vehicle Tracking",
                href: route("member.construction.vehicles.index"),
                active: ["member.construction.vehicles.*"],
                icon: FaRoute,
                permissions: ["vehicle_tracking.manage", "vehicle_tracking.view", "vehicle_assignment.manage"],
            },
            {
                label: "Fuel History Logs",
                href: safeRoute("super.construction.fuel.index", "/super/construction/fuel"),
                active: ["super.construction.fuel.*", "admin.construction.fuel.*"],
                icon: FaGasPump,
                permissions: ["fuel_entry.view", "fuel_entry.verify", "fuel_entry.details"],
            },
            {
                label: "Equipment Categories",
                href: safeRoute("super.equipment.categories.list", "/super/equipment-categories/list"),
                active: ["super.equipment.categories.*"],
                icon: FaLayerGroup,
                permissions: ["equipment_category.manage", "equipment_category.view"],
            },
            {
                label: "Equipment Management",
                href: safeRoute("super.equipment.list", "/super/equipment/list"),
                active: ["super.equipment.*"],
                exclude: ["super.equipment.categories.*"],
                icon: FaTools,
                permissions: ["equipment.manage", "equipment.view"],
            },
            {
                label: "Equipment Tracking",
                href: route("member.construction.equipment.index"),
                active: ["member.construction.equipment.*"],
                icon: FaCogs,
                permissions: ["equipment_tracking.manage", "equipment_tracking.view", "equipment_allocation.manage", "equipment_usage.manage"],
            },
        ],
    },
    {
        section: "Finance & Closure",
        items: [
            {
                label: "Accounts & Billing",
                href: safeRoute("super.construction.billing.index", "/super/construction/billing"),
                active: ["super.construction.billing.*", "admin.construction.billing.*"],
                icon: FaMoneyBillWave,
                permissions: ["billing.manage", "billing.view", "billing_invoice.manage", "billing_payment.manage"],
            },
            {
                label: "Handover & Closure",
                href: route("member.construction.handover.index"),
                active: ["member.construction.handover.*"],
                icon: FaHandshake,
                permissions: ["handover.manage", "handover.view", "project_closure.manage"],
            },
        ],
    },
    {
        section: "Account",
        items: [
            {
                label: "Notification Centre",
                href: route("member.notifications.index"),
                active: ["member.notifications.*"],
                icon: FaBell,
                permissions: ["notification.manage", "notification.view"],
            },
            {
                label: "My Profile",
                href: route("member.profile"),
                active: ["member.profile"],
                icon: FaUserCircle,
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
    survey_in_progress: "Survey In Progress",
    survey_submitted: "Survey Submitted",
    survey_approved: "Survey Approved",
    drafting_in_progress: "Drafting In Progress",
    ready_for_construction: "Ready For Submission",
    execution_planned: "Execution Planned",
    construction_in_progress: "In Progress",
    handover: "Handover",
    completed: "Completed",
    closed: "Closed",
};

const statusColors = {
    draft: "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300",
    active: "bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300",
    completed: "bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300",
    on_hold: "bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300",
    cancelled: "bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300",
};

function resolveWorkspaceMeta(activeRoleSlug, activeRoleName) {
    const slug = String(activeRoleSlug || "").toLowerCase();
    if (["surveyor", "survey_man", "survey-man", "survey_person", "surveyman"].includes(slug)) {
        return {
            title: "Survey Man Workspace",
            description: "Assigned survey sites, field measurements, DPR and project execution.",
            footerEyebrow: "Survey Operations",
            footerTitle: "Field Survey & Site Execution",
            footerFlow: "Projects → Survey → Execution → Handover",
        };
    }
    if (["draft_person", "draft_man", "draftsman", "drafter", "draftperson"].includes(slug)) {
        return {
            title: "Draft Man Workspace",
            description: "Assigned drafting projects, CAD drawings and revision reviews.",
            footerEyebrow: "Drafting Desk",
            footerTitle: "CAD & Drawing Workflow",
            footerFlow: "Survey → Drafting → Approval → Execution",
        };
    }
    if (["vehicle_driver", "driver", "car_driver", "truck_driver"].includes(slug)) {
        return {
            title: "Driver Workspace",
            description: "Assigned vehicles, trip routes, GPS logs and site fleet duty.",
            footerEyebrow: "Fleet Operations",
            footerTitle: "Vehicle & Route Tracking",
            footerFlow: "Assign → Trip Start → GPS Logs → Complete",
        };
    }
    return {
        title: activeRoleName ? `${activeRoleName} Workspace` : "Site Member Workspace",
        description: "Assigned construction tasks, DPR, attendance and field execution.",
        footerEyebrow: "Field Duty",
        footerTitle: "Execution & Daily Progress",
        footerFlow: "Projects → Execution → Equipment → Handover",
    };
}

export default function Sidebar({ isOpen, onClose }) {
    const page = usePage();
    const { auth, user, hasPerm } = resolvePermissionState(page.props, { variant: "member" });
    const companyName = auth?.company_name || user?.company_name;
    const activeRole = page.props?.active_role || auth?.active_role;
    const activeRoleSlug = typeof activeRole === "string" ? activeRole : activeRole?.slug;
    const activeRoleName = typeof activeRole === "string" ? activeRole.replace(/_/g, " ") : activeRole?.name;
    const currentProject = page.props?.active_project || page.props?.current_project;
    const workspace = resolveWorkspaceMeta(activeRoleSlug, activeRoleName);

    const visibleGroups = navigation
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => hasPerm(item.permissions)),
        }))
        .filter((group) => group.items.length > 0);

    return (
        <>
            {/* Backdrop overlay - closes sidebar when clicking outside on mobile */}
            {isOpen && (
                <div
                    className="fixed inset-0 z-30 bg-black/40 backdrop-blur-sm xl:hidden"
                    onClick={onClose}
                />
            )}

            <aside
                className={`fixed left-0 top-0 z-40 flex h-screen w-[288px] flex-col bg-white text-slate-900 shadow-md transition-transform duration-300 ease-in-out dark:bg-slate-950 dark:text-white ${isOpen ? "translate-x-0" : "-translate-x-full"
                    }`}
            >
                <SidebarBrandLogo onClose={onClose} />

                <div className="shrink-0 border-b border-gray-200 px-4 py-3 dark:border-emerald-500/20">
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-[10px] font-semibold uppercase tracking-[0.2em] text-emerald-600 dark:text-emerald-400 truncate">
                            {workspace.title}
                        </p>
                        {companyName ? (
                            <span
                                className="max-w-[100px] truncate rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300"
                                title={companyName}
                            >
                                {companyName}
                            </span>
                        ) : null}
                    </div>
                    <p className="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                        {workspace.description}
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
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-semibold text-slate-900 dark:text-white">{user.name}</p>
                                {user.email ? (
                                    <p className="truncate text-[11px] text-slate-500 dark:text-slate-400">{user.email}</p>
                                ) : null}
                            </div>
                        </div>
                    ) : null}
                </div>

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
                                {currentProject.project_code ? (
                                    <span className="rounded-full bg-white px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-900 dark:text-slate-300">
                                        {currentProject.project_code}
                                    </span>
                                ) : null}
                                {currentProject.current_stage ? (
                                    <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                        {stageLabels[currentProject.current_stage] || currentProject.current_stage}
                                    </span>
                                ) : null}
                                {currentProject.status ? (
                                    <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${statusColors[currentProject.status] || statusColors.draft}`}>
                                        {currentProject.status}
                                    </span>
                                ) : null}
                            </div>
                        </div>
                    </div>
                )}

                <nav className="flex-1 overflow-y-auto overflow-x-hidden px-[10px] py-[12px] sidebar-scroll">
                    {visibleGroups.map((group) => (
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
                                    return (
                                        <Link
                                            key={item.label}
                                            href={item.href}
                                            className={`flex items-center gap-3 rounded-xl px-[12px] py-[11px] text-[14px] font-medium transition-all duration-200 ${isActive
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

                <div className="shrink-0 mt-auto px-4 pt-2 pb-5">
                    <div className="rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 p-4 text-white shadow-md">
                        <p className="text-[10px] uppercase tracking-wider opacity-80">{workspace.footerEyebrow}</p>
                        <p className="mt-1 text-sm font-semibold">{workspace.footerTitle}</p>
                        <p className="mt-2 text-[11px] opacity-80 leading-relaxed">
                            {workspace.footerFlow}
                        </p>
                    </div>
                </div>
            </aside>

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
