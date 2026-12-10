import { useEffect, useRef } from "react";
import { Link, router } from "@inertiajs/react";
import gsap from "gsap";
import ConstructionShell from "@/Pages/Construction/Components/ConstructionShell";
import EmptyState from "@/Pages/Construction/Components/EmptyState";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import StatCard from "@/Pages/Construction/Components/StatCard";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import RoleSwitcher from "./Components/RoleSwitcher";
import ProjectSwitcher from "./Components/ProjectSwitcher";

const prefersReducedMotion = () =>
    typeof window !== "undefined" &&
    typeof window.matchMedia === "function" &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches;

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

    useEffect(() => {
        if (!overviewRootRef.current || prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            gsap.fromTo(
                ".member-overview-animate",
                { opacity: 0, y: 12, scale: 0.988 },
                {
                    opacity: 1,
                    y: 0,
                    scale: 1,
                    duration: 0.34,
                    stagger: 0.05,
                    ease: "power3.out",
                    clearProps: "transform,opacity",
                }
            );
        }, overviewRootRef);

        return () => ctx.revert();
    }, [active_project?.id, active_role?.slug, projectList.length]);

    const handleSelectProject = (projectId) => {
        router.get(
            route("member.construction.dashboard"),
            projectId ? { project: projectId } : {},
            { preserveScroll: true }
        );
    };

    return (
        <ConstructionShell
            title="Site Member Dashboard"
            description="Your active construction project and role context."
            variant="member"
        >
            <div ref={overviewRootRef} className="space-y-6">
                {/* Context Switcher Header */}
                <div className="member-overview-animate flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs dark:border-slate-800 dark:bg-slate-900 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <p className="font-semibold text-slate-900 dark:text-white">{member?.name}</p>
                            <span className="inline-flex items-center rounded-full border border-indigo-200/80 bg-indigo-50 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-700 dark:border-indigo-500/30 dark:bg-indigo-950/40 dark:text-indigo-300">
                                {active_project ? "Single Project View" : `All Projects Overview (${projectList.length})`}
                            </span>
                        </div>
                        <p className="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                            {active_project
                                ? `${active_project.name}${active_project.project_code ? ` (${active_project.project_code})` : ""}`
                                : `Consolidated summary across ${projectList.length} assigned ${projectList.length === 1 ? "project" : "projects"}`}
                        </p>
                        {active_role ? (
                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                Working as: <span className="font-semibold text-slate-700 dark:text-slate-200">{active_role.name}</span>
                            </p>
                        ) : null}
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
                    </div>
                </div>

                {/* 1. Projects Portfolio Summary */}
                <SectionCard
                    title={active_project ? "Selected Project Summary" : "Project Overview"}
                    description={
                        active_project
                            ? "Live stage and lifecycle status for the selected project."
                            : "Total, running, completed, and pending counts across all assigned projects."
                    }
                    className="member-overview-animate"
                    actions={
                        active_project ? (
                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => handleSelectProject(null)}
                                    className="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                >
                                    View All Projects
                                </button>
                                <Link
                                    href={route("member.construction.projects.show", active_project.id)}
                                    className="rounded-xl bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-500"
                                >
                                    Open Workflow
                                </Link>
                            </div>
                        ) : (
                            <Link
                                href={route("member.construction.projects.index")}
                                className="rounded-xl border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100 dark:border-indigo-500/30 dark:bg-indigo-950/40 dark:text-indigo-200"
                            >
                                Open Project Register
                            </Link>
                        )
                    }
                >
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <StatCard compact label="Total Projects" value={projectStats.total} color="indigo" />
                        <StatCard compact label="Running Projects" value={projectStats.running} color="emerald" />
                        <StatCard compact label="Completed Projects" value={projectStats.completed} color="sky" />
                        <StatCard compact label="Pending Projects" value={projectStats.pending} color="amber" />
                    </div>
                </SectionCard>

                {/* 2. Tasks Overview (Member Assigned / Supervised Tasks) */}
                <SectionCard
                    title="Tasks Overview"
                    description={
                        active_project
                            ? `Tasks assigned to or supervised by you in ${active_project.name}.`
                            : "Total, in-progress, pending, and completed tasks assigned across your projects."
                    }
                    className="member-overview-animate"
                    actions={
                        <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/35 dark:text-emerald-300">
                            {taskStats.completion_rate}% Completed
                        </span>
                    }
                >
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <StatCard compact label="Total Tasks" value={taskStats.total} color="indigo" />
                        <StatCard compact label="Running Tasks" value={taskStats.running} color="sky" />
                        <StatCard compact label="Pending Tasks" value={taskStats.pending} color="amber" />
                        <StatCard compact label="Completed Tasks" value={taskStats.completed} color="emerald" />
                    </div>

                    <div className="mt-4 rounded-xl border border-slate-200/80 bg-slate-50/75 p-3 dark:border-slate-800 dark:bg-slate-900/60">
                        <div className="flex items-center justify-between text-xs font-medium text-slate-600 dark:text-slate-300">
                            <span>Overall Task Completion Progress</span>
                            <span className="font-bold text-slate-900 dark:text-white">
                                {taskStats.completed} / {taskStats.total} ({taskStats.completion_rate}%)
                            </span>
                        </div>
                        <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
                            <div
                                className="h-full rounded-full bg-gradient-to-r from-indigo-500 to-emerald-500 transition-all duration-500"
                                style={{ width: `${Math.min(100, Math.max(0, taskStats.completion_rate))}%` }}
                            />
                        </div>
                    </div>
                </SectionCard>

                {/* 3. Attendance Average & Working Hours */}
                <SectionCard
                    title="Attendance & Working Hours"
                    description={
                        active_project
                            ? `Your attendance rate and logged working hours for ${active_project.name}.`
                            : "Your attendance average, present days, and total / average working hours across projects."
                    }
                    className="member-overview-animate"
                    actions={
                        <span
                            className={`inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold ${
                                attendanceStats.today_status === "Checked In (Active)"
                                    ? "border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/35 dark:text-emerald-300"
                                    : "border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300"
                            }`}
                        >
                            Today: {attendanceStats.today_status}
                        </span>
                    }
                >
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <StatCard compact label="Attendance Avg" value={`${attendanceStats.attendance_avg_percent}%`} color="emerald" />
                        <StatCard
                            compact
                            label="Present Days"
                            value={attendanceStats.present_days}
                            hint={`${attendanceStats.total_logs} total logs`}
                            color="sky"
                        />
                        <StatCard
                            compact
                            label="Total Working Hours"
                            value={attendanceStats.total_working_hours}
                            hint={`Today: ${attendanceStats.today_working_hours}`}
                            color="indigo"
                        />
                        <StatCard compact label="Avg Hours / Day" value={attendanceStats.avg_working_hours} color="violet" />
                    </div>

                    <div className="mt-4 grid gap-3 rounded-xl border border-slate-200/80 bg-slate-50/75 p-3 text-xs sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-900/60">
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
                            <span className="font-bold text-indigo-600 dark:text-indigo-400">{attendanceStats.today_working_hours}</span>
                        </div>
                    </div>

                    {teamAttendance ? (
                        <div className="mt-4 rounded-xl border border-indigo-200/70 bg-indigo-50/50 p-3.5 dark:border-indigo-800/50 dark:bg-indigo-950/25">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">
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
                                    <span className="font-bold text-indigo-700 dark:text-indigo-300">{teamAttendance.avg_working_hours}</span>
                                </div>
                            </div>
                        </div>
                    ) : null}
                </SectionCard>

                {/* 4. Role-Specific Metrics (when single project + active role selected) */}
                {hasRoleWidgets ? (
                    <div className="member-overview-animate space-y-6">
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                            {dashboard?.assigned_surveys !== undefined && (
                                <StatCard label="Assigned Surveys" value={dashboard.assigned_surveys} color="sky" />
                            )}
                            {dashboard?.assigned_vehicles !== undefined && active_role?.slug !== "vehicle_driver" && (
                                <StatCard label="Assigned Vehicles" value={dashboard.assigned_vehicles?.length ?? 0} color="emerald" />
                            )}
                            {dashboard?.active_tasks !== undefined && (
                                <StatCard label="Active Tasks" value={dashboard.active_tasks} color="indigo" />
                            )}
                            {dashboard?.open_attendance !== undefined && (
                                <StatCard label="Open Attendance" value={dashboard.open_attendance} color="amber" />
                            )}
                            {dashboard?.submitted_reports !== undefined && (
                                <StatCard label="Submitted Reports" value={dashboard.submitted_reports} color="violet" />
                            )}
                            {dashboard?.drafting_jobs !== undefined && (
                                <StatCard label="Drafting Jobs" value={dashboard.drafting_jobs} color="fuchsia" />
                            )}
                            {dashboard?.pending_approvals !== undefined && (
                                <StatCard label="Pending Approvals" value={dashboard.pending_approvals} color="rose" />
                            )}
                        </div>

                        {dashboard?.assigned_vehicles?.length > 0 && active_role?.slug !== "vehicle_driver" && (
                            <SectionCard title="My Vehicles" description="Vehicles assigned to you on this project.">
                                <div className="space-y-3">
                                    {dashboard.assigned_vehicles.map((assignment) => (
                                        <div key={assignment.id} className="rounded-2xl bg-slate-50 p-4 dark:bg-slate-950">
                                            <p className="font-semibold text-slate-900 dark:text-white">
                                                {assignment.vehicle?.registration_number ?? "Vehicle"}
                                            </p>
                                            <p className="text-sm text-slate-500">{assignment.vehicle?.vehicle_code ?? ""}</p>
                                            <StatusBadge value={assignment.status} />
                                        </div>
                                    ))}
                                </div>
                            </SectionCard>
                        )}
                    </div>
                ) : null}

                {/* 5. Assigned Projects Breakdown (Visible in All Projects overview) */}
                {!active_project ? (
                    <SectionCard
                        title="Assigned Projects Summary"
                        description="Quick breakdown of each project's lifecycle stage and your task progress."
                        className="member-overview-animate"
                    >
                        {projectBreakdown.length ? (
                            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                {projectBreakdown.map((proj) => {
                                    const badge = BUCKET_BADGE_MAP[proj.bucket] || BUCKET_BADGE_MAP.pending;
                                    return (
                                        <div
                                            key={proj.id}
                                            className="flex h-full flex-col justify-between rounded-2xl border border-slate-200/80 bg-slate-50/80 p-4 transition hover:border-indigo-200 hover:bg-white dark:border-slate-800 dark:bg-slate-900/70"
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

                                                <div className="mt-3 grid grid-cols-3 divide-x divide-slate-200/80 rounded-xl border border-slate-200/80 bg-white px-2 py-2 text-center dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-950">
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
                                                    className="rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                                >
                                                    Focus on Dashboard
                                                </button>
                                                <Link
                                                    href={route("member.construction.projects.show", proj.id)}
                                                    className="rounded-lg bg-indigo-50 px-2.5 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100 dark:bg-indigo-900/25 dark:text-indigo-300"
                                                >
                                                    Open Workflow →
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
