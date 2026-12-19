import { useEffect, useMemo, useRef } from "react";
import gsap from "gsap";
import { Link, usePage } from "@inertiajs/react";
import AssignedTeamCard, {
    computeMemberAttendanceStats,
    MemberAttendanceBar,
    TeamMemberAvatar,
} from "@/Pages/Construction/Components/AssignedTeamCard";
import ConstructionShell from "@/Pages/Construction/Components/ConstructionShell";
import DynamicChecklistManager from "@/Pages/Construction/Components/DynamicChecklistManager";
import ExecutionTasksPanel from "@/Pages/Construction/Components/ExecutionTasksPanel";
import ProjectActivityLog from "@/Pages/Construction/Components/ProjectActivityLog";
import ScopeAndSurveyQueueSection from "@/Pages/Construction/Components/ScopeAndSurveyQueueSection";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import StatCard from "@/Pages/Construction/Components/StatCard";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import WorkflowTracker from "@/Pages/Construction/Components/WorkflowTracker";
import { resolvePermissionState } from "@/lib/constructionPermissions";
import { mergeProjectExecutionTasks } from "@/lib/taskMerge";
import { FaArrowLeft, FaHardHat } from "react-icons/fa";

const prefersReducedMotion = () =>
    typeof window !== "undefined" &&
    typeof window.matchMedia === "function" &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches;

function SnapshotRow({ label, value, badge = null }) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-950">
            <div className="flex items-center justify-between gap-3">
                <div>
                    <p className="text-sm font-medium text-slate-900 dark:text-white">{label}</p>
                    <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        {value === 0 ? 0 : value || "Not available yet"}
                    </p>
                </div>
                {badge ? <StatusBadge value={badge} /> : null}
            </div>
        </div>
    );
}

export default function ProjectShow({
    project,
    activityLog = [],
    roles = [],
    workflowSummary = null,
    companyApprovalAdmins = [],
    canAssignApprovalAdmin = false,
}) {
    const pageProps = usePage().props;
    const {
        hasPerm,
        isSuperAdmin,
        isAdminUser,
        isRestrictedRole,
        activeRoleSlug,
    } = resolvePermissionState(pageProps, { variant: "member" });

    const showRestrictedAdminSections = (isSuperAdmin || isAdminUser) && !isRestrictedRole;
    const mergedTasks = useMemo(() => mergeProjectExecutionTasks(project), [project]);
    const totalTasksCount = workflowSummary?.task_counts?.total ?? mergedTasks.length;

    const checklistCounts = workflowSummary?.checklist_counts ?? { total: 0, completed: 0 };
    const checklistCompletion =
        checklistCounts.total > 0 ? Math.round((checklistCounts.completed / checklistCounts.total) * 100) : 0;

    const metricsGridRef = useRef(null);

    useEffect(() => {
        if (!metricsGridRef.current || prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            const cards = metricsGridRef.current.querySelectorAll(".stat-card-item");
            if (cards.length > 0) {
                gsap.fromTo(
                    cards,
                    { opacity: 0, y: 12, scale: 0.96 },
                    {
                        opacity: 1,
                        y: 0,
                        scale: 1,
                        duration: 0.34,
                        stagger: 0.03,
                        ease: "power2.out",
                        clearProps: "transform,opacity",
                    }
                );
            }
        }, metricsGridRef);
        return () => ctx.revert();
    }, [project?.id]);

    const canAccessExecution = hasPerm([
        "execution_task.manage",
        "execution.task.view",
        "execution.manage",
        "execution.view",
        "dpr.manage",
        "attendance.manage",
    ]);
    const canViewTasks = hasPerm([
        "execution.task.view",
        "execution_task.manage",
        "survey.view",
        "survey_plan.manage",
        "drafting.manage",
    ]);
    const canManageChecklists = hasPerm([
        "execution.create",
        "execution.edit",
        "checklist.manage",
        "checklist.create",
        "checklist.edit",
    ]);
    const showDynamicChecklistManager = showRestrictedAdminSections
        ? (isSuperAdmin || canManageChecklists || hasPerm(["execution_task.manage", "execution.manage"]))
        : canManageChecklists;
    const canEditScopeOfWork = !isRestrictedRole && showRestrictedAdminSections && hasPerm(["project.edit", "project.manage"]);

    const assignedCadAdminName = useMemo(() => {
        const direct = project?.drawing_approvals || project?.drawingApprovals || [];
        const jobApprovals = (project?.drafting_jobs || project?.draftingJobs || []).flatMap(
            (job) => (job?.drawing_revisions || job?.drawingRevisions || []).flatMap((rev) => rev?.approvals || [])
        );
        const pending = [...direct, ...jobApprovals]
            .reverse()
            .find((a) => String(a?.decision || "").toLowerCase() === "pending" && a?.assigned_to?.name);
        return pending?.assigned_to?.name || null;
    }, [project]);

    const teamCoverageSummary = useMemo(() => {
        const list = Array.isArray(project?.team_members) ? project.team_members : [];
        const activeMembers = list.filter((tm) => String(tm.status || "active").toLowerCase() === "active");
        const primaryMember = activeMembers.find((tm) => tm.is_primary) || list.find((tm) => tm.is_primary);
        const roleLabels = activeMembers.map((tm) => `${tm.role?.slug || ""} ${tm.role?.name || ""}`.toLowerCase());
        const checks = [
            { label: "Project Admin", covered: roleLabels.some((r) => /admin|manager/.test(r)) },
            { label: "Field Surveyor", covered: roleLabels.some((r) => /survey/.test(r)) },
            { label: "Draft Person", covered: roleLabels.some((r) => /draft|cad/.test(r)) },
        ];
        return {
            total: list.length,
            active: activeMembers.length,
            primaryName: primaryMember?.member?.name || null,
            checks,
        };
    }, [project?.team_members]);

    const roleCoverageBanner = (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/80 px-3.5 py-2.5 text-xs dark:border-slate-800 dark:bg-slate-900/70">
            <div className="flex flex-wrap items-center gap-2">
                <span className="text-[11px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">
                    Project Role Coverage
                </span>
                <span className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                    {teamCoverageSummary.active} Active • {teamCoverageSummary.total} Total
                    {teamCoverageSummary.primaryName ? ` • Primary: ${teamCoverageSummary.primaryName}` : ""}
                </span>
            </div>
            <div className="flex flex-wrap gap-2">
                {teamCoverageSummary.checks.map((item) => (
                    <span
                        key={item.label}
                        className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${
                            item.covered
                                ? "border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/35 dark:text-emerald-300"
                                : "border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800/60 dark:bg-amber-950/35 dark:text-amber-300"
                        }`}
                    >
                        <span>{item.covered ? "✓" : "•"}</span>
                        <span>{item.label}</span>
                    </span>
                ))}
            </div>
        </div>
    );

    const metrics = {
        teamMembers: project.team_members?.length || 0,
        surveyPlans: project.survey_plans?.length || 0,
        submissions: project.survey_submissions?.length || 0,
        draftingJobs: project.drafting_jobs?.length || 0,
        approvals: project.drawing_approvals?.length || 0,
        executionTasks: totalTasksCount,
        dailyProgressReports: project.daily_progress_reports?.length || 0,
        attendanceRecords: project.attendance_records?.length || 0,
        materialStocks: project.material_stocks?.length || 0,
    };

    const roleQuery = activeRoleSlug ? { role: activeRoleSlug } : {};

    return (
        <ConstructionShell
            title={project.name}
            description={`${project.project_code} • ${project.company?.name || "-"}`}
            variant="member"
        >
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge value={project.status} />
                    <StatusBadge value={project.current_stage} />
                    <StatusBadge value={project.priority} />
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href={route("member.construction.projects.index", roleQuery)}
                        className="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-[13px] font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        <FaArrowLeft size={12} className="text-emerald-600 dark:text-emerald-400" />
                        Assigned Projects
                    </Link>
                    {canAccessExecution && (
                        <Link
                            href={route("member.construction.execution.index", roleQuery)}
                            className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2 text-[13px] font-medium text-white shadow-sm transition hover:from-emerald-500 hover:to-teal-500"
                        >
                            <FaHardHat size={13} />
                            Site Execution
                        </Link>
                    )}
                </div>
            </div>

            <WorkflowTracker
                currentStage={project.current_stage}
                isLocked={project.is_locked}
                assignedAdminName={assignedCadAdminName}
            />

            <div ref={metricsGridRef} className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-5 items-stretch">
                <StatCard compact label="Team Members" value={metrics.teamMembers} />
                <StatCard compact label="Survey Plans" value={metrics.surveyPlans} />
                <StatCard compact label="Survey Submissions" value={metrics.submissions} />
                <StatCard compact label="Drafting Jobs" value={metrics.draftingJobs} />
                <StatCard compact label="Approvals" value={metrics.approvals} />
                <StatCard compact label="Execution Tasks" value={metrics.executionTasks} />
                <StatCard compact label="Daily Progress" value={metrics.dailyProgressReports} />
                <StatCard compact label="Attendance" value={metrics.attendanceRecords} />
                <StatCard compact label="Material Stock" value={metrics.materialStocks} />
            </div>

            <ScopeAndSurveyQueueSection
                project={project}
                canEditScope={canEditScopeOfWork}
                scopeUpdateRouteName="member.construction.projects.scope-of-work.update"
                activeRoleSlug={activeRoleSlug}
            />

            <AssignedTeamCard
                title="Assigned Team"
                description="Current team and role coverage for this project."
                emptyTitle="No team assigned yet."
                emptyDescription="Team members assigned to this project will appear here."
                teamMembers={project.team_members}
                projectCode={project.project_code}
                projectName={project.name}
                maxInline={6}
                gridClassName="grid gap-4 md:grid-cols-2 xl:grid-cols-3 items-stretch"
                modalGridClassName="grid gap-4 md:grid-cols-2 items-stretch"
                headerSummary={roleCoverageBanner}
                renderMember={(teamMember, _idx, { inModal }) => {
                    const attendanceStats = computeMemberAttendanceStats(teamMember.member_id, project);
                    const memberName = teamMember.member?.name || "Unknown member";
                    return (
                        <div
                            key={`${inModal ? "modal" : "inline"}-${teamMember.id}`}
                            className="flex h-full flex-col justify-between rounded-2xl border border-slate-200/80 bg-slate-50/90 p-4 shadow-2xs transition hover:border-emerald-200/80 hover:bg-white dark:border-slate-800 dark:bg-slate-900 dark:hover:border-emerald-500/30"
                        >
                            <div>
                                <div className="flex items-start justify-between gap-3">
                                    <div className="flex min-w-0 items-start gap-3">
                                        <TeamMemberAvatar name={memberName} isPrimary={Boolean(teamMember.is_primary)} size="sm" />
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-slate-900 dark:text-white" title={memberName}>
                                                {memberName}
                                            </p>
                                            <p className="truncate text-xs font-medium text-emerald-600 dark:text-emerald-400">
                                                {teamMember.role?.name || "No role assigned"}
                                            </p>
                                        </div>
                                    </div>
                                    <StatusBadge value={teamMember.status} />
                                </div>
                                {teamMember.assignment_scope ? (
                                    <p className="mt-2 truncate text-[11px] text-slate-500 dark:text-slate-400">
                                        {teamMember.assignment_scope}
                                    </p>
                                ) : null}
                            </div>
                            <MemberAttendanceBar stats={attendanceStats} />
                        </div>
                    );
                }}
            />

            {(canViewTasks || mergedTasks.length > 0) && (
                <ExecutionTasksPanel
                    project={project}
                    roles={roles}
                    workflowSummary={workflowSummary}
                    companyApprovalAdmins={companyApprovalAdmins}
                    canAssignApprovalAdmin={canAssignApprovalAdmin}
                    variant="member"
                />
            )}

            {showDynamicChecklistManager && (
                <div id="project-checklist-workspace" className="scroll-mt-28">
                    <DynamicChecklistManager
                        project={project}
                        namespace="member"
                        variant="project-show"
                        enableDeltaPoll
                        canManage={canManageChecklists}
                        initialCounts={{
                            total: checklistCounts.total,
                            completed: checklistCounts.completed,
                            completion: checklistCompletion,
                        }}
                    />
                </div>
            )}

            <div className="grid gap-6 xl:grid-cols-2">
                <SectionCard title="Daily Progress & Attendance" description="Submissions, attendance and materials snapshot.">
                    <div className="space-y-3">
                        <SnapshotRow
                            label="Progress Reports Submitted"
                            value={project.daily_progress_reports?.length || 0}
                            badge={project.daily_progress_reports?.length ? "approved" : "planned"}
                        />
                        <SnapshotRow
                            label="Attendance Logged"
                            value={project.attendance_records?.length || 0}
                            badge={project.attendance_records?.length ? "approved" : "planned"}
                        />
                        <SnapshotRow
                            label="Material Stock Items"
                            value={project.material_stocks?.length || 0}
                            badge={project.material_stocks?.length ? "approved" : "planned"}
                        />
                        <SnapshotRow
                            label="Material Issues"
                            value={project.material_issues?.length || 0}
                            badge={project.material_issues?.length ? "approved" : "planned"}
                        />
                    </div>
                </SectionCard>
                <SectionCard title="Procurement Snapshot" description="Purchase flow across the project.">
                    <div className="space-y-3">
                        <SnapshotRow label="Purchase Requests" value={project.purchase_requests?.length || 0} />
                        <SnapshotRow label="Purchase Orders" value={project.purchase_orders?.length || 0} />
                        <SnapshotRow label="Material Receipts" value={project.material_receipts?.length || 0} />
                    </div>
                </SectionCard>
            </div>

            <ProjectActivityLog activityLog={activityLog} />
        </ConstructionShell>
    );
}
