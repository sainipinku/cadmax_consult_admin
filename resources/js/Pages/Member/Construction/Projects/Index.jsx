import { useRef } from "react";
import { Link } from "@inertiajs/react";
import { useDashboardEntranceGsap } from "@/lib/useDashboardEntranceGsap";
import ConstructionShell from "@/Pages/Construction/Components/ConstructionShell";
import EmptyState from "@/Pages/Construction/Components/EmptyState";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import StatCard from "@/Pages/Construction/Components/StatCard";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import { READY_FOR_SUBMISSION_LABEL } from "@/lib/constructionStatus";
import {
    FaProjectDiagram,
    FaCheckCircle,
    FaPlayCircle,
    FaHardHat,
    FaTachometerAlt,
    FaEye,
} from "react-icons/fa";

export default function ProjectsIndex({ projects }) {
    const pageRootRef = useRef(null);
    useDashboardEntranceGsap(pageRootRef, [projects?.length]);

    return (
        <ConstructionShell
            title="Assigned Projects"
            description="Your project-linked construction work only."
            variant="member"
        >
            <div className="mb-2 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h2 className="text-[22px] font-bold text-slate-900 dark:text-white tracking-tight">
                        Project Portfolio
                    </h2>
                    <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        Complete visibility across your assigned construction sites and workflow stages.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href={route("member.dashboard")}
                        className="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-[13px] font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        <FaTachometerAlt size={13} className="text-emerald-600 dark:text-emerald-400" />
                        Project Dashboard
                    </Link>
                    <Link
                        href={route("member.construction.execution.index")}
                        className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2 text-[13px] font-medium text-white shadow-sm transition hover:from-emerald-500 hover:to-teal-500"
                    >
                        <FaHardHat size={13} />
                        Site Execution
                    </Link>
                </div>
            </div>

            <div ref={pageRootRef} className="space-y-6">
                <div className="-mb-3 flex items-end justify-between gap-4 pt-1">
                    <div>
                        <h3 className="text-[15px] font-bold text-slate-900 dark:text-white tracking-tight">
                            Projects
                        </h3>
                        <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            Live status across your assigned construction sites
                        </p>
                    </div>
                </div>

                <div className="erp-stagger-item grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Projects"
                        value={projects.length}
                        hint="All assigned construction projects"
                        icon={FaProjectDiagram}
                        color="teal"
                    />
                    <StatCard
                        label={READY_FOR_SUBMISSION_LABEL}
                        value={projects.filter((project) => project.current_stage === "ready_for_construction").length}
                        hint="Ready for site execution flow"
                        icon={FaCheckCircle}
                        color="emerald"
                    />
                    <StatCard
                        label="Execution Active"
                        value={projects.filter((project) => ["execution_planned", "construction_in_progress"].includes(project.current_stage)).length}
                        hint="Planned or actively in progress"
                        icon={FaPlayCircle}
                        color="sky"
                    />
                    <StatCard
                        label="Daily Progress Flow"
                        value={projects.filter((project) => ["construction_in_progress"].includes(project.current_stage)).length}
                        hint="Active daily progress reporting"
                        icon={FaHardHat}
                        color="amber"
                    />
                </div>

                <SectionCard
                    title="Project Register"
                    description="Open your assigned project to view current site flow, team, tasks, DPR, and attendance records."
                    className="erp-stagger-item"
                >
                    {projects.length ? (
                        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden">
                            <div className="flex items-center justify-between gap-2 px-4 py-3 border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-900/50">
                                <p className="text-[13px] font-semibold text-slate-700 dark:text-slate-200">
                                    Assigned Register ({projects.length})
                                </p>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-left text-sm">
                                    <thead className="text-slate-500">
                                        <tr>
                                            <th className="px-4 py-3 text-[11px] font-semibold uppercase tracking-wider">Project</th>
                                            <th className="px-4 py-3 text-[11px] font-semibold uppercase tracking-wider">Company</th>
                                            <th className="px-4 py-3 text-[11px] font-semibold uppercase tracking-wider">Client</th>
                                            <th className="px-4 py-3 text-[11px] font-semibold uppercase tracking-wider">Current Stage</th>
                                            <th className="px-4 py-3 text-[11px] font-semibold uppercase tracking-wider text-right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {projects.map((project) => (
                                            <tr key={project.id} className="hover:bg-slate-50/60 dark:hover:bg-slate-900/30 transition-colors">
                                                <td className="px-4 py-3">
                                                    <Link
                                                        href={route("member.construction.projects.show", project.id)}
                                                        className="font-semibold text-slate-900 hover:text-emerald-600 dark:text-white dark:hover:text-emerald-400"
                                                    >
                                                        {project.name}
                                                    </Link>
                                                    <div className="text-xs text-slate-500 mt-0.5">{project.project_code}</div>
                                                </td>
                                                <td className="px-4 py-3 text-slate-600 dark:text-slate-300">{project.company?.name || "-"}</td>
                                                <td className="px-4 py-3 text-slate-600 dark:text-slate-300">{project.client?.name || "-"}</td>
                                                <td className="px-4 py-3"><StatusBadge value={project.current_stage} /></td>
                                                <td className="px-4 py-3 text-right">
                                                    <Link
                                                        href={route("member.construction.projects.show", project.id)}
                                                        className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-600 ring-1 ring-emerald-200/80 transition hover:bg-emerald-600 hover:text-white dark:bg-emerald-950/50 dark:text-emerald-400 dark:ring-emerald-800 dark:hover:bg-emerald-600 dark:hover:text-white"
                                                    >
                                                        <FaEye size={12} />
                                                        Open workflow
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    ) : (
                        <EmptyState title="No assigned projects." description="Project assignments will appear here after team allocation." />
                    )}
                </SectionCard>
            </div>
        </ConstructionShell>
    );
}
