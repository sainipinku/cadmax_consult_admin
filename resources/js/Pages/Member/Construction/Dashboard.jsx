import { useRef } from "react";
import { Link, router, usePage } from "@inertiajs/react";
import { useDashboardEntranceGsap } from "@/lib/useDashboardEntranceGsap";
import { resolvePermissionState } from "@/lib/constructionPermissions";
import ConstructionShell from "@/Pages/Construction/Components/ConstructionShell";
import EmptyState from "@/Pages/Construction/Components/EmptyState";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import StatCard from "@/Pages/Construction/Components/StatCard";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import RoleSwitcher from "./Components/RoleSwitcher";
import ProjectSwitcher from "./Components/ProjectSwitcher";
import {
    FaProjectDiagram,
    FaPlayCircle,
    FaCheckCircle,
    FaHourglassHalf,
    FaTasks,
    FaCalendarCheck,
    FaUserCheck,
    FaClock,
    FaRegClock,
    FaCompass,
    FaTruck,
    FaHardHat,
    FaFileAlt,
    FaDraftingCompass,
    FaClipboardCheck,
    FaEye,
    FaArrowRight,
} from "react-icons/fa";

const BUCKET_BADGE_MAP = {
    running: {
        label: "Running",
        className: "border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/35 dark:text-emerald-300",
    },
    completed: {
        label: "Completed",
        className: "border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-800/60 dark:bg-sky-950/35 dark:text-sky-300",
    },
    pending: {
        label: "Pending",
        className: "border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800/60 dark:bg-amber-950/35 dark:text-amber-300",
    },
    cancelled: {
        label: "Cancelled",
        className: "border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800/60 dark:bg-rose-950/35 dark:text-rose-300",
    },
};

export default function Dashboard({
    member,
    available_roles,
    projects,
    active_role,
    active_project,
    dashboard,
}) {
    const overviewRootRef = useRef(null);
    const { props: pageProps } = usePage();
    const { hasPerm } = resolvePermissionState(pageProps, { variant: "member" });
    const canViewProjects = hasPerm(["project.view", "project.manage"]);
    const canViewSurvey = hasPerm(["survey.view", "survey.manage", "survey_plan.manage", "survey_submission.review"]);
    const canViewDrafting = hasPerm(["drafting.view", "drafting.manage", "drawing_approval.view", "drawing_approval.manage", "drawing_approval.approve"]);
    const canViewExecution = hasPerm(["execution.view", "execution.manage", "execution_task.manage", "execution.task.view", "dpr.view", "dpr.manage"]);
    const canViewAttendance = hasPerm(["attendance.view", "attendance.review", "attendance.details", "attendance.manage", "attendance.mark"]);
    const canViewVehicles = hasPerm(["vehicle.view", "vehicle.manage", "vehicle_tracking.view", "vehicle_tracking.manage"]);
    const projectList = Array.isArray(projects) ? projects : [];
    const hasMultipleProjects = projectList.length > 1;
    const hasMultipleRoles = (available_roles?.length ?? 0) > 1;

    const overview = dashboard?.overview || {};
    const projectStats = overview.projects || {
        total: projectList.length,
        running: 0,
        completed: 0,
        pending: 0,
    };
    const taskStats = overview.tasks || {
        total: 0,
        running: 0,
        pending: 0,
        completed: 0,
        completion_rate: 0,
    };
    const attendanceStats = overview.attendance || {
        total_logs: 0,
        present_days: 0,
        attendance_avg_percent: 0,
        total_working_hours: "0h 0m",
        avg_working_hours: "0h 0m",
        today_working_hours: "0h 0m",
        today_status: "Not Checked In",
        latest_check_in: "-",
        latest_check_out: "-",
    };
    const teamAttendance = overview.team_attendance || null;
    const projectBreakdown = Array.isArray(overview.project_breakdown) ? overview.project_breakdown : [];

    const hasRoleWidgets =
        active_role &&
        active_project &&
        (dashboard?.assigned_surveys !== undefined ||
            (dashboard?.assigned_vehicles !== undefined && active_role?.slug !== "vehicle_driver") ||
            dashboard?.active_tasks !== undefined ||
            dashboard?.open_attendance !== undefined ||
            dashboard?.submitted_reports !== undefined ||
            dashboard?.drafting_jobs !== undefined ||
            dashboard?.pending_approvals !== undefined);

    useDashboardEntranceGsap(overviewRootRef, [active_project?.id, active_role?.slug, projectList.length]);

    const handleSelectProject = (projectId) => {
        router.get(
            route("member.construction.dashboard"),
            projectId ? { project: projectId } : {},
            { preserveScroll: true }
        );
    };

    const roleSlug = String(active_role?.slug || "").toLowerCase();
    const isSurveyRole = ["surveyor", "survey_man", "survey-man", "survey_person", "surveyman"].includes(roleSlug);
    const controlTitle = isSurveyRole
        ? "Survey Control Tower"
        : active_role?.name
          ? `${active_role.name} Overview`
          : "Field Control Tower";

    return (
        <ConstructionShell
            title={isSurveyRole ? "Survey Man Dashboard" : "Site Member Dashboard"}
            description="Real-time overview of your assigned projects, field tasks, attendance and execution progress."
            variant="member"
        >
            {/* Super Admin style Control Sub-Header */}
            <div className="mb-2 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h2 className="text-[22px] font-bold text-slate-900 dark:text-white tracking-tight">
                        {controlTitle}
                    </h2>
                    <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        {active_project
                            ? `${active_project.name}${active_project.project_code ? ` (${active_project.project_code})` : ""} — live stage & task visibility.`
                            : `Complete visibility across your ${projectList.length} assigned ${projectList.length === 1 ? "project" : "projects"}.`}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {canViewProjects && (
                        <Link
                            href={route("member.construction.projects.index")}
                            className="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-[13px] font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                        >
                            <FaProjectDiagram size={13} className="text-emerald-600 dark:text-emerald-400" />
                            Assigned Projects
                        </Link>
                    )}
                    {active_project && canViewProjects ? (
                        <Link
                            href={route("member.construction.projects.show", active_project.id)}
                            className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2 text-[13px] font-medium text-white shadow-sm transition hover:from-emerald-500 hover:to-teal-500"
                        >
                            <FaEye size={13} />
                            Open Workflow
                        </Link>
                    ) : canViewExecution ? (
                        <Link
                            href={route("member.construction.execution.index")}
                            className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2 text-[13px] font-medium text-white shadow-sm transition hover:from-emerald-500 hover:to-teal-500"
                        >
                            <FaHardHat size={13} />
                            Site Execution
                        </Link>
                    ) : null}
                </div>
            </div>

            <div ref={overviewRootRef} className="space-y-8">
                {/* Context Switcher Bar */}
                <div className="erp-stagger-item flex flex-col gap-4 rounded-2xl border border-slate-200/90 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-950 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <p className="font-semibold text-slate-900 dark:text-white">{member?.name}</p>
                            <span className="inline-flex items-center rounded-full border border-emerald-200/80 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-950/40 dark:text-emerald-300">
                                {active_project ? "Single Project View" : `All Projects Overview (${projectList.length})`}
                            </span>
                            {active_role ? (
                                <span className="inline-flex items-center rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                                    {active_role.name}
                                </span>
                            ) : null}
                        </div>
                        <p className="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                            {active_project
                                ? `${active_project.name}${active_project.project_code ? ` (${active_project.project_code})` : ""}`
                                : `Consolidated summary across ${projectList.length} assigned ${projectList.length === 1 ? "project" : "projects"}`}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3 sm:ml-auto">
                        {hasMultipleProjects ? (
                            <ProjectSwitcher projects={projectList} activeProject={active_project} />
                        ) : null}
                        {hasMultipleRoles ? (
                            <RoleSwitcher
                                available_roles={available_roles}
                                activeRole={active_role}
                                activeProject={active_project}
                            />
                        ) : null}
                        {active_project ? (
                            <button
                                type="button"
                                onClick={() => handleSelectProject(null)}
                                className="rounded-xl border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 shadow-2xs transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                View All Projects
                            </button>
                        ) : null}
                    </div>
                </div>

                {/* 1. Projects Portfolio Summary */}
                {canViewProjects && (
                    <>
                        <SectionGroupHeader
                            title="Projects"
                            subtitle={
                                active_project
                                    ? "Live stage and lifecycle status for the selected project"
                                    : "Live portfolio health across your assigned construction stages"
                            }
                            href={route("member.construction.projects.index")}
                            hrefLabel="View Projects"
                        />
                        <div className="erp-stagger-item grid items-stretch gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <StatCard
                                label="Total Projects"
                                value={projectStats.total}
                                hint="All assigned construction projects"
                                icon={FaProjectDiagram}
                                color="teal"
                                onClick={() => router.visit(route("member.construction.projects.index"))}
                            />
                            <StatCard
                                label="Running Projects"
                                value={projectStats.running}
                                hint="In-progress across active stages"
                                icon={FaPlayCircle}
                                color="emerald"
                            />
                            <StatCard
                                label="Completed Projects"
                                value={projectStats.completed}
                                hint="Handed over & closed projects"
                                icon={FaCheckCircle}
                                color="sky"
                            />
                            <StatCard
                                label="Pending Projects"
                                value={projectStats.pending}
                                hint="Draft or awaiting stage transition"
                                icon={FaHourglassHalf}
                                color="amber"
                            />
                        </div>
                    </>
                )}

                {/* 2. Tasks Overview */}
                {canViewExecution && (
                    <>
                        <SectionGroupHeader
                            title="Tasks & Field Work"
                            subtitle={
                                active_project
                                    ? `Tasks assigned to or supervised by you in ${active_project.name}`
                                    : "Total, in-progress, pending, and completed tasks across your projects"
                            }
                            rightSlot={
                                <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/35 dark:text-emerald-300">
                                    {taskStats.completion_rate}% Completed
                                </span>
                            }
                        />
                        <div className="erp-stagger-item space-y-4">
                            <div className="grid items-stretch gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                <StatCard
                                    label="Total Tasks"
                                    value={taskStats.total}
                                    hint="All tasks assigned or supervised"
                                    icon={FaTasks}
                                    color="teal"
                                />
                                <StatCard
                                    label="Running Tasks"
                                    value={taskStats.running}
                                    hint="In progress or submitted"
                                    icon={FaPlayCircle}
                                    color="sky"
                                />
                                <StatCard
                                    label="Pending Tasks"
                                    value={taskStats.pending}
                                    hint="Planned or awaiting start"
                                    icon={FaHourglassHalf}
                                    color="amber"
                                />
                                <StatCard
                                    label="Completed Tasks"
                                    value={taskStats.completed}
                                    icon={FaCheckCircle}
                                    color="emerald"
                                    trend={taskStats.completion_rate}
                                    trendLabel="completion rate"
                                />
                            </div>

                            <div className="rounded-2xl border border-slate-200/90 bg-white p-4 shadow-2xs dark:border-slate-800 dark:bg-slate-950">
                                <div className="flex items-center justify-between text-xs font-medium text-slate-600 dark:text-slate-300">
                                    <span>Overall Task Completion Progress</span>
                                    <span className="font-bold text-slate-900 dark:text-white">
                                        {taskStats.completed} / {taskStats.total} ({taskStats.completion_rate}%)
                                    </span>
                                </div>
                                <div className="mt-2.5 h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
                                    <div
                                        className="h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-500 transition-all duration-500"
                                        style={{ width: `${Math.min(100, Math.max(0, taskStats.completion_rate))}%` }}
                                    />
                                </div>
                            </div>
                        </div>
                    </>
                )}

                {/* 3. Attendance & Working Hours */}
                {canViewAttendance && (
                    <>
                        <SectionGroupHeader
                            title="Attendance & Working Hours"
                            subtitle={
                                active_project
                                    ? `Your attendance rate and logged working hours for ${active_project.name}`
                                    : "Your attendance average, present days, and logged field hours across projects"
                            }
                            rightSlot={
                                <span
                                    className={`inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold ${
                                        attendanceStats.today_status === "Checked In (Active)"
                                            ? "border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/35 dark:text-emerald-300"
                                            : "border-slate-200 bg-white text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
                                    }`}
                                >
                                    Today: {attendanceStats.today_status}
                                </span>
                            }
                        />
                        <SectionCard
                            title="Field Attendance Summary"
                            description="GPS-verified check-ins, present days, and working duration."
                            className="erp-stagger-item"
                            actions={
                                canViewExecution ? (
                                    <Link
                                        href={route("member.construction.execution.index")}
                                        className="inline-flex items-center gap-1.5 text-[13px] font-medium text-emerald-600 hover:text-emerald-500"
                                    >
                                        Open Site Execution →
                                    </Link>
                                ) : null
                            }
                        >
                    <div className="grid items-stretch gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <StatCard
                            label="Attendance Avg"
                            value={`${attendanceStats.attendance_avg_percent}%`}
                            hint="Overall attendance consistency"
                            icon={FaCalendarCheck}
                            color="emerald"
                        />
                        <StatCard
                            label="Present Days"
                            value={attendanceStats.present_days}
                            hint={`${attendanceStats.total_logs} total logs`}
                            icon={FaUserCheck}
                            color="sky"
                        />
                        <StatCard
                            label="Total Working Hours"
                            value={attendanceStats.total_working_hours}
                            hint={`Today: ${attendanceStats.today_working_hours}`}
                            icon={FaClock}
                            color="teal"
                        />
                        <StatCard
                            label="Avg Hours / Day"
                            value={attendanceStats.avg_working_hours}
                            hint="Average logged daily hours"
                            icon={FaRegClock}
                            color="slate"
                        />
                    </div>

                    <div className="mt-4 grid gap-3 rounded-xl border border-slate-200/80 bg-slate-50/75 p-3.5 text-xs sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-900/60">
                        <div>
                            <span className="font-medium text-slate-500 dark:text-slate-400">Latest Check-In: </span>
                            <span className="font-bold text-slate-900 dark:text-white">{attendanceStats.latest_check_in}</span>
                        </div>
                        <div>
                            <span className="font-medium text-slate-500 dark:text-slate-400">Latest Check-Out: </span>
                            <span className="font-bold text-slate-900 dark:text-white">{attendanceStats.latest_check_out}</span>
                        </div>
                        <div className="sm:text-right">
                            <span className="font-medium text-slate-500 dark:text-slate-400">Today Logged: </span>
                            <span className="font-bold text-emerald-600 dark:text-emerald-400">{attendanceStats.today_working_hours}</span>
                        </div>
                    </div>

                    {teamAttendance ? (
                        <div className="mt-4 rounded-xl border border-emerald-200/70 bg-emerald-50/50 p-3.5 dark:border-emerald-800/50 dark:bg-emerald-950/25">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">
                                Team Attendance Overview (Manager View)
                            </p>
                            <div className="mt-2 grid gap-3 text-xs sm:grid-cols-4">
                                <div>
                                    <span className="text-slate-500 dark:text-slate-400">Team Logs: </span>
                                    <span className="font-bold text-slate-900 dark:text-white">{teamAttendance.total_logs}</span>
                                </div>
                                <div>
                                    <span className="text-slate-500 dark:text-slate-400">Team Avg Rate: </span>
                                    <span className="font-bold text-emerald-700 dark:text-emerald-300">{teamAttendance.attendance_avg_percent}%</span>
                                </div>
                                <div>
                                    <span className="text-slate-500 dark:text-slate-400">Team Total Hours: </span>
                                    <span className="font-bold text-slate-900 dark:text-white">{teamAttendance.total_working_hours}</span>
                                </div>
                                <div>
                                    <span className="text-slate-500 dark:text-slate-400">Team Avg / Day: </span>
                                    <span className="font-bold text-emerald-700 dark:text-emerald-300">{teamAttendance.avg_working_hours}</span>
                                </div>
                            </div>
                        </div>
                    ) : null}
                </SectionCard>
                    </>
                )}

                {/* 4. Role-Specific Metrics (when single project + active role selected) */}
                {hasRoleWidgets ? (
                    <div className="erp-stagger-item space-y-5">
                        <SectionGroupHeader
                            title={`${active_role?.name || "Role"} Metrics`}
                            subtitle="Role-specific activity on the active project"
                        />
                        <div className="grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-4">
                            {canViewSurvey && dashboard?.assigned_surveys !== undefined && (
                                <StatCard
                                    label="Assigned Surveys"
                                    value={dashboard.assigned_surveys}
                                    hint="Survey plans linked to you"
                                    icon={FaCompass}
                                    color="sky"
                                />
                            )}
                            {canViewVehicles && dashboard?.assigned_vehicles !== undefined && active_role?.slug !== "vehicle_driver" && (
                                <StatCard
                                    label="Assigned Vehicles"
                                    value={dashboard.assigned_vehicles?.length ?? 0}
                                    hint="Active project vehicles"
                                    icon={FaTruck}
                                    color="emerald"
                                />
                            )}
                            {canViewExecution && dashboard?.active_tasks !== undefined && (
                                <StatCard
                                    label="Active Tasks"
                                    value={dashboard.active_tasks}
                                    hint="Planned, running, or blocked"
                                    icon={FaHardHat}
                                    color="teal"
                                />
                            )}
                            {canViewAttendance && dashboard?.open_attendance !== undefined && (
                                <StatCard
                                    label="Open Attendance"
                                    value={dashboard.open_attendance}
                                    hint="Pending check-out logs"
                                    icon={FaCalendarCheck}
                                    color="amber"
                                />
                            )}
                            {canViewExecution && dashboard?.submitted_reports !== undefined && (
                                <StatCard
                                    label="Submitted Reports"
                                    value={dashboard.submitted_reports}
                                    hint="Daily progress submissions"
                                    icon={FaFileAlt}
                                    color="teal"
                                />
                            )}
                            {canViewDrafting && dashboard?.drafting_jobs !== undefined && (
                                <StatCard
                                    label="Drafting Jobs"
                                    value={dashboard.drafting_jobs}
                                    hint="Assigned CAD drawings"
                                    icon={FaDraftingCompass}
                                    color="fuchsia"
                                />
                            )}
                            {canViewDrafting && dashboard?.pending_approvals !== undefined && (
                                <StatCard
                                    label="Pending Approvals"
                                    value={dashboard.pending_approvals}
                                    hint="Drawings awaiting review"
                                    icon={FaClipboardCheck}
                                    color="rose"
                                />
                            )}
                        </div>

                        {canViewVehicles && dashboard?.assigned_vehicles?.length > 0 && active_role?.slug !== "vehicle_driver" && (
                            <SectionCard title="My Vehicles" description="Vehicles assigned to you on this project.">
                                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                    {dashboard.assigned_vehicles.map((assignment) => (
                                        <div key={assignment.id} className="rounded-2xl border border-slate-200/80 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-900">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <p className="font-semibold text-slate-900 dark:text-white">
                                                        {assignment.vehicle?.registration_number ?? "Vehicle"}
                                                    </p>
                                                    <p className="text-xs text-slate-500 mt-0.5">{assignment.vehicle?.vehicle_code ?? ""}</p>
                                                </div>
                                                <StatusBadge value={assignment.status} />
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </SectionCard>
                        )}
                    </div>
                ) : null}

                {/* 5. Assigned Projects Breakdown (Visible in All Projects overview) */}
                {!active_project && canViewProjects ? (
                    <SectionCard
                        title="Assigned Projects Summary"
                        description="Quick breakdown of each project's lifecycle stage and your task progress."
                        className="erp-stagger-item"
                        actions={
                            <Link
                                href={route("member.construction.projects.index")}
                                className="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-600 hover:text-white dark:border-emerald-500/30 dark:bg-emerald-950/40 dark:text-emerald-200 dark:hover:bg-emerald-600 dark:hover:text-white"
                            >
                                Open Project Register
                                <FaArrowRight size={10} />
                            </Link>
                        }
                    >
                        {projectBreakdown.length ? (
                            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                {projectBreakdown.map((proj) => {
                                    const badge = BUCKET_BADGE_MAP[proj.bucket] || BUCKET_BADGE_MAP.pending;
                                    return (
                                        <div
                                            key={proj.id}
                                            className="flex h-full flex-col justify-between rounded-2xl border border-slate-200/90 bg-white p-4 shadow-2xs transition hover:border-emerald-300/80 hover:shadow-md dark:border-slate-800 dark:bg-slate-900/70"
                                        >
                                            <div>
                                                <div className="flex items-start justify-between gap-2">
                                                    <div className="min-w-0">
                                                        <p className="truncate font-semibold text-slate-900 dark:text-white" title={proj.name}>
                                                            {proj.name}
                                                        </p>
                                                        <p className="text-xs text-slate-500">
                                                            {[proj.project_code, proj.company_name].filter(Boolean).join(" • ")}
                                                        </p>
                                                    </div>
                                                    <span className={`shrink-0 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${badge.className}`}>
                                                        {badge.label}
                                                    </span>
                                                </div>

                                                <div className="mt-3 flex flex-wrap items-center gap-2">
                                                    <StatusBadge value={proj.current_stage} />
                                                    {proj.client_name ? (
                                                        <span className="text-xs text-slate-500 dark:text-slate-400">
                                                            Client: {proj.client_name}
                                                        </span>
                                                    ) : null}
                                                </div>

                                                <div className="mt-3 grid grid-cols-3 divide-x divide-slate-200/80 rounded-xl border border-slate-200/80 bg-slate-50/70 px-2 py-2 text-center dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-950">
                                                    <div>
                                                        <p className="text-[10px] font-semibold uppercase text-slate-400">Tasks</p>
                                                        <p className="text-xs font-bold text-slate-900 dark:text-white">{proj.tasks_total}</p>
                                                    </div>
                                                    <div>
                                                        <p className="text-[10px] font-semibold uppercase text-slate-400">Pending</p>
                                                        <p className="text-xs font-bold text-amber-600">{proj.tasks_pending}</p>
                                                    </div>
                                                    <div>
                                                        <p className="text-[10px] font-semibold uppercase text-slate-400">Done</p>
                                                        <p className="text-xs font-bold text-emerald-600">{proj.tasks_completed}</p>
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200/80 pt-3 dark:border-slate-800">
                                                <button
                                                    type="button"
                                                    onClick={() => handleSelectProject(proj.id)}
                                                    className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                                >
                                                    Focus on Dashboard
                                                </button>
                                                <Link
                                                    href={route("member.construction.projects.show", proj.id)}
                                                    className="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-3 py-1.5 text-xs font-semibold text-white shadow-2xs transition hover:from-emerald-500 hover:to-teal-500"
                                                >
                                                    Open Workflow
                                                    <FaArrowRight size={10} />
                                                </Link>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <EmptyState
                                title="No assigned projects yet."
                                description="Projects assigned to you will appear here with live progress and task counts."
                            />
                        )}
                    </SectionCard>
                ) : null}
            </div>
        </ConstructionShell>
    );
}

function SectionGroupHeader({ title, subtitle, href, hrefLabel, rightSlot = null }) {
    return (
        <div className="-mb-3 flex flex-wrap items-end justify-between gap-4 pt-1">
            <div>
                <h2 className="text-[15px] font-bold text-slate-900 dark:text-white tracking-tight">
                    {title}
                </h2>
                {subtitle ? (
                    <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{subtitle}</p>
                ) : null}
            </div>
            {rightSlot ? (
                rightSlot
            ) : href && hrefLabel ? (
                <Link href={href} className="text-[12px] font-semibold text-emerald-600 hover:text-emerald-500 whitespace-nowrap">
                    {hrefLabel} →
                </Link>
            ) : null}
        </div>
    );
}
