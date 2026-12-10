import { useRef } from "react";
import { Link, usePage } from "@inertiajs/react";
import { useDashboardEntranceGsap } from "@/lib/useDashboardEntranceGsap";
import ConstructionShell from "@/Pages/Construction/Components/ConstructionShell";
import EmptyState from "@/Pages/Construction/Components/EmptyState";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import StatCard from "@/Pages/Construction/Components/StatCard";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import PendingCadApprovalAlertBanner from "@/Pages/Construction/Components/PendingCadApprovalAlertBanner";
import { openNewProjectModal } from "@/Pages/Construction/Components/NewProjectModal";
import { FaPlus } from "react-icons/fa";

export default function ProjectsIndex({ projects }) {
    const { props } = usePage();
    const auth = props?.auth;
    const activeRole = auth?.active_role;
    const activeRoleSlug = String(activeRole?.slug || activeRole || "").toLowerCase();
    const isProjectAdmin = activeRoleSlug === "project_admin";
    const isSuperAdmin =
        auth?.guard === "superadmin" ||
        auth?.user?.email === "superadmin@gmail.com" ||
        Boolean(auth?.user?.is_super_admin) ||
        auth?.user?.slug === "super-admin" ||
        auth?.user?.slug === "super_admin";
    const userPermissions = auth?.permissions || auth?.construction_permissions || props?.permissions || [];
    const canCreateProject =
        isSuperAdmin ||
        isProjectAdmin ||
        userPermissions.includes("project.create") ||
        userPermissions.includes("*");
    const pendingCadApprovals = Array.isArray(props?.pending_assigned_cad_approvals)
        ? props.pending_assigned_cad_approvals
        : [];
    const pendingProjectIds = new Set(pendingCadApprovals.map((item) => Number(item.project_id)));
    const pageRootRef = useRef(null);
    useDashboardEntranceGsap(pageRootRef, [projects?.length]);

    return (
        <ConstructionShell title="My Projects" description="Assigned projects with their current Phase 1 and Phase 2 workflow status." variant="admin">
            <div ref={pageRootRef} className="space-y-6">
            <PendingCadApprovalAlertBanner
                approvals={pendingCadApprovals}
                className="cad-action-blink-border"
            />
            {canCreateProject && (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-base font-semibold text-slate-900 dark:text-white">Create Project</h2>
                        <p className="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                            Register a new construction project directly from the Admin workspace.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={openNewProjectModal}
                        className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:from-emerald-500 hover:to-teal-500"
                    >
                        <FaPlus size={13} />
                        New Project
                    </button>
                </div>
            )}
            <div className="erp-stagger-item grid grid-cols-1 items-stretch gap-3.5 md:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Assigned Projects" value={projects.length} color="emerald" />
                <StatCard label="Budget Approved" value={projects.filter((project) => project.current_stage === "budget_approved").length} color="teal" />
                <StatCard label="Survey In Flow" value={projects.filter((project) => ["survey_planned", "survey_in_progress"].includes(project.current_stage)).length} color="sky" />
                <StatCard label="Drafting / Approval" value={projects.filter((project) => ["drafting_in_progress", "drawing_approval_pending"].includes(project.current_stage)).length} color="amber" />
            </div>

            <SectionCard title="Assigned Project Register" description="Open a project to see budgets, team, survey, drafting, and approval details." className="erp-stagger-item">
                {projects.length ? (
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-left text-sm">
                            <thead className="text-slate-500">
                                <tr>
                                    <th className="pb-3">Project</th>
                                    <th className="pb-3">Company</th>
                                    <th className="pb-3">Client</th>
                                    <th className="pb-3">Stage</th>
                                    <th className="pb-3">Action</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {projects.map((project) => {
                                    const hasPendingCadAction = pendingProjectIds.has(Number(project.id));
                                    return (
                                    <tr
                                        key={project.id}
                                        className={hasPendingCadAction ? "cad-action-blink-border bg-rose-50/60 dark:bg-rose-950/25" : ""}
                                    >
                                        <td className="py-3 px-2">
                                            <div className="font-medium text-slate-900 dark:text-white">{project.name}</div>
                                            <div className="text-xs text-slate-500">{project.project_code}</div>
                                            {hasPendingCadAction && (
                                                <span className="mt-1 inline-flex items-center rounded-full bg-rose-600 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">
                                                    Action Needed: CAD Approval
                                                </span>
                                            )}
                                        </td>
                                        <td className="py-3 text-slate-600 dark:text-slate-300">{project.company?.name || "-"}</td>
                                        <td className="py-3 text-slate-600 dark:text-slate-300">{project.client?.name || "-"}</td>
                                        <td className="py-3"><StatusBadge value={project.current_stage} /></td>
                                        <td className="py-3">
                                            <Link href={route("admin.construction.projects.show", project.id)} className="text-sm font-medium text-emerald-600 hover:text-emerald-700 dark:text-emerald-400">Open workflow</Link>
                                        </td>
                                    </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <EmptyState title="No assigned projects." description="Project assignments will appear here once Phase 1 team assignment is done." />
                )}
            </SectionCard>
            </div>
        </ConstructionShell>
    );
}
