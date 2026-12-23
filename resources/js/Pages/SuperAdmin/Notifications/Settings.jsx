import React, { useMemo } from "react";
import { Head, router } from "@inertiajs/react";
import { route } from "ziggy-js";
import SuperAdminLayout from "../Layouts/AuthenticatedLayout";
import AdminLayout from "../../Admin/Layouts/AuthenticatedLayout";
import ProjectNotificationsTab from "../Construction/Projects/Components/ProjectNotificationsTab";
import {
    FaBell,
    FaBuilding,
    FaGlobe,
    FaInfoCircle,
    FaLock,
    FaProjectDiagram,
} from "react-icons/fa";

function resolveEndpointUrl(isAdminPath) {
    if (isAdminPath) {
        try {
            return route("admin.notifications.settings.index");
        } catch {
            return "/admin/notification-controls";
        }
    }

    try {
        return route("super.notifications.settings.index");
    } catch {
        return "/super/notification-controls";
    }
}

function resolveUpdateUrl(isAdminPath) {
    if (isAdminPath) {
        try {
            return route("admin.notifications.settings.update");
        } catch {
            return "/admin/notification-controls";
        }
    }

    try {
        return route("super.notifications.settings.update");
    } catch {
        return "/super/notification-controls";
    }
}

export default function NotificationSettings({
    notificationSettingsData = { sections: [], total_count: 0, enabled_count: 0, seeded_from_db: true },
    scopeType = "all_projects",
    selectedCompanyId = null,
    selectedProjectId = null,
    scopeLabel = "All Projects (SuperAdmin Default)",
    companies = [],
    projects = [],
    projectCount = 0,
    canManage = true,
    canManageAllProjects = true,
}) {
    const isAdminPath =
        typeof window !== "undefined" && Boolean(window.location?.pathname?.startsWith("/admin"));

    const Layout = isAdminPath ? AdminLayout : SuperAdminLayout;
    const indexUrl = useMemo(() => resolveEndpointUrl(isAdminPath), [isAdminPath]);
    const updateUrl = useMemo(() => resolveUpdateUrl(isAdminPath), [isAdminPath]);

    const selectedProject = useMemo(
        () => projects.find((p) => Number(p.id) === Number(selectedProjectId)) || null,
        [projects, selectedProjectId]
    );

    const selectedCompany = useMemo(
        () => companies.find((c) => Number(c.id) === Number(selectedCompanyId)) || null,
        [companies, selectedCompanyId]
    );

    const switchScope = (params) => {
        router.get(indexUrl, params, {
            preserveState: false,
            preserveScroll: true,
        });
    };

    const scopeDescription = useMemo(() => {
        if (scopeType === "project" && selectedProject) {
            return `Customizing notification triggers specifically for ${selectedProject.name}. Unchecked events will be muted only on this project.`;
        }
        if (scopeType === "company" && selectedCompany) {
            return `SuperAdmin/Company-wide controls for ${selectedCompany.name}. Changes apply immediately to all projects in this company (including newly created projects).`;
        }
        return `SuperAdmin master controls across all ${projectCount} accessible project(s) and future projects. Uncheck any notification and save to disable that action portal-wide.`;
    }, [scopeType, selectedProject, selectedCompany, projectCount]);

    const scopeTitle = useMemo(() => {
        if (scopeType === "project" && selectedProject) {
            return `Project Notification Controls — ${selectedProject.name}`;
        }
        if (scopeType === "company" && selectedCompany) {
            return `All Projects — ${selectedCompany.name}`;
        }
        return "SuperAdmin Notification Controls — All Projects";
    }, [scopeType, selectedProject, selectedCompany]);

    return (
        <Layout>
            <Head title="Notification Controls" />

            <div className="w-full space-y-5 py-4 sm:py-5">
                {/* Page Banner & Scope Selector */}
                <div className="rounded-2xl border border-slate-200/90 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex min-w-0 flex-1 items-start gap-3">
                            <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-emerald-600 text-white shadow-sm">
                                <FaBell size={18} />
                            </span>
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">
                                        Notification Management
                                    </h1>
                                    <span className="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/50 dark:text-emerald-300">
                                        {scopeLabel}
                                    </span>
                                </div>
                                <p className="mt-1 text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                                    Control all dynamic system, project, task, GPS, daily report, vehicle, and approval notifications from one place.
                                </p>
                            </div>
                        </div>

                        {!canManage && (
                            <span className="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/50 dark:text-amber-300">
                                <FaLock size={11} />
                                View Only (missing notification.manage permission)
                            </span>
                        )}
                    </div>

                    {/* Scope Switcher Bar */}
                    <div className="mt-4 flex flex-col gap-3 border-t border-slate-100 pt-4 xl:flex-row xl:items-center xl:justify-between dark:border-slate-800">
                        <div className="flex flex-wrap items-center gap-2.5">
                            {canManageAllProjects && (
                                <button
                                    type="button"
                                    onClick={() => switchScope({ scope: "all_projects" })}
                                    className={`inline-flex h-10 items-center gap-2 whitespace-nowrap rounded-xl px-3.5 text-xs sm:text-sm font-semibold transition ${
                                        scopeType === "all_projects"
                                            ? "bg-emerald-600 text-white shadow-sm"
                                            : "border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                    }`}
                                >
                                    <FaGlobe size={13} />
                                    All Projects ({projectCount})
                                </button>
                            )}

                            {canManageAllProjects && companies.length > 1 && (
                                <div className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 pl-3 pr-2 dark:border-slate-700 dark:bg-slate-800/80">
                                    <FaBuilding className="shrink-0 text-slate-400" size={12} />
                                    <select
                                        aria-label="Filter by Company"
                                        value={scopeType === "company" ? String(selectedCompanyId || "") : ""}
                                        onChange={(e) => {
                                            if (e.target.value) {
                                                switchScope({ scope: "company", company_id: e.target.value });
                                            }
                                        }}
                                        className="h-full border-0 bg-transparent py-0 pl-0 pr-7 text-xs sm:text-sm font-medium text-slate-700 focus:outline-none focus:ring-0 dark:text-slate-200"
                                    >
                                        <option value="">Select Specific Company...</option>
                                        {companies.map((c) => (
                                            <option key={c.id} value={c.id} className="text-slate-900">
                                                {c.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}

                            {projects.length > 0 && (
                                <div className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 pl-3 pr-2 dark:border-slate-700 dark:bg-slate-800/80">
                                    <FaProjectDiagram className="shrink-0 text-slate-400" size={12} />
                                    <select
                                        aria-label="Select Specific Project"
                                        value={scopeType === "project" ? String(selectedProjectId || "") : ""}
                                        onChange={(e) => {
                                            if (e.target.value) {
                                                switchScope({ scope: "project", project_id: e.target.value });
                                            } else if (canManageAllProjects) {
                                                switchScope({ scope: "all_projects" });
                                            }
                                        }}
                                        className="h-full border-0 bg-transparent py-0 pl-0 pr-7 text-xs sm:text-sm font-medium text-slate-700 focus:outline-none focus:ring-0 dark:text-slate-200"
                                    >
                                        <option value="">Override Single Project...</option>
                                        {projects.map((p) => (
                                            <option key={p.id} value={p.id} className="text-slate-900">
                                                {p.project_code ? `${p.project_code} — ` : ""}
                                                {p.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}
                        </div>

                        <div className="inline-flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                            <FaInfoCircle className="shrink-0 text-emerald-600 dark:text-emerald-400" size={12} />
                            <span>
                                {scopeType === "project"
                                    ? "Saving here overrides the SuperAdmin All-Projects setting for this project only."
                                    : "Saving All Projects updates every current & future project under your SuperAdmin workspace."}
                            </span>
                        </div>
                    </div>
                </div>

                {/* Dynamic Notification Event Checkboxes Matrix */}
                <ProjectNotificationsTab
                    key={`${scopeType}-${selectedCompanyId || "none"}-${selectedProjectId || "none"}`}
                    project={selectedProject}
                    notificationSettingsData={notificationSettingsData}
                    canManage={canManage}
                    saveUrl={updateUrl}
                    extraPayload={{
                        scope_type: scopeType,
                        company_id: selectedCompanyId,
                        project_id: selectedProjectId,
                    }}
                    reloadOnly={["notificationSettingsData"]}
                    scopeTitle={scopeTitle}
                    scopeDescription={scopeDescription}
                />
            </div>
        </Layout>
    );
}
