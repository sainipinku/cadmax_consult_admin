import { useRef } from "react";
import { Link, usePage } from "@inertiajs/react";
import { useDashboardEntranceGsap } from "@/lib/useDashboardEntranceGsap";
import ConstructionShell from "@/Pages/Construction/Components/ConstructionShell";
import EmptyState from "@/Pages/Construction/Components/EmptyState";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import StatCard from "@/Pages/Construction/Components/StatCard";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import PendingCadApprovalAlertBanner from "@/Pages/Construction/Components/PendingCadApprovalAlertBanner";
import { READY_FOR_SUBMISSION_LABEL } from "@/lib/constructionStatus";
import { resolvePermissionState } from "@/lib/constructionPermissions";

export default function Dashboard({ stats, projects }) {
    const { props } = usePage();
    const { hasPerm } = resolvePermissionState(props, { variant: "admin" });
    const canViewProjects = hasPerm(["project.view", "project.manage"]);
    const canViewSurvey = hasPerm(["survey.view", "survey.manage", "survey_plan.manage", "survey_submission.review"]);
    const canViewDrafting = hasPerm(["drafting.view", "drafting.manage", "drawing_approval.view", "drawing_approval.manage", "drawing_approval.approve"]);
    const canViewExecution = hasPerm(["execution.view", "execution.manage", "execution_task.manage", "execution.task.view", "dpr.view", "dpr.manage"]);
    const canViewAttendance = hasPerm(["attendance.view", "attendance.review", "attendance.details", "attendance.manage", "attendance.mark"]);
    const pendingCadApprovals = Array.isArray(props?.pending_assigned_cad_approvals)
        ? props.pending_assigned_cad_approvals
        : [];
    const pendingProjectIds = new Set(pendingCadApprovals.map((item) => Number(item.project_id)));
    const pageRootRef = useRef(null);
    useDashboardEntranceGsap(pageRootRef, [projects?.length]);

    return (
        <ConstructionShell
            title="Assigned Project Dashboard"
            description="Admin view focused only on assigned construction projects and their lifecycle from survey through execution."
            variant="admin"
        >
            <div ref={pageRootRef} className="space-y-6">
            {canViewDrafting && (
                <PendingCadApprovalAlertBanner
                    approvals={pendingCadApprovals}
                    className="cad-action-blink-border"
                />
            )}
            <div className="erp-stagger-item grid grid-cols-1 items-stretch gap-3.5 md:grid-cols-2 xl:grid-cols-4">
                {canViewProjects && (
                    <StatCard label="Assigned Projects" value={stats.assignedProjects} color="emerald" />
                )}
                {canViewSurvey && (
                    <>
                        <StatCard label="Survey Workflow" value={stats.surveyPlans} color="teal" />
                        <StatCard label="Survey Upload Review" value={stats.surveyApprovalsPending} color="amber" />
                    </>
                )}
                {canViewDrafting && (
                    <>
                        <StatCard label="Drawing Approval Queue" value={stats.draftingQueue} color="sky" />
                        <StatCard label={READY_FOR_SUBMISSION_LABEL} value={stats.readyForConstruction} color="emerald" />
                    </>
                )}
                {canViewExecution && (
                    <>
                        <StatCard label="Execution Tasks" value={stats.executionTasks} color="teal" />
                        <StatCard label="DPR Review" value={stats.dprPending} color="amber" />
                    </>
                )}
                {canViewAttendance && (
                    <StatCard label="Attendance Review" value={stats.attendancePending} color="emerald" />
                )}
            </div>

            <div className="erp-stagger-item grid gap-6 xl:grid-cols-[1fr,1.2fr]">
                {(canViewProjects || canViewSurvey || canViewDrafting) && (
                    <SectionCard
                        title="Assigned Flow"
                        description="Only project-linked actions relevant to admin execution are kept here."
                        actions={
                            canViewProjects ? (
                                <Link
                                    href={route("admin.construction.projects.index")}
                                    className="rounded-full bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-500"
                                >
                                    Open Assigned Projects
                                </Link>
                            ) : null
                        }
                    >
                        <div className="space-y-4">
                            {canViewProjects && (
                                <Row
                                    label="Project Creation to Budget Approval"
                                    value={stats.assignedProjects}
                                    note="Projects already assigned to you for downstream work."
                                    badge="active"
                                />
                            )}
                            {canViewSurvey && (
                                <Row
                                    label="Survey Planning to Survey Upload"
                                    value={stats.surveyApprovalsPending}
                                    note="Pending survey review and upload decisions."
                                    badge="submitted"
                                />
                            )}
                            {canViewDrafting && (
                                <Row
                                    label="Drafting to Drawing Approval"
                                    value={stats.draftingQueue}
                                    note="Drawing work and approvals still in flight."
                                    badge="drafting_in_progress"
                                />
                            )}
                        </div>
                    </SectionCard>
                )}

                {canViewProjects && (
                    <SectionCard title="Assigned Projects" description="Direct access to the projects currently under your supervision.">
                    {projects.length ? (
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-2">
                            {projects.map((project) => {
                                const hasPendingCadAction = pendingProjectIds.has(Number(project.id));
                                return (
                                    <Link
                                        key={project.id}
                                        href={route("admin.construction.projects.show", project.id)}
                                        className={`rounded-2xl border p-5 transition hover:border-emerald-300 dark:border-slate-800 ${hasPendingCadAction
                                                ? "cad-action-blink-border bg-rose-50/40 dark:bg-rose-950/20"
                                                : "border-slate-200"
                                            }`}
                                    >
                                        <div className="flex items-center justify-between gap-3">
                                            <p className="font-semibold text-slate-900 dark:text-white">
                                                {project.name}
                                            </p>
                                            <StatusBadge value={project.current_stage} />
                                        </div>
                                        {hasPendingCadAction && (
                                            <span className="mt-2 inline-flex items-center rounded-full bg-rose-600 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">
                                                Action Needed: CAD Approval
                                            </span>
                                        )}
                                        <p className="mt-2 text-sm text-slate-500">
                                            {project.project_code}
                                        </p>
                                        <p className="mt-3 text-sm text-slate-600 dark:text-slate-300">
                                            {project.client?.name || "-"}
                                        </p>
                                        <p className="mt-1 text-sm text-slate-500">
                                            Budget:{" "}
                                            {project.latest_budget?.approved_amount ||
                                                project.latest_budget?.estimated_amount ||
                                                "-"}
                                        </p>
                                    </Link>
                                );
                            })}
                        </div>
                    ) : (
                        <EmptyState
                            title="No assigned projects."
                            description="Once project team assignment is complete, your construction work will appear here."
                        />
                    )}
                </SectionCard>
                )}
            </div>
            </div>
        </ConstructionShell>
    );
}

function Row({ label, value, note, badge }) {
    return (
        <div className="rounded-2xl bg-slate-50 p-4 dark:bg-slate-900">
            <div className="flex items-center justify-between gap-3">
                <div>
                    <p className="font-medium text-slate-900 dark:text-white">{label}</p>
                    <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        {note}
                    </p>
                </div>
                <div className="flex items-center gap-3">
                    <p className="text-2xl font-semibold text-slate-900 dark:text-white">
                        {value}
                    </p>
                    <StatusBadge value={badge} />
                </div>
            </div>
        </div>
    );
}
