import React from "react";
import { Link, usePage } from "@inertiajs/react";
import SidebarBrandLogo from "@/Components/SidebarBrandLogo";
import {
    FaTachometerAlt,
    FaProjectDiagram,
    FaHardHat,
    FaTruck,
    FaCogs,
    FaHandshake,
    FaUserCircle,
    FaBell,
} from "react-icons/fa";

const navigation = [
    {
        label: "Project Dashboard",
        href: route("member.dashboard"),
        active: ["member.dashboard", "member.construction.dashboard"],
        icon: FaTachometerAlt,
        permissions: ["dashboard.view"],
    },
    {
        label: "Assigned Projects",
        href: route("member.construction.projects.index"),
        active: ["member.construction.projects.*"],
        icon: FaProjectDiagram,
        permissions: ["project.manage", "project.view"],
    },
    {
        label: "Site Execution",
        href: route("member.construction.execution.index"),
        active: ["member.construction.execution.*"],
        icon: FaHardHat,
        permissions: ["execution_task.manage", "execution.task.view", "execution.manage", "execution.view", "dpr.manage", "dpr.view", "attendance.manage"],
    },
    {
        label: "Vehicle Tracking",
        href: route("member.construction.vehicles.index"),
        active: ["member.construction.vehicles.*"],
        icon: FaTruck,
        permissions: ["vehicle_tracking.manage", "vehicle_tracking.view", "vehicle.manage", "vehicle.view"],
    },
    {
        label: "Equipment Tracking",
        href: route("member.construction.equipment.index"),
        active: ["member.construction.equipment.*"],
        icon: FaCogs,
        permissions: ["equipment_tracking.manage", "equipment_tracking.view", "equipment_allocation.manage", "equipment_allocation.view", "equipment_usage.manage", "equipment.manage", "equipment.view"],
    },
    {
        label: "Handover & Closure",
        href: route("member.construction.handover.index"),
        active: ["member.construction.handover.*"],
        icon: FaHandshake,
        permissions: ["handover.manage", "handover.view", "project_closure.manage"],
    },
    {
        label: "Notification Centre",
        href: route("member.notifications.index"),
        active: ["member.notifications.*"],
        icon: FaBell,
    },
    {
        label: "My Profile",
        href: route("member.profile"),
        active: ["member.profile"],
        icon: FaUserCircle,
    },
];

export default function Sidebar({ isOpen, onClose }) {
    const page = usePage();
    const auth = page.props?.auth;
    const user = auth?.user;
    const guard = auth?.guard;
    const isSuperAdmin = guard === 'superadmin' || user?.slug === 'super-admin' || user?.is_super_admin;
    const userPermissions = auth?.permissions || auth?.construction_permissions || page.props?.permissions || [];

    const hasPerm = (itemPerms) => {
        if (isSuperAdmin) return true;
        if (!itemPerms || itemPerms.length === 0) return true;

        return itemPerms.some((permSlug) => {
            if (userPermissions.includes(permSlug)) return true;
            const prefix = permSlug.split('.')[0];
            return userPermissions.some((p) => typeof p === 'string' && (p === permSlug || p.startsWith(prefix + '.')));
        });
    };

    const visibleItems = navigation.filter((item) => hasPerm(item.permissions));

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
            className={`fixed left-0 top-0 z-40 flex h-screen w-[288px] flex-col bg-white text-slate-900 shadow-md transition-transform duration-300 ease-in-out dark:bg-slate-950 dark:text-white ${
                isOpen ? "translate-x-0" : "-translate-x-full"
            }`}
        >
            <SidebarBrandLogo onClose={onClose} />

            <div className="shrink-0 border-b border-gray-200 px-4 py-3 dark:border-emerald-500/20">
                <p className="text-[10px] font-semibold uppercase tracking-[0.22em] text-emerald-600 dark:text-emerald-400">
                    Site Member Workspace
                </p>
                <p className="mt-1.5 text-sm text-slate-600 dark:text-slate-300">
                    Assigned construction tasks, DPR, attendance and field execution.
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
                            <p className="truncate text-sm font-semibold text-slate-900 dark:text-white">{user.name}</p>
                            {user.email ? (
                                <p className="truncate text-[11px] text-slate-500 dark:text-slate-400">{user.email}</p>
                            ) : null}
                        </div>
                    </div>
                ) : null}
            </div>

            <nav className="flex-1 overflow-y-auto overflow-x-hidden px-[10px] py-[12px] space-y-1 sidebar-scroll">
                {visibleItems.map((item) => {
                    const isActive = item.active.some((pattern) => route().current(pattern));
                    const Icon = item.icon;
                    return (
                        <Link
                            key={item.label}
                            href={item.href}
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
            </nav>

            <div className="shrink-0 mt-auto px-4 pt-2 pb-5">
                <div className="rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 p-4 text-white shadow-md">
                    <p className="text-[10px] uppercase tracking-wider opacity-80">Field Duty</p>
                    <p className="mt-1 text-sm font-semibold">Execution &amp; Daily Progress</p>
                    <p className="mt-2 text-[11px] opacity-80 leading-relaxed">
                        Projects → Execution → Equipment → Handover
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
    </>);
}
