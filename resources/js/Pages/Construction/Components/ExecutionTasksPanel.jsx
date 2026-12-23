import { useEffect, useMemo, useRef, useState } from "react";
import gsap from "gsap";
import { router, useForm, usePage } from "@inertiajs/react";
import { toast } from "react-hot-toast";
import Modal from "@/Components/Modal";
import ExpandableLocationMapCard from "@/Components/ExpandableLocationMapCard";
import FieldNotesDisplay from "@/Pages/Construction/Components/FieldNotesDisplay";
import AssignApprovalAdminButton from "@/Pages/Construction/Components/AssignApprovalAdminButton";
import CadReviewModal from "@/Pages/Construction/Components/CadReviewModal";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import { isImageDocument, resolveDocumentUrl, toSafePublicUrl } from "@/lib/constructionDocuments";
import { resolvePermissionState } from "@/lib/constructionPermissions";
import { resolveGpsLocationStatus } from "@/lib/gpsStatus";
import { getMemberRoleBadges } from "@/lib/memberBadges";
import { mergeProjectExecutionTasks } from "@/lib/taskMerge";

const TASKS_PER_PAGE = 10;
const EXECUTION_TASKS_TITLE_WORDS = ["Execution", "Tasks"];

const prefersReducedMotion = () =>
    typeof window !== "undefined" &&
    typeof window.matchMedia === "function" &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches;

const isActiveAssignment = (assignment) => {
    const status = assignment?.status?.value ?? assignment?.status;
    return status == null || String(status).toLowerCase() === "active";
};

const normalizeRoleStr = (val) => {
    if (!val || typeof val !== "string") return "";
    return val.toLowerCase().replace(/[\s\-_]+/g, "");
};

const getRoleIcon = (roleName) => {
    const norm = (roleName || "").toLowerCase();
    if (norm.includes("all")) return "📋";
    if (norm.includes("unassign")) return "⚪";
    if (norm.includes("driver")) return "🚚";
    if (norm.includes("draft") || norm.includes("cad")) return "📐";
    if (norm.includes("survey")) return "🧭";
    if (norm.includes("site manager")) return "👷‍♂️";
    if (norm.includes("site") || norm.includes("employee")) return "👷";
    if (norm.includes("approv")) return "✅";
    if (norm.includes("admin")) return "🛡️";
    if (norm.includes("manager")) return "💼";
    return "👤";
};

const resolveTaskAssignedMembers = (task, { members = [], projectTeamMembers = [] } = {}) => {
    const assignedMembers = [];
    const seenIds = new Set();

    const addMember = (m) => {
        if (!m) return;
        const id = m.id ?? m.member_id;
        if (id && !seenIds.has(Number(id))) {
            seenIds.add(Number(id));
            const fullMember = members.find((mem) => Number(mem.id) === Number(id)) || m;
            assignedMembers.push(fullMember);
        }
    };

    if (task.supervisor) addMember(task.supervisor);
    if (task.assigned_supervisor_member) addMember(task.assigned_supervisor_member);

    const supId = task.supervisor_member_id || task.assigned_supervisor_member_id || task.member_id;
    if (supId) {
        const found =
            members.find((m) => Number(m.id) === Number(supId)) ||
            projectTeamMembers.find((m) => Number(m.member_id || m.id) === Number(supId));
        if (found) addMember(found);
    }

    (task.assignees || []).forEach((a) => {
        if (!isActiveAssignment(a)) return;
        if (a.member) addMember(a.member);
        else if (a.member_id || a.assigned_to) {
            const found = members.find((m) => Number(m.id) === Number(a.member_id || a.assigned_to));
            if (found) addMember(found);
        }
    });

    (task.task_assignments || task.assignments || []).forEach((a) => {
        if (!isActiveAssignment(a)) return;
        if (a.assignee) addMember(a.assignee);
        else if (a.assigned_to || a.member_id) {
            const found = members.find((m) => Number(m.id) === Number(a.assigned_to || a.member_id));
            if (found) addMember(found);
        }
    });

    return assignedMembers;
};

const isTaskUnassigned = (task, ctx) => {
    if (task.status === "drafting_in_progress") return false;
    if (resolveTaskAssignedMembers(task, ctx).length > 0) return false;
    if (task.supervisor_member_id || task.assigned_supervisor_member_id || task.member_id) return false;
    if (task.supervisor?.name && task.supervisor.name !== "Unassigned") return false;
    if ((task.assignees || []).some((a) => isActiveAssignment(a))) return false;
    if ((task.task_assignments || task.assignments || []).some((a) => isActiveAssignment(a))) return false;
    return true;
};

const getTaskRoles = (task, ctx) => {
    const rolesSet = new Set();
    const normalizedSet = new Set();

    const addRole = (r) => {
        if (!r || typeof r !== "string") return;
        const trimmed = r.trim();
        if (!trimmed) return;
        const norm = normalizeRoleStr(trimmed);
        if (!normalizedSet.has(norm)) {
            normalizedSet.add(norm);
            rolesSet.add(trimmed);
        }
    };

    if (
        task.status === "drafting_in_progress" ||
        (task.assignees || []).some((a) => isActiveAssignment(a) && a.assignment_role === "draft_person")
    ) {
        addRole("Draft Person");
        addRole("draft_person");
    }

    [...(task.assignees || []), ...(task.task_assignments || task.assignments || [])].forEach((a) => {
        if (isActiveAssignment(a) && a.assignment_role) {
            addRole(a.assignment_role);
        }
    });

    resolveTaskAssignedMembers(task, ctx).forEach((member) => {
        getMemberRoleBadges(member).forEach((b) => addRole(b));
        if (member.is_driver) {
            addRole("Vehicle Driver");
            addRole("vehicle_driver");
            addRole("driver");
        }
        if (member.role?.name) addRole(member.role.name);
        if (member.role?.slug) addRole(member.role.slug);
        if (member.role_name) addRole(member.role_name);
        if (member.designation) addRole(member.designation);
        if (Array.isArray(member.assigned_roles)) {
            member.assigned_roles.forEach((ar) => addRole(String(ar)));
        }
        if (Array.isArray(member.roles)) {
            member.roles.forEach((r) => {
                if (typeof r === "string") addRole(r);
                else if (r?.name) addRole(r.name);
                else if (r?.slug) addRole(r.slug);
            });
        }
    });

    return { roles: Array.from(rolesSet), normalized: normalizedSet };
};

const ROLE_ALIAS_GROUPS = {
    vehicledriver: ["vehicledriver", "driver"],
    driver: ["vehicledriver", "driver"],
    draftperson: ["draftperson", "draftsman", "drafter", "draftman"],
    draftsman: ["draftperson", "draftsman", "drafter", "draftman"],
    drafter: ["draftperson", "draftsman", "drafter", "draftman"],
    draftman: ["draftperson", "draftsman", "drafter", "draftman"],
    surveyor: ["surveyor", "surveyman"],
    surveyman: ["surveyor", "surveyman"],
    siteemployee: ["siteemployee", "worker", "executor"],
};

const taskMatchesRole = (task, targetRoleKey, ctx) => {
    if (!targetRoleKey || targetRoleKey === "all") return true;
    if (targetRoleKey === "unassigned") return isTaskUnassigned(task, ctx);

    const taskRolesInfo = getTaskRoles(task, ctx);
    const targetNorm = normalizeRoleStr(String(targetRoleKey));
    if (taskRolesInfo.normalized.has(targetNorm)) return true;

    const aliases = ROLE_ALIAS_GROUPS[targetNorm];
    if (aliases?.some((alias) => taskRolesInfo.normalized.has(alias))) return true;

    if (
        ["draftperson", "draftsman", "drafter", "draftman"].includes(targetNorm) &&
        task.status === "drafting_in_progress"
    ) {
        return true;
    }
    return false;
};

const isCurrentUserAssignedToTask = (task, memberId) => {
    if (!memberId) return false;
    const idNum = Number(memberId);
    if (
        Number(task.supervisor_member_id) === idNum ||
        Number(task.assigned_supervisor_member_id) === idNum ||
        Number(task.member_id) === idNum
    ) {
        return true;
    }
    const legacyAssigned = (task.assignees || []).some(
        (a) => isActiveAssignment(a) && Number(a.member_id || a.member?.id) === idNum
    );
    if (legacyAssigned) return true;
    return (task.assignments || task.task_assignments || []).some(
        (a) => isActiveAssignment(a) && Number(a.assigned_to || a.member_id || a.assignee?.id) === idNum
    );
};

function formatDate(dateString) {
    if (!dateString) return "";
    const date = new Date(dateString);
    if (Number.isNaN(date.getTime())) return String(dateString);
    return date.toLocaleDateString("en-GB", {
        day: "2-digit",
        month: "short",
        year: "numeric",
    });
}

function formatDateTime(dateString) {
    if (!dateString) return "";
    const date = new Date(dateString);
    if (Number.isNaN(date.getTime())) return String(dateString);
    return date.toLocaleString("en-GB", {
        day: "2-digit",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });
}

export default function ExecutionTasksPanel({
    project,
    roles = [],
    members = [],
    workflowSummary = null,
    companyApprovalAdmins = [],
    canAssignApprovalAdmin = false,
    variant = "member",
}) {
    const pageProps = usePage().props;
    const { auth, user: currentUser, activeRoleSlug, hasPerm } = resolvePermissionState(pageProps, { variant });
    const actorMemberId = pageProps?.member?.id ?? currentUser?.id ?? null;
    const canViewDocuments = hasPerm("document.manage");

    const hasTaskManagerPerm = hasPerm(["execution_task.manage", "execution.manage", "execution.edit"]);
    const hasCompleteTaskPerm = hasPerm([
        "execution.task.update",
        "execution_task.manage",
        "execution.edit",
        "execution.manage",
        "survey.submit",
        "survey.create",
        "survey_plan.manage",
        "drafting.manage",
    ]);
    const hasToggleChecklistPerm = hasPerm([
        "execution.create",
        "execution.edit",
        "execution_task.manage",
        "execution.task.update",
        "execution.manage",
        "survey_plan.manage",
        "survey.create",
        "survey.submit",
        "drafting.manage",
    ]);
    const hasManageChecklistPerm = hasPerm([
        "execution.create",
        "execution.edit",
        "execution_task.manage",
        "execution.task.update",
        "execution.manage",
        "survey_plan.manage",
        "survey.create",
        "survey.submit",
    ]);
    const hasDeleteChecklistPerm = hasPerm(["execution.delete", "execution.edit", "execution_task.manage", "execution.manage"]);
    const hasEditTaskPerm = hasPerm(["execution.edit", "execution.task.update", "execution_task.manage", "execution.manage"]);
    const hasDeleteTaskPerm = hasPerm(["execution.delete", "execution.manage"]);
    const hasTransferTaskPerm = hasPerm(["execution.edit", "execution_task.manage", "execution.manage"]);
    const hasDraftingManagePerm = hasPerm(["drafting.manage", "document.manage", "execution_task.manage", "execution.manage"]);
    const hasDrawingApprovalPerm = hasPerm(["drawing_approval.manage", "drawing_approval.approve", "execution_task.manage", "execution.manage"]);
    const hasReviewSurveyPerm = hasPerm(["survey_submission.review", "execution_task.manage", "execution.manage"]);

    const projectTeamMembers = useMemo(() => {
        const list = project?.team_members || project?.teamMembers || [];
        return list
            .map((tm) => {
                const m = tm.member || {};
                const r = tm.role || {};
                const roleName = r.name || tm.assignment_scope || tm.project_role || "Team Member";
                const status = tm.status == null ? "active" : String(tm.status).toLowerCase();
                return {
                    id: tm.id,
                    member_id: tm.member_id || m.id,
                    name: m.name || `Member #${tm.member_id}`,
                    role_name: roleName,
                    role: r,
                    member: m,
                    status,
                };
            })
            .filter((tm) => tm.member_id && (tm.status === "active" || tm.status === "1"));
    }, [project]);

    const mergedTaskList = useMemo(() => mergeProjectExecutionTasks(project), [project]);

    const taskCounts = useMemo(() => {
        if (workflowSummary?.task_counts) {
            return workflowSummary.task_counts;
        }
        const total = mergedTaskList.length;
        const completed = mergedTaskList.filter((t) => String(t.status || "").toLowerCase() === "completed").length;
        const in_progress = mergedTaskList.filter((t) =>
            ["in_progress", "survey_submitted", "drafting_in_progress", "drawing_approval_pending"].includes(
                String(t.status || "").toLowerCase()
            )
        ).length;
        const pending = Math.max(0, total - completed - in_progress);
        return { total, completed, in_progress, pending };
    }, [workflowSummary, mergedTaskList]);

    const [selectedRoleFilter, setSelectedRoleFilter] = useState("all");

    const roleFilterOptions = useMemo(() => {
        const allOption = {
            key: "all",
            label: "All Tasks",
            count: mergedTaskList.length,
            icon: "📋",
        };
        const unassignedCount = mergedTaskList.filter((t) =>
            isTaskUnassigned(t, { members, projectTeamMembers })
        ).length;
        const unassignedOption = {
            key: "unassigned",
            label: "Unassigned",
            count: unassignedCount,
            icon: "⚪",
        };

        const roleItems = [];
        const seenNormKeys = new Set(["all", "unassigned"]);
        (roles || []).forEach((r) => {
            const key = r.slug || r.name;
            const normKey = normalizeRoleStr(key);
            if (!normKey || seenNormKeys.has(normKey)) return;
            seenNormKeys.add(normKey);
            const count = mergedTaskList.filter((t) =>
                taskMatchesRole(t, key, { members, projectTeamMembers })
            ).length;
            roleItems.push({
                key,
                slug: r.slug,
                label: r.name || r.slug,
                count,
                icon: getRoleIcon(r.name || r.slug),
            });
        });

        roleItems.sort((a, b) => {
            if (b.count > 0 && a.count === 0) return 1;
            if (a.count > 0 && b.count === 0) return -1;
            return b.count - a.count;
        });

        return [allOption, unassignedOption, ...roleItems];
    }, [mergedTaskList, roles, members, projectTeamMembers]);

    const filteredTaskList = useMemo(() => {
        if (!selectedRoleFilter || selectedRoleFilter === "all") return mergedTaskList;
        if (selectedRoleFilter === "unassigned") {
            return mergedTaskList.filter((t) => isTaskUnassigned(t, { members, projectTeamMembers }));
        }
        return mergedTaskList.filter((t) => taskMatchesRole(t, selectedRoleFilter, { members, projectTeamMembers }));
    }, [mergedTaskList, selectedRoleFilter, members, projectTeamMembers]);

    const activeFilterOption = useMemo(
        () =>
            roleFilterOptions.find(
                (o) =>
                    o.key === selectedRoleFilter ||
                    normalizeRoleStr(o.key) === normalizeRoleStr(selectedRoleFilter)
            ) || { key: "all", label: "All Tasks", count: mergedTaskList.length, icon: "📋" },
        [roleFilterOptions, selectedRoleFilter, mergedTaskList.length]
    );

    const [visibleTaskCount, setVisibleTaskCount] = useState(TASKS_PER_PAGE);
    const [isLoadingMoreTasks, setIsLoadingMoreTasks] = useState(false);
    const [isExecutionInView, setIsExecutionInView] = useState(false);
    const executionTasksRef = useRef(null);
    const taskLoaderRef = useRef(null);
    const taskHeaderProgressRef = useRef(null);
    const prevVisibleTaskCountRef = useRef(0);
    const loadMoreTasksTimerRef = useRef(null);

    const visibleTaskList = useMemo(
        () => filteredTaskList.slice(0, visibleTaskCount),
        [filteredTaskList, visibleTaskCount]
    );
    const remainingTasks = Math.max(0, filteredTaskList.length - visibleTaskList.length);
    const hasMoreTasks = remainingTasks > 0;
    const taskCompletionPct = taskCounts.total > 0 ? Math.round((taskCounts.completed / taskCounts.total) * 100) : 0;

    useEffect(() => {
        if (loadMoreTasksTimerRef.current) {
            clearTimeout(loadMoreTasksTimerRef.current);
            loadMoreTasksTimerRef.current = null;
        }
        setIsLoadingMoreTasks(false);
        prevVisibleTaskCountRef.current = 0;
        setVisibleTaskCount(TASKS_PER_PAGE);
    }, [selectedRoleFilter, project?.id]);

    useEffect(() => {
        return () => {
            if (loadMoreTasksTimerRef.current) {
                clearTimeout(loadMoreTasksTimerRef.current);
                loadMoreTasksTimerRef.current = null;
            }
        };
    }, []);

    useEffect(() => {
        const el = executionTasksRef.current;
        if (!el || typeof IntersectionObserver === "undefined") {
            setIsExecutionInView(true);
            return undefined;
        }
        const observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    setIsExecutionInView(true);
                    observer.disconnect();
                }
            },
            { threshold: 0.05 }
        );
        observer.observe(el);
        return () => observer.disconnect();
    }, [project?.id]);

    useEffect(() => {
        if (!isExecutionInView || !executionTasksRef.current || prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            gsap.fromTo(
                ".et-header-card",
                { opacity: 0, scale: 1.03, y: 12 },
                { opacity: 1, scale: 1, y: 0, duration: 0.42, ease: "power3.out", clearProps: "transform,opacity" }
            );
            gsap.fromTo(
                ".et-title-word",
                { opacity: 0, y: 10 },
                { opacity: 1, y: 0, duration: 0.35, stagger: 0.05, ease: "power2.out", clearProps: "transform,opacity" }
            );
            if (taskHeaderProgressRef.current) {
                gsap.fromTo(
                    taskHeaderProgressRef.current,
                    { width: "0%" },
                    { width: `${taskCompletionPct}%`, duration: 0.65, ease: "power2.out", delay: 0.1 }
                );
            }
        }, executionTasksRef);
        return () => ctx.revert();
    }, [isExecutionInView, taskCompletionPct]);

    useEffect(() => {
        if (!isExecutionInView || !executionTasksRef.current || prefersReducedMotion()) return undefined;
        const cards = executionTasksRef.current.querySelectorAll(".et-task-card");
        const startIdx = prevVisibleTaskCountRef.current;
        const newCards = Array.from(cards).slice(startIdx);
        prevVisibleTaskCountRef.current = cards.length;
        if (!newCards.length) return undefined;

        const ctx = gsap.context(() => {
            gsap.fromTo(
                newCards,
                { opacity: 0, y: 14, scale: 0.985 },
                {
                    opacity: 1,
                    y: 0,
                    scale: 1,
                    duration: 0.36,
                    stagger: 0.04,
                    ease: "power2.out",
                    clearProps: "transform,opacity",
                }
            );
        }, executionTasksRef);
        return () => ctx.revert();
    }, [isExecutionInView, visibleTaskList.length, selectedRoleFilter]);

    useEffect(() => {
        if (!isLoadingMoreTasks || !taskLoaderRef.current || prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            gsap.to(".et-loader-ring", { rotation: 360, duration: 0.85, repeat: -1, ease: "linear" });
            gsap.to(".et-loader-dot", {
                scale: 1.4,
                opacity: 1,
                duration: 0.38,
                stagger: 0.1,
                repeat: -1,
                yoyo: true,
                ease: "sine.inOut",
            });
        }, taskLoaderRef);
        return () => ctx.revert();
    }, [isLoadingMoreTasks]);

    const handleTaskPopEnter = (e, { scale = 1.015, y = -2 } = {}) => {
        if (prefersReducedMotion()) return;
        gsap.to(e.currentTarget, { scale, y, duration: 0.18, ease: "back.out(2)", overwrite: "auto" });
    };

    const handleTaskPopLeave = (e) => {
        if (prefersReducedMotion()) return;
        gsap.to(e.currentTarget, { scale: 1, y: 0, duration: 0.18, ease: "power2.out", overwrite: "auto" });
    };

    const handleLoadMoreTasks = () => {
        if (isLoadingMoreTasks || !hasMoreTasks) return;
        setIsLoadingMoreTasks(true);
        loadMoreTasksTimerRef.current = setTimeout(() => {
            setVisibleTaskCount((prev) => prev + TASKS_PER_PAGE);
            setIsLoadingMoreTasks(false);
        }, 220);
    };

    const handleShowLessTasks = () => {
        prevVisibleTaskCountRef.current = 0;
        setVisibleTaskCount(TASKS_PER_PAGE);
        executionTasksRef.current?.scrollIntoView({ behavior: "smooth", block: "start" });
    };

    const projectPendingCadApprovals = useMemo(
        () =>
            (pageProps?.pending_assigned_cad_approvals || []).filter(
                (a) => Number(a.project_id) === Number(project?.id)
            ),
        [pageProps?.pending_assigned_cad_approvals, project?.id]
    );

    return (
        <div ref={executionTasksRef} className="et-stage w-full space-y-3.5">
            <div className="et-header-card relative overflow-hidden rounded-2xl border border-slate-200/90 bg-white p-3.5 shadow-sm transition-shadow hover:shadow-md dark:border-slate-800/90 dark:bg-slate-900/95">
                <div className="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-500 opacity-85" />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-2.5">
                            <span
                                onMouseEnter={(e) => handleTaskPopEnter(e, { scale: 1.08, y: -2 })}
                                onMouseLeave={handleTaskPopLeave}
                                className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500/15 to-teal-500/15 text-base text-emerald-700 ring-1 ring-emerald-500/20 dark:from-emerald-500/20 dark:to-teal-500/20 dark:text-emerald-300 dark:ring-emerald-400/25"
                            >
                                ⚡
                            </span>
                            <div className="min-w-0">
                                <h2
                                    aria-label="Execution Tasks"
                                    className="flex flex-wrap items-center gap-x-1.5 text-base font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {EXECUTION_TASKS_TITLE_WORDS.map((word) => (
                                        <span key={word} className="inline-flex overflow-hidden py-0.5">
                                            <span className="et-title-word inline-block bg-gradient-to-r from-slate-900 via-emerald-800 to-slate-900 bg-clip-text text-transparent dark:from-white dark:via-emerald-200 dark:to-white">
                                                {word}
                                            </span>
                                        </span>
                                    ))}
                                </h2>
                                <div className="mt-0.5 flex flex-wrap items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400">
                                    <span>
                                        {selectedRoleFilter !== "all"
                                            ? `Filtered by ${activeFilterOption.label}: Showing ${filteredTaskList.length} of ${mergedTaskList.length} tasks`
                                            : `${taskCounts.total} total tasks · ${taskCounts.completed} complete · ${taskCounts.in_progress} in-progress · ${taskCounts.pending} pending`}
                                    </span>
                                    <span className="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700 ring-1 ring-emerald-200/70 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/30">
                                        {taskCompletionPct}%
                                    </span>
                                    {filteredTaskList.length > 0 && (
                                        <span className="text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                            • Showing {visibleTaskList.length} of {filteredTaskList.length}
                                        </span>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 ring-1 ring-inset ring-slate-200/70 dark:bg-slate-800/90 dark:ring-slate-700/60">
                            <div
                                ref={taskHeaderProgressRef}
                                className="h-full rounded-full bg-gradient-to-r from-emerald-500 via-teal-500 to-emerald-400"
                                style={{ width: `${taskCompletionPct}%` }}
                            />
                        </div>
                    </div>
                </div>

                {roleFilterOptions.length > 2 && (
                    <div className="mt-3 rounded-xl border border-slate-200/80 bg-slate-50/70 p-2.5 dark:border-slate-800 dark:bg-slate-950/60">
                        <div className="mb-2 flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <span className="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    Filter Tasks By Assigned Role
                                </span>
                                {selectedRoleFilter !== "all" && (
                                    <span className="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-950/80 dark:text-emerald-300">
                                        {activeFilterOption.label} ({filteredTaskList.length})
                                    </span>
                                )}
                            </div>
                            {selectedRoleFilter !== "all" && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedRoleFilter("all")}
                                    className="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-600 transition hover:text-emerald-700 dark:text-emerald-400 dark:hover:text-emerald-300"
                                >
                                    <span>Clear filter (Show all {mergedTaskList.length})</span>
                                    <span className="text-[10px]">✕</span>
                                </button>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-1.5">
                            {roleFilterOptions.map((option) => {
                                const isSelected =
                                    selectedRoleFilter === option.key ||
                                    (selectedRoleFilter &&
                                        normalizeRoleStr(selectedRoleFilter) === normalizeRoleStr(option.key));
                                const isUnassignedPill = option.key === "unassigned";
                                return (
                                    <button
                                        key={option.key}
                                        type="button"
                                        onClick={() => setSelectedRoleFilter(option.key)}
                                        onMouseEnter={(e) => handleTaskPopEnter(e, { scale: 1.04, y: -1 })}
                                        onMouseLeave={handleTaskPopLeave}
                                        className={`et-filter-pill inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-semibold transition-colors shadow-2xs ${
                                            isSelected
                                                ? isUnassignedPill
                                                    ? "bg-amber-500 text-white shadow-amber-500/20 ring-2 ring-amber-400 ring-offset-1 dark:ring-offset-slate-900"
                                                    : "bg-emerald-600 text-white shadow-emerald-600/20 ring-2 ring-emerald-500 ring-offset-1 dark:ring-offset-slate-900"
                                                : "bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-slate-200/90 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:border-slate-800"
                                        }`}
                                    >
                                        <span className="text-xs leading-none">{option.icon}</span>
                                        <span>{option.label}</span>
                                        <span
                                            className={`ml-0.5 rounded-full px-1.5 py-0.5 text-[9px] font-bold ${
                                                isSelected
                                                    ? "bg-white/25 text-white"
                                                    : option.count > 0
                                                      ? "bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-200"
                                                      : "bg-slate-100/60 text-slate-400 dark:bg-slate-800/60 dark:text-slate-500"
                                            }`}
                                        >
                                            {option.count}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>

            {visibleTaskList.length > 0 ? (
                <div className="space-y-3">
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                        {visibleTaskList.map((task, taskIndex) => (
                            <MemberTaskCard
                                key={task._sourceKey || task.id}
                                task={task}
                                taskIndex={taskIndex}
                                project={project}
                                currentUser={currentUser}
                                actorMemberId={actorMemberId}
                                activeRoleSlug={activeRoleSlug}
                                auth={auth}
                                projectTeamMembers={projectTeamMembers}
                                canViewDocuments={canViewDocuments}
                                taskPermissions={{
                                    hasTaskManagerPerm,
                                    hasCompleteTaskPerm,
                                    hasToggleChecklistPerm,
                                    hasManageChecklistPerm,
                                    hasDeleteChecklistPerm,
                                    hasEditTaskPerm,
                                    hasDeleteTaskPerm,
                                    hasTransferTaskPerm,
                                    hasDraftingManagePerm,
                                    hasDrawingApprovalPerm,
                                    hasReviewSurveyPerm,
                                }}
                                companyApprovalAdmins={companyApprovalAdmins}
                                canAssignApprovalAdmin={canAssignApprovalAdmin}
                                projectPendingCadApprovals={projectPendingCadApprovals}
                                onPopEnter={handleTaskPopEnter}
                                onPopLeave={handleTaskPopLeave}
                            />
                        ))}
                    </div>

                    {(hasMoreTasks || visibleTaskList.length > TASKS_PER_PAGE) && (
                        <div
                            ref={taskLoaderRef}
                            className="flex flex-wrap items-center justify-center gap-3 rounded-xl border border-slate-200/80 bg-white/90 px-4 py-2.5 shadow-sm dark:border-slate-800 dark:bg-slate-900/80"
                        >
                            <span className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                Showing <strong className="font-bold text-slate-800 dark:text-slate-200">{visibleTaskList.length}</strong> of{" "}
                                <strong className="font-bold text-slate-800 dark:text-slate-200">{filteredTaskList.length}</strong> tasks
                            </span>

                            {hasMoreTasks && (
                                <button
                                    type="button"
                                    onClick={handleLoadMoreTasks}
                                    disabled={isLoadingMoreTasks}
                                    onMouseEnter={(e) => handleTaskPopEnter(e, { scale: 1.04, y: -1.5 })}
                                    onMouseLeave={handleTaskPopLeave}
                                    className="et-load-more-btn inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-1.5 text-xs font-semibold text-white shadow-sm shadow-emerald-500/20 transition hover:from-emerald-500 hover:to-teal-500 disabled:cursor-wait disabled:opacity-90"
                                >
                                    {isLoadingMoreTasks ? (
                                        <span className="et-load-more-loader inline-flex items-center gap-2">
                                            <svg className="et-loader-ring h-3.5 w-3.5 text-white" viewBox="0 0 24 24" fill="none">
                                                <circle cx="12" cy="12" r="9" stroke="currentColor" strokeOpacity="0.3" strokeWidth="3" />
                                                <path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
                                            </svg>
                                            <span>Loading next {Math.min(TASKS_PER_PAGE, remainingTasks)}</span>
                                            <span className="inline-flex items-center gap-1">
                                                <span className="et-loader-dot h-1.5 w-1.5 rounded-full bg-white/80" />
                                                <span className="et-loader-dot h-1.5 w-1.5 rounded-full bg-white/80" />
                                                <span className="et-loader-dot h-1.5 w-1.5 rounded-full bg-white/80" />
                                            </span>
                                        </span>
                                    ) : (
                                        <>
                                            <span>Load More (+{Math.min(TASKS_PER_PAGE, remainingTasks)} of {remainingTasks} left)</span>
                                            <svg className="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 9l-7 7-7-7" />
                                            </svg>
                                        </>
                                    )}
                                </button>
                            )}

                            {visibleTaskList.length > TASKS_PER_PAGE && !isLoadingMoreTasks && (
                                <button
                                    type="button"
                                    onClick={handleShowLessTasks}
                                    onMouseEnter={(e) => handleTaskPopEnter(e, { scale: 1.04, y: -1 })}
                                    onMouseLeave={handleTaskPopLeave}
                                    className="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-[11px] font-semibold text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700"
                                >
                                    Show Less
                                </button>
                            )}
                        </div>
                    )}
                </div>
            ) : mergedTaskList.length > 0 ? (
                <div className="rounded-2xl border-2 border-dashed border-slate-200 bg-white p-6 text-center dark:border-slate-800 dark:bg-slate-900/80">
                    <span className="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-50 text-xl text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-400">
                        🔍
                    </span>
                    <h3 className="mt-2.5 text-sm font-bold text-slate-900 dark:text-white">
                        No tasks found for &ldquo;{activeFilterOption.label}&rdquo;
                    </h3>
                    <p className="mt-1 text-xs text-slate-500 max-w-sm mx-auto">
                        There are currently no execution tasks matching this role filter.
                    </p>
                    <button
                        type="button"
                        onClick={() => setSelectedRoleFilter("all")}
                        className="mt-3.5 inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500"
                    >
                        <span>Show All Tasks ({mergedTaskList.length})</span>
                    </button>
                </div>
            ) : (
                <div className="rounded-2xl border-2 border-dashed border-slate-200 bg-white p-6 text-center dark:border-slate-800 dark:bg-slate-900/80">
                    <span className="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-50 text-xl text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-400">
                        🏗️
                    </span>
                    <h3 className="mt-2.5 text-sm font-bold text-slate-900 dark:text-white">No execution tasks yet</h3>
                    <p className="mt-1 text-xs text-slate-500 max-w-sm mx-auto">
                        Execution tasks assigned to you on this project will appear here.
                    </p>
                </div>
            )}
        </div>
    );
}

function MemberTaskCard({
    task,
    taskIndex = 0,
    project,
    currentUser,
    actorMemberId = null,
    activeRoleSlug = "",
    auth,
    projectTeamMembers = [],
    canViewDocuments = false,
    taskPermissions = {},
    companyApprovalAdmins = [],
    canAssignApprovalAdmin = false,
    projectPendingCadApprovals = [],
    onPopEnter,
    onPopLeave,
}) {
    const [showChecklists, setShowChecklists] = useState(false);
    const [showDetailsModal, setShowDetailsModal] = useState(false);
    const [activeVisitTab, setActiveVisitTab] = useState(0);
    const [showModalChecklists, setShowModalChecklists] = useState(null);
    const [previewImage, setPreviewImage] = useState(null);
    const [showAddChecklistModal, setShowAddChecklistModal] = useState(false);
    const [showProgressModal, setShowProgressModal] = useState(false);
    const [showEditModal, setShowEditModal] = useState(false);
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const [showTransferModal, setShowTransferModal] = useState(false);
    const [togglingId, setTogglingId] = useState(null);
    const [completingTask, setCompletingTask] = useState(false);
    const [quickTitle, setQuickTitle] = useState("");
    const [quickDay, setQuickDay] = useState(1);
    const [isSubmittingQuick, setIsSubmittingQuick] = useState(false);
    const [img1Preview, setImg1Preview] = useState(null);
    const [img2Preview, setImg2Preview] = useState(null);
    const checklistDrawerRef = useRef(null);
    const detailsModalListRef = useRef(null);
    const draftWorkspaceRef = useRef(null);
    const [showDraftUploadSection, setShowDraftUploadSection] = useState(null);
    const [showClarificationBox, setShowClarificationBox] = useState(false);
    const [clarificationRemarks, setClarificationRemarks] = useState("");
    const [submittingClarification, setSubmittingClarification] = useState(false);
    const [cadReviewTarget, setCadReviewTarget] = useState(null);

    const isAssignedUser = isCurrentUserAssignedToTask(task, actorMemberId ?? currentUser?.id);
    const canOperateOwnTask = Boolean(taskPermissions.hasTaskManagerPerm || isAssignedUser);
    const canCompleteTask = Boolean(taskPermissions.hasCompleteTaskPerm && canOperateOwnTask);
    const canToggleChecklist = Boolean(taskPermissions.hasToggleChecklistPerm && canOperateOwnTask);
    const canManageChecklist = Boolean(taskPermissions.hasManageChecklistPerm && canOperateOwnTask);
    const canDeleteChecklist = Boolean(taskPermissions.hasDeleteChecklistPerm && canOperateOwnTask);
    const canEditTask = Boolean(taskPermissions.hasEditTaskPerm && canOperateOwnTask);
    const canDeleteTask = Boolean(taskPermissions.hasDeleteTaskPerm);
    const canTransferTask = Boolean(taskPermissions.hasTransferTaskPerm);

    const isTaskCompleted = String(task.status || "").toLowerCase() === "completed";

    const addChecklistForm = useForm({
        scope: task._source === "unified" ? "unified_task" : "execution_task",
        execution_task_id: task.legacy_task_id ?? (task._source !== "unified" ? task.id : ""),
        unified_task_id: task.unified_task_id ?? (task._source === "unified" ? task.id : ""),
        day_number: 1,
        item_title: "",
        assign_hours: "",
        notes: "",
        is_completed: false,
        status: "pending",
        image_1: null,
        image_2: null,
    });

    const progressForm = useForm({
        status: isTaskCompleted ? "completed" : String(task.status || "in_progress").toLowerCase(),
        progress_percent: Number(task.progress_percent ?? 0),
        completed_quantity: task.completed_quantity ?? "",
        remarks: "",
        task_source: task._source,
        legacy_task_id: task.legacy_task_id ?? "",
        unified_task_id: task.unified_task_id ?? "",
    });

    const editForm = useForm({
        title: task.title || "",
        status: String(task.status || "planned").toLowerCase(),
        priority: String(task.priority || "medium").toLowerCase(),
        planned_start_date: task.planned_start_date || "",
        planned_end_date: task.planned_end_date || "",
        actual_start_date: task.actual_start_date || "",
        actual_end_date: task.actual_end_date || "",
        planned_quantity: task.planned_quantity ?? "",
        completed_quantity: task.completed_quantity ?? "",
        unit: task.unit || "",
        progress_percent: task.progress_percent ?? 0,
        requires_daily_update: Boolean(task.requires_daily_update),
        requires_gps_verification: Boolean(task.requires_gps_verification),
        description: task.description || "",
        task_source: task._source,
        legacy_task_id: task.legacy_task_id ?? "",
        unified_task_id: task.unified_task_id ?? "",
    });

    const transferForm = useForm({
        member_id: "",
        due_date: task.planned_end_date || "",
        notes: "",
        task_source: task._source,
        legacy_task_id: task.legacy_task_id ?? "",
        unified_task_id: task.unified_task_id ?? "",
    });

    const draftUploadForm = useForm({
        drafting_job_id: "",
        task_id: task.id ?? "",
        task_source: task._source || "execution",
        legacy_task_id: task.legacy_task_id ?? "",
        unified_task_id: task.unified_task_id ?? "",
        drawing_title: "",
        drawing_type: "Architectural Plan / CAD",
        drawing_no: "",
        revision_no: "1",
        khasra_number: project?.khasra_number || "",
        site_area: project?.site_area || "",
        scope_of_work: project?.scope_of_work || "",
        changes_made: "",
        notes: "",
        dwg_file: null,
        pdf_file: null,
    });

    const cadReviewForm = useForm({
        decision: "approved",
        remarks: "",
        drawing_approval_id: "",
        drawing_revision_id: "",
    });

    useEffect(() => {
        if (showProgressModal) {
            progressForm.setData({
                status: String(task.status || "in_progress").toLowerCase(),
                progress_percent: Number(task.progress_percent ?? 0),
                completed_quantity: task.completed_quantity ?? "",
                remarks: "",
                task_source: task._source,
                legacy_task_id: task.legacy_task_id ?? "",
                unified_task_id: task.unified_task_id ?? "",
            });
        }
    }, [showProgressModal, task.id]);

    useEffect(() => {
        if (showEditModal) {
            editForm.setData({
                title: task.title || "",
                status: String(task.status || "planned").toLowerCase(),
                priority: String(task.priority || "medium").toLowerCase(),
                planned_start_date: task.planned_start_date || "",
                planned_end_date: task.planned_end_date || "",
                actual_start_date: task.actual_start_date || "",
                actual_end_date: task.actual_end_date || "",
                planned_quantity: task.planned_quantity ?? "",
                completed_quantity: task.completed_quantity ?? "",
                unit: task.unit || "",
                progress_percent: task.progress_percent ?? 0,
                requires_daily_update: Boolean(task.requires_daily_update),
                requires_gps_verification: Boolean(task.requires_gps_verification),
                description: task.description || "",
                task_source: task._source,
                legacy_task_id: task.legacy_task_id ?? "",
                unified_task_id: task.unified_task_id ?? "",
            });
        }
    }, [showEditModal, task.id]);

    const taskChecklists = task.checklists || [];
    const completedChecklists = taskChecklists.filter((item) => item.is_completed).length;
    const progress = taskChecklists.length
        ? Math.round((completedChecklists / taskChecklists.length) * 100)
        : Number(task.progress_percent) || 0;

    const roleQuery = activeRoleSlug ? { role: activeRoleSlug } : {};

    const handleMarkTaskComplete = () => {
        if (!canCompleteTask || completingTask) return;
        setCompletingTask(true);
        router.post(
            route("member.construction.projects.tasks.status", { project: project.id, taskId: task.id, ...roleQuery }),
            {
                status: "completed",
                progress_percent: 100,
                task_source: task._source,
                legacy_task_id: task.legacy_task_id ?? "",
                unified_task_id: task.unified_task_id ?? "",
            },
            {
                preserveScroll: true,
                onSuccess: () => toast.success("Task marked as completed."),
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to mark task as completed.");
                },
                onFinish: () => setCompletingTask(false),
            }
        );
    };

    const handleSubmitProgress = (e) => {
        e.preventDefault();
        progressForm.post(
            route("member.construction.projects.tasks.status", { project: project.id, taskId: task.id, ...roleQuery }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowProgressModal(false);
                    toast.success(
                        progressForm.data.status === "completed" ? "Task marked as completed." : "Task progress updated."
                    );
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to update task progress.");
                },
            }
        );
    };

    const handleSubmitEdit = (e) => {
        e.preventDefault();
        editForm.put(
            route("member.construction.projects.tasks.update", { project: project.id, taskId: task.id, ...roleQuery }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowEditModal(false);
                    toast.success("Task updated successfully.");
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to update task.");
                },
            }
        );
    };

    const handleDeleteTask = () => {
        router.delete(
            route("member.construction.projects.tasks.destroy", { project: project.id, taskId: task.id, ...roleQuery }),
            {
                data: {
                    task_source: task._source,
                    legacy_task_id: task.legacy_task_id ?? "",
                    unified_task_id: task.unified_task_id ?? "",
                },
                preserveScroll: true,
                onSuccess: () => {
                    setConfirmingDelete(false);
                    toast.success("Task deleted successfully.");
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to delete task.");
                },
            }
        );
    };

    const handleSubmitTransfer = (e) => {
        e.preventDefault();
        transferForm.post(
            route("member.construction.projects.tasks.transfer", { project: project.id, taskId: task.id, ...roleQuery }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowTransferModal(false);
                    toast.success("Task successfully assigned / transferred.");
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to transfer task.");
                },
            }
        );
    };

    const handleToggleChecklist = (checklistItem) => {
        if (!canToggleChecklist) return;
        setTogglingId(checklistItem.id);
        router.patch(
            route("member.construction.projects.checklists.toggle", {
                project: project.id,
                checklist: checklistItem.id,
                ...roleQuery,
            }),
            {
                task_id: task.id,
                task_source: task._source,
                legacy_task_id: task.legacy_task_id ?? "",
                unified_task_id: task.unified_task_id ?? "",
            },
            {
                preserveScroll: true,
                onFinish: () => setTogglingId(null),
                onSuccess: () => toast.success(checklistItem.is_completed ? "Checklist item reopened." : "Checklist item marked complete."),
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to toggle checklist item.");
                },
            }
        );
    };

    const handleDeleteChecklist = (checklistItem) => {
        if (!canDeleteChecklist) return;
        if (!confirm(`Are you sure you want to delete checklist item "${checklistItem.item_title}"?`)) return;
        router.delete(
            route("member.construction.projects.checklists.destroy", {
                project: project.id,
                checklist: checklistItem.id,
                ...roleQuery,
            }),
            {
                data: {
                    task_id: task.id,
                    task_source: task._source,
                    legacy_task_id: task.legacy_task_id ?? "",
                    unified_task_id: task.unified_task_id ?? "",
                },
                preserveScroll: true,
                onSuccess: () => toast.success("Checklist item removed."),
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to delete checklist item.");
                },
            }
        );
    };

    const handleQuickAdd = (e) => {
        e.preventDefault();
        if (!quickTitle.trim() || !canManageChecklist) return;
        setIsSubmittingQuick(true);
        router.post(
            route("member.construction.projects.checklists.store", { project: project.id, ...roleQuery }),
            {
                scope: task._source === "unified" ? "unified_task" : "execution_task",
                execution_task_id: task.legacy_task_id ?? (task._source !== "unified" ? task.id : ""),
                unified_task_id: task.unified_task_id ?? (task._source === "unified" ? task.id : ""),
                day_number: Number(quickDay) || 1,
                item_title: quickTitle.trim(),
                status: "pending",
                is_completed: false,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setQuickTitle("");
                    setIsSubmittingQuick(false);
                    setShowChecklists(true);
                    toast.success("Checklist item linked to task.");
                },
                onError: (errors) => {
                    setIsSubmittingQuick(false);
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to add checklist item.");
                },
            }
        );
    };

    const handleDetailedAdd = (e) => {
        e.preventDefault();
        if (!addChecklistForm.data.item_title.trim()) {
            toast.error("Please enter a checklist title.");
            return;
        }
        addChecklistForm.post(
            route("member.construction.projects.checklists.store", { project: project.id, ...roleQuery }),
            {
                preserveScroll: true,
                forceFormData: true,
                onSuccess: () => {
                    addChecklistForm.reset("item_title", "assign_hours", "notes", "image_1", "image_2");
                    setImg1Preview(null);
                    setImg2Preview(null);
                    setShowAddChecklistModal(false);
                    setShowChecklists(true);
                    toast.success("Checklist item created and linked.");
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to add checklist item.");
                },
            }
        );
    };

    const taskVisits = useMemo(() => {
        const list = [...(task.survey_visits || task.surveyVisits || [])];
        if (Array.isArray(project?.survey_visits)) {
            project.survey_visits.forEach((v) => {
                const matches =
                    Number(v.task_id) === Number(task.id) ||
                    Number(v.execution_task_id) === Number(task.id) ||
                    (task.execution_task_id && Number(v.execution_task_id) === Number(task.execution_task_id)) ||
                    (task.unified_task_id && Number(v.task_id) === Number(task.unified_task_id)) ||
                    (task.legacy_task_id &&
                        (Number(v.execution_task_id) === Number(task.legacy_task_id) ||
                            Number(v.task_id) === Number(task.legacy_task_id)));
                if (matches && !list.some((existing) => Number(existing.id) === Number(v.id))) {
                    list.push(v);
                }
            });
        }
        return list;
    }, [task, project]);

    const hasSurveyTitleOrDrafting = useMemo(() => {
        const title = String(task.title || "");
        if (/driver|vehicle|trip|delivery|fuel/i.test(title)) return false;
        return Boolean(/survey|topograph|boundary|cad|draft|site plan|map/i.test(title) || task.drafting_job_id);
    }, [task.title, task.drafting_job_id]);

    const isDriverTask = useMemo(() => {
        if (hasSurveyTitleOrDrafting) return false;
        const sup = task.supervisor;
        if (sup?.is_driver) return true;
        const roleText = [task.title, sup?.role_badge, sup?.designation, sup?.role_names, sup?.role_name, sup?.assigned_role_names]
            .flat()
            .filter(Boolean)
            .join(" ")
            .toLowerCase();
        if (/driver|vehicle/i.test(roleText)) return true;
        return [...(task.assignees || []), ...(task.task_assignments || []), ...(task.assignments || [])].some((a) => {
            const aRole = a.assignment_role || a.project_role || a.role?.name || a.role?.slug || "";
            const m = a.member || {};
            return /driver|vehicle/i.test(aRole) || m.is_driver || /driver|vehicle/i.test(m.designation || "");
        });
    }, [task, hasSurveyTitleOrDrafting]);

    const isSurveyorTask = useMemo(() => {
        if (hasSurveyTitleOrDrafting) return true;
        const sup = task.supervisor;
        const roleText = [task.title, sup?.role_badge, sup?.designation, sup?.role_names, sup?.role_name, sup?.assigned_role_names]
            .flat()
            .filter(Boolean)
            .join(" ")
            .toLowerCase();
        if (/survey/i.test(roleText)) return true;
        return [...(task.assignees || []), ...(task.task_assignments || []), ...(task.assignments || [])].some((a) => {
            const aRole = a.assignment_role || a.project_role || a.role?.name || a.role?.slug || "";
            const m = a.member || {};
            return /survey/i.test(aRole) || /survey/i.test(m.designation || "");
        });
    }, [task, hasSurveyTitleOrDrafting]);

    const taskDraftingJob = useMemo(() => {
        const jobs = project?.drafting_jobs || project?.draftingJobs || [];
        if (task.drafting_job_id) {
            const byId = jobs.find((j) => Number(j.id) === Number(task.drafting_job_id));
            if (byId) return byId;
        }
        const bySub = jobs.find((job) => {
            const sub = job.survey_submission || job.surveySubmission;
            if (!sub) return false;
            if (Number(sub.task_id) === Number(task.id) || Number(sub.execution_task_id) === Number(task.id)) return true;
            return taskVisits.some((v) => Number(v.id) === Number(sub.survey_visit_id));
        });
        if (bySub) return bySub;

        const isDraftAssignmentRole = (roleVal) =>
            ["draft_person", "draftsman", "drafter", "draft_man"].includes(String(roleVal || "").toLowerCase());
        const draftAssignee =
            (task.assignees || []).find((a) => isActiveAssignment(a) && isDraftAssignmentRole(a.assignment_role)) ||
            (task.assignments || []).find((a) => isActiveAssignment(a) && isDraftAssignmentRole(a.assignment_role));
        if (draftAssignee || task.status === "drafting_in_progress" || task.status === "drawing_approval_pending") {
            const targetId = draftAssignee?.member_id || draftAssignee?.assignee_id || task.supervisor_member_id || task.supervisor?.id;
            const byMember = jobs.find((j) => Number(j.assigned_to_member_id) === Number(targetId));
            if (byMember) return byMember;
        }
        return null;
    }, [project, task, taskVisits]);

    const assignedDraftPerson = useMemo(() => {
        if (taskDraftingJob?.assigned_to) return taskDraftingJob.assigned_to;
        if (taskDraftingJob?.assignedTo) return taskDraftingJob.assignedTo;
        const isDraftAssignmentRole = (roleVal) =>
            ["draft_person", "draftsman", "drafter", "draft_man"].includes(String(roleVal || "").toLowerCase());
        const draftAssignee =
            (task.assignees || []).find((a) => isActiveAssignment(a) && isDraftAssignmentRole(a.assignment_role)) ||
            (task.assignments || []).find((a) => isActiveAssignment(a) && isDraftAssignmentRole(a.assignment_role));
        if (draftAssignee) return draftAssignee.member || draftAssignee.assignee || null;
        return null;
    }, [taskDraftingJob, task]);

    const isDraftingAssigned = Boolean(
        taskDraftingJob ||
            assignedDraftPerson ||
            task.status === "drafting_in_progress" ||
            task.status === "drawing_approval_pending"
    );

    const drawingRevisions = useMemo(() => {
        const list = [...(taskDraftingJob?.drawing_revisions || taskDraftingJob?.drawingRevisions || [])];
        return list.sort((a, b) => Number(b.revision_no || 0) - Number(a.revision_no || 0) || Number(b.id || 0) - Number(a.id || 0));
    }, [taskDraftingJob]);

    const latestRevision = drawingRevisions[0] || null;
    const latestPendingApproval = useMemo(() => {
        const revApprovals = latestRevision?.approvals || [];
        const projApprovals = (project?.drawing_approvals || []).filter((a) =>
            drawingRevisions.some((r) => Number(r.id) === Number(a.drawing_revision_id))
        );
        const all = [...revApprovals, ...projApprovals];
        return all.find((a) => String(a?.decision || "").toLowerCase() === "pending") || all[0] || null;
    }, [latestRevision, project, drawingRevisions]);

    const isDrawingApproved = Boolean(
        taskDraftingJob?.status === "approved" ||
            latestRevision?.status === "approved" ||
            latestPendingApproval?.decision === "approved"
    );
    const isDrawingSubmitted = Boolean(
        taskDraftingJob?.status === "submitted" ||
            latestRevision?.status === "submitted" ||
            latestPendingApproval?.decision === "pending"
    );

    const isAssignedToCurrentUserPendingApproval = Boolean(
        latestPendingApproval &&
            String(latestPendingApproval.decision || "").toLowerCase() === "pending" &&
            (projectPendingCadApprovals.some((p) => Number(p.approval_id) === Number(latestPendingApproval.id)) ||
                (latestPendingApproval.assigned_to_id &&
                    currentUser &&
                    String(auth?.guard || "").toLowerCase() !== "superadmin" &&
                    String(latestPendingApproval.assigned_to_type || "").includes("Member") &&
                    Number(latestPendingApproval.assigned_to_id) === Number(currentUser.id)))
    );

    const isDrawingRevisionRequested = Boolean(
        taskDraftingJob?.status === "revision_requested" ||
            latestRevision?.status === "revision_requested" ||
            latestPendingApproval?.decision === "revision_requested" ||
            latestPendingApproval?.decision === "rejected"
    );

    const normalizedActiveRole = normalizeRoleStr(activeRoleSlug);
    const isDraftPersonRoleActive = ["draftperson", "draftsman", "drafter", "draftman"].includes(normalizedActiveRole);
    const isAssignedDraftPersonActor = Boolean(
        actorMemberId &&
            ((taskDraftingJob && Number(taskDraftingJob.assigned_to_member_id) === Number(actorMemberId)) ||
                (assignedDraftPerson && Number(assignedDraftPerson.id ?? assignedDraftPerson.member_id) === Number(actorMemberId)))
    );
    const isCurrentUserDraftPerson = Boolean(
        isAssignedDraftPersonActor ||
            (isDraftPersonRoleActive &&
                Boolean(taskPermissions.hasDraftingManagePerm) &&
                Boolean(isAssignedUser || isDraftingAssigned))
    );
    const canUploadCadDrawing = Boolean(
        !isDrawingApproved &&
            (isCurrentUserDraftPerson || (Boolean(taskPermissions.hasTaskManagerPerm) && Boolean(isDraftingAssigned)))
    );
    const canApproveCadDrawing = Boolean(
        !isCurrentUserDraftPerson &&
            !isDrawingApproved &&
            taskDraftingJob &&
            (Boolean(taskPermissions.hasDrawingApprovalPerm) || isAssignedToCurrentUserPendingApproval)
    );
    const shouldShowDraftUploadForm = Boolean(
        canUploadCadDrawing &&
            (showDraftUploadSection === null
                ? isCurrentUserDraftPerson && (drawingRevisions.length === 0 || isDrawingRevisionRequested)
                : showDraftUploadSection)
    );
    const showGenericTaskProgressActions = Boolean(canCompleteTask && !isCurrentUserDraftPerson);

    useEffect(() => {
        if (!showDetailsModal) return;
        const nextRev = latestRevision?.revision_no
            ? Number(latestRevision.revision_no) + 1
            : drawingRevisions.length + 1;
        draftUploadForm.setData((prev) => ({
            ...prev,
            drafting_job_id: taskDraftingJob?.id || "",
            task_id: task.id ?? "",
            task_source: task._source || "execution",
            legacy_task_id: task.legacy_task_id ?? "",
            unified_task_id: task.unified_task_id ?? "",
            revision_no: String(nextRev || 1),
            khasra_number: prev.khasra_number || taskDraftingJob?.khasra_number || project?.khasra_number || "",
            site_area: prev.site_area || taskDraftingJob?.site_area || project?.site_area || "",
            scope_of_work: prev.scope_of_work || taskDraftingJob?.scope_of_work || project?.scope_of_work || "",
        }));
    }, [showDetailsModal, task.id, taskDraftingJob?.id, latestRevision?.revision_no, drawingRevisions.length]);

    const handleDraftSubmit = (e) => {
        e.preventDefault();
        draftUploadForm.post(
            route("member.construction.projects.tasks-v2.submit-draft", { project: project.id, ...roleQuery }),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    toast.success("CAD Drawing submitted successfully for Approval.");
                    draftUploadForm.reset("drawing_title", "drawing_no", "changes_made", "notes", "dwg_file", "pdf_file");
                    setShowDraftUploadSection(false);
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to submit CAD drawing.");
                },
            }
        );
    };

    const handleRequestClarification = (e) => {
        e.preventDefault();
        const remarks = clarificationRemarks.trim();
        if (!remarks) {
            toast.error("Please enter clarification details for the Surveyor.");
            return;
        }
        setSubmittingClarification(true);
        router.post(
            route("member.construction.projects.tasks-v2.review-survey", {
                project: project.id,
                taskId: task.id,
                ...roleQuery,
            }),
            {
                decision: "revision_requested",
                remarks,
                task_source: task._source,
                legacy_task_id: task.legacy_task_id ?? "",
                unified_task_id: task.unified_task_id ?? "",
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success("Clarification request sent back to the Surveyor.");
                    setClarificationRemarks("");
                    setShowClarificationBox(false);
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to send clarification request.");
                },
                onFinish: () => setSubmittingClarification(false),
            }
        );
    };

    const openCadReview = (decision) => {
        if (!taskDraftingJob) return;
        cadReviewForm.setData({
            decision,
            remarks: "",
            drawing_approval_id: latestPendingApproval?.id || "",
            drawing_revision_id: latestRevision?.id || "",
        });
        setCadReviewTarget({
            job: taskDraftingJob,
            latestRev: latestRevision,
            file_path: latestRevision?.preview_image_path || null,
        });
    };

    const handleCadReviewSubmit = (e) => {
        e.preventDefault();
        if (!cadReviewTarget?.job?.id) return;
        cadReviewForm.post(
            route("member.construction.projects.drafting-jobs.review", {
                project: project.id,
                draftingJob: cadReviewTarget.job.id,
                ...roleQuery,
            }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(
                        cadReviewForm.data.decision === "approved"
                            ? "CAD Drawing approved successfully."
                            : "Drawing revision requested."
                    );
                    setCadReviewTarget(null);
                    cadReviewForm.reset();
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(firstError || "Failed to submit CAD review.");
                },
            }
        );
    };

    const primaryAssignee = useMemo(() => {
        if (assignedDraftPerson?.name) return assignedDraftPerson.name;
        if (task.supervisor?.name) return task.supervisor.name;
        const firstAssignee = (task.assignees || []).find((a) => isActiveAssignment(a)) || (task.assignments || []).find((a) => isActiveAssignment(a));
        return firstAssignee?.member?.name || firstAssignee?.assignee?.name || "Unassigned";
    }, [assignedDraftPerson, task]);

    useEffect(() => {
        if (!showChecklists || !checklistDrawerRef.current || prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            gsap.fromTo(
                checklistDrawerRef.current,
                { opacity: 0, scale: 1.03, y: -6 },
                { opacity: 1, scale: 1, y: 0, duration: 0.34, ease: "power3.out", clearProps: "transform,opacity" }
            );
            const items = checklistDrawerRef.current.querySelectorAll(".et-checklist-item");
            if (items.length) {
                gsap.fromTo(
                    items,
                    { opacity: 0, scale: 1.025, y: 8 },
                    { opacity: 1, scale: 1, y: 0, duration: 0.3, stagger: 0.035, ease: "power2.out", clearProps: "transform,opacity" }
                );
            }
        }, checklistDrawerRef);
        return () => ctx.revert();
    }, [showChecklists]);

    useEffect(() => {
        if (!showDetailsModal) {
            setActiveVisitTab(0);
            setShowModalChecklists(null);
            setShowDraftUploadSection(null);
            setShowClarificationBox(false);
            return undefined;
        }
        if (!detailsModalListRef.current || prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            gsap.fromTo(
                ".submission-visit-card",
                { opacity: 0, y: 10, scale: 0.99 },
                { opacity: 1, y: 0, scale: 1, duration: 0.3, stagger: 0.06, ease: "power3.out", clearProps: "transform,opacity" }
            );
        }, detailsModalListRef);
        return () => ctx.revert();
    }, [showDetailsModal, activeVisitTab]);

    const docViewRoute = canViewDocuments ? "member.construction.documents.view" : null;

    return (
        <>
            <div
                data-et-index={taskIndex}
                onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.014, y: -3 })}
                onMouseLeave={(e) => onPopLeave?.(e)}
                className={`et-task-card flex min-w-0 w-full flex-col justify-between overflow-hidden rounded-xl border bg-white p-3.5 shadow-sm transition-colors hover:shadow-md dark:bg-slate-950/95 ${
                    isAssignedToCurrentUserPendingApproval
                        ? "cad-action-blink-border border-rose-500 bg-rose-50/30 dark:bg-rose-950/20"
                        : "border-slate-200/90 hover:border-emerald-300/80 hover:shadow-emerald-500/5 dark:border-slate-800 dark:hover:border-emerald-500/40"
                }`}
            >
                <div className="min-w-0">
                    <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className="inline-flex shrink-0 items-center rounded-md border border-emerald-200/80 bg-emerald-50 px-1.5 py-0.5 font-mono text-[10px] font-bold text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/60 dark:text-emerald-300">
                                    {task.task_code}
                                </span>
                                <StatusBadge value={task.status} compact />
                                {task.priority ? <StatusBadge value={task.priority} compact /> : null}
                                {isAssignedToCurrentUserPendingApproval && (
                                    <span className="inline-flex items-center rounded-full bg-rose-600 px-2 py-0.5 text-[10px] font-bold uppercase text-white">
                                        Action Needed: CAD Approval
                                    </span>
                                )}
                            </div>
                            <h4
                                className="et-task-title mt-1.5 truncate text-[13px] sm:text-sm font-bold text-slate-900 dark:text-white tracking-tight"
                                title={task.title}
                            >
                                {task.title}
                            </h4>
                        </div>

                        {(canEditTask || canDeleteTask) && (
                            <div className="flex shrink-0 items-center gap-1.5">
                                {canEditTask && (
                                    <button
                                        type="button"
                                        onClick={() => setShowEditModal(true)}
                                        onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.07, y: -1 })}
                                        onMouseLeave={(e) => onPopLeave?.(e)}
                                        className="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-medium text-slate-700 shadow-2xs transition-colors hover:border-emerald-300 hover:bg-emerald-50/50 hover:text-emerald-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800"
                                        title="Edit Task Details"
                                    >
                                        <svg className="h-3 w-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                        <span>Edit</span>
                                    </button>
                                )}
                                {canDeleteTask && (
                                    <button
                                        type="button"
                                        onClick={() => setConfirmingDelete(true)}
                                        onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.07, y: -1 })}
                                        onMouseLeave={(e) => onPopLeave?.(e)}
                                        className="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-lg border border-rose-200/80 bg-rose-50/70 px-2 py-1 text-[11px] font-medium text-rose-600 shadow-2xs transition-colors hover:bg-rose-100 dark:border-rose-900/40 dark:bg-rose-950/40 dark:text-rose-400"
                                        title="Delete Task"
                                    >
                                        <svg className="h-3 w-3 text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                        <span>Delete</span>
                                    </button>
                                )}
                            </div>
                        )}
                    </div>

                    {task.description ? (
                        <p className="mt-1 line-clamp-2 text-[11px] text-slate-600 dark:text-slate-300 leading-relaxed">
                            {task.description}
                        </p>
                    ) : null}

                    {latestPendingApproval?.assigned_to?.name &&
                        String(latestPendingApproval?.decision || "").toLowerCase() === "pending" &&
                        !isDrawingApproved && (
                            <p className="mt-1 text-[11px] font-medium text-amber-700 dark:text-amber-300">
                                Approval Assigned to: {latestPendingApproval.assigned_to.name}
                            </p>
                        )}

                    <div className="mt-3 grid grid-cols-2 gap-x-4 gap-y-2.5 rounded-xl border border-slate-200/70 bg-slate-50/80 px-3 py-2.5 dark:border-slate-800/80 dark:bg-slate-900/50">
                        <div className="flex flex-col min-w-0">
                            <span className="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                Planned Schedule
                            </span>
                            <span className="mt-0.5 flex min-w-0 items-center gap-1.5 text-[11px] font-medium text-slate-700 dark:text-slate-200">
                                <svg className="h-3.5 w-3.5 shrink-0 text-emerald-600/75 dark:text-emerald-400/75" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                <span className="truncate">
                                    {formatDate(task.planned_start_date) || "TBD"} → {formatDate(task.planned_end_date) || "TBD"}
                                </span>
                            </span>
                        </div>

                        <div className="flex flex-col min-w-0">
                            <span className="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                {isDraftingAssigned ? "Draft Person" : "Assigned Member"}
                            </span>
                            <span className="mt-0.5 flex min-w-0 items-center gap-1.5 text-[11px] font-semibold text-slate-800 dark:text-slate-200">
                                <span className="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-[9px] font-bold text-emerald-700 ring-1 ring-emerald-200/80 dark:bg-emerald-900/70 dark:text-emerald-300 dark:ring-emerald-800">
                                    {(primaryAssignee[0] || "U").toUpperCase()}
                                </span>
                                <span className="truncate">{primaryAssignee}</span>
                                {isDraftingAssigned && (
                                    <span className="shrink-0 rounded bg-emerald-100 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-emerald-700 ring-1 ring-emerald-200/80 dark:bg-emerald-950/70 dark:text-emerald-300 dark:ring-emerald-800/60">
                                        CAD
                                    </span>
                                )}
                            </span>
                        </div>

                        <div className="flex flex-col justify-start min-w-0">
                            <span className="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                Checklists
                            </span>
                            <span className="mt-0.5 flex min-w-0 items-center gap-1.5 text-[11px] font-semibold text-slate-800 dark:text-slate-200">
                                <svg className="h-3.5 w-3.5 shrink-0 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span className="truncate">
                                    {completedChecklists} of {taskChecklists.length} done
                                </span>
                            </span>
                        </div>

                        <div className="flex flex-col justify-start min-w-0">
                            <div className="flex items-center justify-between gap-2 text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                <span>Progress</span>
                                <span className="font-mono text-[11px] font-bold text-emerald-700 dark:text-emerald-300">{progress}%</span>
                            </div>
                            <div className="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-200/90 dark:bg-slate-800">
                                <div className="et-task-progress-fill h-full rounded-full bg-emerald-500" style={{ width: `${progress}%` }} />
                            </div>
                        </div>
                    </div>
                </div>

                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5 dark:border-slate-800/80">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            onClick={() => setShowChecklists((prev) => !prev)}
                            onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.04, y: -1 })}
                            onMouseLeave={(e) => onPopLeave?.(e)}
                            className={`inline-flex items-center gap-1 whitespace-nowrap rounded-lg border px-2.5 py-1 text-[11px] font-semibold shadow-2xs transition-colors ${
                                showChecklists
                                    ? "border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
                                    : "border-slate-200 bg-white text-slate-700 hover:border-emerald-300 hover:bg-emerald-50/50 hover:text-emerald-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                            }`}
                        >
                            <svg className="h-3 w-3 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                            </svg>
                            <span>Checklists ({completedChecklists}/{taskChecklists.length})</span>
                            <svg
                                className={`h-2.5 w-2.5 text-slate-400 transition-transform duration-200 ${showChecklists ? "rotate-180" : ""}`}
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        {canManageChecklist && (
                            <button
                                type="button"
                                onClick={() => setShowAddChecklistModal(true)}
                                onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.04, y: -1 })}
                                onMouseLeave={(e) => onPopLeave?.(e)}
                                className="inline-flex items-center gap-1 whitespace-nowrap rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 shadow-2xs transition-colors hover:border-emerald-300 hover:bg-emerald-100 dark:border-emerald-900/50 dark:bg-emerald-950/40 dark:text-emerald-300 dark:hover:bg-emerald-900/50"
                                title="Add a checklist item directly to this task"
                            >
                                <svg className="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" d="M12 4v16m8-8H4" />
                                </svg>
                                <span>Add Checklist</span>
                            </button>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            onClick={() => setShowDetailsModal(true)}
                            onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.04, y: -1 })}
                            onMouseLeave={(e) => onPopLeave?.(e)}
                            className="inline-flex items-center gap-1 whitespace-nowrap rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 shadow-2xs transition-colors hover:border-emerald-300 hover:bg-emerald-100 dark:border-emerald-800/80 dark:bg-emerald-950/50 dark:text-emerald-300 dark:hover:bg-emerald-900/50"
                            title="View task submission details, coordinates, photos, and files"
                        >
                            <svg className="h-3 w-3 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                            <span>View Details</span>
                            {taskVisits.length > 0 && (
                                <span className="rounded-full bg-emerald-200/80 px-1.5 py-0.5 text-[9px] font-bold text-emerald-800 dark:bg-emerald-800 dark:text-emerald-200">
                                    {taskVisits.length}
                                </span>
                            )}
                        </button>

                        {isCurrentUserDraftPerson && (
                            <button
                                type="button"
                                onClick={() => {
                                    setShowDraftUploadSection(true);
                                    setShowDetailsModal(true);
                                }}
                                onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.04, y: -1 })}
                                onMouseLeave={(e) => onPopLeave?.(e)}
                                className={`inline-flex items-center gap-1 whitespace-nowrap rounded-lg px-2.5 py-1 text-[11px] font-semibold shadow-xs transition-colors ${
                                    isDrawingApproved
                                        ? "border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300"
                                        : isDrawingSubmitted
                                          ? "border border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100 dark:border-amber-800/70 dark:bg-amber-950/40 dark:text-amber-200"
                                          : "bg-emerald-600 text-white shadow-emerald-600/15 hover:bg-emerald-500"
                                }`}
                                title={
                                    isDrawingApproved
                                        ? "CAD drawing approved"
                                        : drawingRevisions.length > 0
                                          ? "View or upload next CAD drawing revision"
                                          : "Open CAD workspace and submit DWG / PDF files"
                                }
                            >
                                <span>📐</span>
                                <span>
                                    {isDrawingApproved
                                        ? "CAD Approved"
                                        : isDrawingRevisionRequested
                                          ? "Re-upload CAD Revision"
                                          : drawingRevisions.length > 0
                                            ? "Submit CAD Revision"
                                            : "Submit CAD Drawing"}
                                </span>
                            </button>
                        )}

                        {showGenericTaskProgressActions && (
                            <>
                                <button
                                    type="button"
                                    onClick={() => setShowProgressModal(true)}
                                    onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.04, y: -1 })}
                                    onMouseLeave={(e) => onPopLeave?.(e)}
                                    className="inline-flex items-center gap-1 whitespace-nowrap rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 shadow-2xs transition-colors hover:border-emerald-300 hover:bg-emerald-50/60 hover:text-emerald-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                                    title="Update task status, progress percentage, or remarks"
                                >
                                    <svg className="h-3 w-3 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                    </svg>
                                    <span>Update Status</span>
                                </button>
                                {!isTaskCompleted && (
                                    <button
                                        type="button"
                                        disabled={completingTask}
                                        onClick={handleMarkTaskComplete}
                                        onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.04, y: -1 })}
                                        onMouseLeave={(e) => onPopLeave?.(e)}
                                        className="inline-flex items-center gap-1 whitespace-nowrap rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white shadow-xs shadow-emerald-600/15 transition-colors hover:bg-emerald-500 disabled:opacity-60"
                                        title="Mark this task complete (100%)"
                                    >
                                        <svg className="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" d="M5 13l4 4L19 7" />
                                        </svg>
                                        <span>{completingTask ? "Completing..." : "Mark Complete"}</span>
                                    </button>
                                )}
                            </>
                        )}

                        {canTransferTask && (
                            <button
                                type="button"
                                onClick={() => setShowTransferModal(true)}
                                onMouseEnter={(e) => onPopEnter?.(e, { scale: 1.04, y: -1 })}
                                onMouseLeave={(e) => onPopLeave?.(e)}
                                className="inline-flex items-center gap-1 whitespace-nowrap rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white shadow-xs shadow-emerald-600/15 transition-colors hover:bg-emerald-500"
                                title={isDraftingAssigned ? "Re-assign or transfer this task to another team member" : "Assign or transfer this task to a project team member"}
                            >
                                <svg className="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                </svg>
                                <span>{isDraftingAssigned ? "Re-assign / Transfer" : "Assign / Transfer"}</span>
                            </button>
                        )}
                    </div>
                </div>

                {showChecklists && (
                    <div
                        ref={checklistDrawerRef}
                        className="mt-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-2.5 dark:border-slate-800 dark:bg-slate-900/60"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 pb-2 dark:border-slate-800">
                            <span className="text-[11px] font-bold text-slate-800 dark:text-slate-200">
                                Checklist Items ({completedChecklists}/{taskChecklists.length} completed)
                            </span>
                            {canManageChecklist && (
                                <button
                                    type="button"
                                    onClick={() => setShowAddChecklistModal(true)}
                                    className="text-[11px] font-semibold text-emerald-600 hover:text-emerald-500 dark:text-emerald-400"
                                >
                                    + Detailed Add with Photos
                                </button>
                            )}
                        </div>

                        {taskChecklists.length > 0 ? (
                            <div className="mt-2 space-y-1.5">
                                {taskChecklists.map((item) => (
                                    <div
                                        key={item.id}
                                        className={`et-checklist-item flex items-start justify-between gap-2 rounded-lg border p-2 text-[11px] transition ${
                                            item.is_completed
                                                ? "border-emerald-200 bg-emerald-50/40 dark:border-emerald-950 dark:bg-emerald-950/20"
                                                : "border-slate-200 bg-white hover:border-slate-300 dark:border-slate-700/80 dark:bg-slate-950"
                                        }`}
                                    >
                                        <div className="flex items-start gap-2.5 min-w-0 flex-1">
                                            <button
                                                type="button"
                                                disabled={!canToggleChecklist || togglingId === item.id}
                                                onClick={() => handleToggleChecklist(item)}
                                                className={`mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded border transition ${
                                                    item.is_completed
                                                        ? "border-emerald-600 bg-emerald-600 text-white"
                                                        : "border-slate-300 bg-white hover:border-emerald-500 dark:border-slate-600 dark:bg-slate-800"
                                                } ${!canToggleChecklist ? "cursor-default opacity-70" : "cursor-pointer"}`}
                                                title={
                                                    !canToggleChecklist
                                                        ? "View only"
                                                        : item.is_completed
                                                          ? "Click to reopen"
                                                          : "Click to mark completed"
                                                }
                                            >
                                                {item.is_completed ? (
                                                    <svg className="h-3 w-3 stroke-current stroke-2" viewBox="0 0 24 24" fill="none">
                                                        <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                ) : null}
                                            </button>
                                            <div className="min-w-0 flex-1">
                                                <p
                                                    className={`font-medium ${
                                                        item.is_completed
                                                            ? "text-slate-500 line-through dark:text-slate-400"
                                                            : "text-slate-800 dark:text-slate-100"
                                                    }`}
                                                >
                                                    {item.item_title}
                                                </p>
                                                <div className="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                                                    <span className="rounded bg-slate-100 px-1.5 py-0.5 font-medium dark:bg-slate-800">
                                                        Day {item.day_number || 1}
                                                    </span>
                                                    {item.assign_hours != null && item.assign_hours !== "" && (
                                                        <span className="rounded bg-amber-50 px-1.5 py-0.5 font-medium text-amber-700 dark:bg-amber-950/40 dark:text-amber-300">
                                                            ⏱ {item.assign_hours} hrs
                                                        </span>
                                                    )}
                                                    {item.notes ? <span className="truncate max-w-xs">• {item.notes}</span> : null}
                                                </div>
                                                {(item.image_url_1 || item.image_url_2) && (
                                                    <div className="mt-2 flex flex-wrap gap-1.5">
                                                        {item.image_url_1 && (
                                                            <button
                                                                type="button"
                                                                onClick={() => setPreviewImage(toSafePublicUrl(item.image_url_1))}
                                                                className="overflow-hidden rounded-md border border-slate-200 dark:border-slate-700"
                                                            >
                                                                <img
                                                                    src={toSafePublicUrl(item.image_url_1)}
                                                                    alt="Proof 1"
                                                                    className="h-10 w-10 object-cover hover:opacity-80"
                                                                />
                                                            </button>
                                                        )}
                                                        {item.image_url_2 && (
                                                            <button
                                                                type="button"
                                                                onClick={() => setPreviewImage(toSafePublicUrl(item.image_url_2))}
                                                                className="overflow-hidden rounded-md border border-slate-200 dark:border-slate-700"
                                                            >
                                                                <img
                                                                    src={toSafePublicUrl(item.image_url_2)}
                                                                    alt="Proof 2"
                                                                    className="h-10 w-10 object-cover hover:opacity-80"
                                                                />
                                                            </button>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-1.5 shrink-0">
                                            <span
                                                className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                                    item.is_completed
                                                        ? "bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300"
                                                        : "bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400"
                                                }`}
                                            >
                                                {item.is_completed ? "Done" : "Pending"}
                                            </span>
                                            {canDeleteChecklist && (
                                                <button
                                                    type="button"
                                                    onClick={() => handleDeleteChecklist(item)}
                                                    className="p-1 text-slate-400 hover:text-rose-600 dark:hover:text-rose-400"
                                                    title="Delete checklist item"
                                                >
                                                    ✕
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                No checklist items linked to this task yet.
                            </p>
                        )}

                        {canManageChecklist && (
                            <form onSubmit={handleQuickAdd} className="mt-3 flex flex-wrap sm:flex-nowrap items-center gap-2">
                                <input
                                    type="text"
                                    value={quickTitle}
                                    onChange={(e) => setQuickTitle(e.target.value)}
                                    placeholder="Type a checklist item & press Enter..."
                                    className="flex-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 shadow-2xs focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                />
                                <div className="flex items-center gap-1.5 shrink-0">
                                    <span className="text-[11px] font-medium text-slate-500">Day</span>
                                    <input
                                        type="number"
                                        min="1"
                                        max="366"
                                        value={quickDay}
                                        onChange={(e) => setQuickDay(e.target.value)}
                                        className="w-14 rounded-xl border border-slate-300 bg-white px-2 py-2 text-center text-xs text-slate-800 shadow-2xs dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={!quickTitle.trim() || isSubmittingQuick}
                                    className="rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500 disabled:opacity-50 shrink-0"
                                >
                                    {isSubmittingQuick ? "Adding..." : "+ Add Item"}
                                </button>
                            </form>
                        )}
                    </div>
                )}
            </div>

            {previewImage && (
                <Modal show={true} onClose={() => setPreviewImage(null)} zindex={60}>
                    <div className="p-4">
                        <div className="flex justify-end pb-2">
                            <button
                                type="button"
                                onClick={() => setPreviewImage(null)}
                                className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                            >
                                ✕
                            </button>
                        </div>
                        <img src={previewImage} alt="Task Proof" className="max-h-[75vh] w-full rounded-xl object-contain" />
                    </div>
                </Modal>
            )}

            {showDetailsModal && (
                <Modal show={true} onClose={() => setShowDetailsModal(false)} maxWidth="5xl" flush>
                    <div className="flex max-h-[88vh] flex-col overflow-hidden bg-white dark:bg-slate-900">
                        <div className="flex items-center justify-between border-b border-slate-200/80 px-6 py-4 dark:border-slate-800">
                            <div className="flex items-center gap-3">
                                <span className="rounded-lg bg-emerald-50 px-2.5 py-1 font-mono text-xs font-bold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                    {task.task_code}
                                </span>
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h3 className="text-base font-bold text-slate-900 dark:text-white">{task.title}</h3>
                                        <StatusBadge value={task.status} />
                                        {task.priority ? <StatusBadge value={task.priority} /> : null}
                                    </div>
                                    <p className="mt-0.5 text-xs text-slate-500">
                                        {isDriverTask ? "Driver Task Submission Details" : isSurveyorTask ? "Survey Task Submission Details" : "Task Submission Details"}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowDetailsModal(false)}
                                className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="flex-1 space-y-5 overflow-y-auto p-6 pb-14">
                            <div className="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 shadow-2xs dark:border-slate-800 dark:bg-slate-900/60">
                                <div className="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
                                    <div className="rounded-xl border border-slate-200/60 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                                        <p className="text-[11px] font-medium text-slate-400">Assigned Member</p>
                                        <p className="mt-1 font-semibold text-slate-800 dark:text-slate-200 truncate">{primaryAssignee}</p>
                                    </div>
                                    <div className="rounded-xl border border-slate-200/60 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                                        <p className="text-[11px] font-medium text-slate-400 flex items-center gap-1">
                                            <span>📅</span> Planned Schedule
                                        </p>
                                        <p className="mt-1 font-semibold text-slate-800 dark:text-slate-200">
                                            {formatDate(task.planned_start_date) || "TBD"} → {formatDate(task.planned_end_date) || "TBD"}
                                        </p>
                                    </div>
                                    <div className="rounded-xl border border-slate-200/60 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                                        <p className="text-[11px] font-medium text-slate-400 flex items-center gap-1">
                                            <span>📈</span> Progress
                                        </p>
                                        <p className="mt-1 font-semibold text-emerald-600 dark:text-emerald-400">{progress}%</p>
                                    </div>
                                    <div className="rounded-xl border border-slate-200/60 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                                        <p className="text-[11px] font-medium text-slate-400 flex items-center gap-1">
                                            <span>☑️</span> Checklists
                                        </p>
                                        <p className="mt-1 font-semibold text-emerald-600 dark:text-emerald-400">
                                            {completedChecklists} of {taskChecklists.length} done
                                        </p>
                                    </div>
                                </div>
                                {task.description && (
                                    <div className="mt-3 rounded-xl bg-white p-3 text-xs text-slate-700 dark:bg-slate-900 dark:text-slate-300 border border-slate-200/60 dark:border-slate-800">
                                        <span className="font-semibold text-slate-900 dark:text-white">Description: </span>
                                        {task.description}
                                    </div>
                                )}
                            </div>

                            {taskVisits.length > 0 ? (
                                <div ref={detailsModalListRef} className="space-y-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2.5">
                                        <h4 className="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 flex items-center gap-2">
                                            <span>📋</span>
                                            <span>
                                                {isDriverTask
                                                    ? `Submitted Trip & Field Reports (${taskVisits.length})`
                                                    : isSurveyorTask
                                                      ? `Submitted Survey Data & Field Reports (${taskVisits.length})`
                                                      : `Submitted Day Data & Field Reports (${taskVisits.length})`}
                                            </span>
                                        </h4>
                                        {taskVisits.length > 1 ? (
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {taskVisits.map((visitItem, idx) => (
                                                    <button
                                                        key={visitItem.id || idx}
                                                        type="button"
                                                        onClick={() => setActiveVisitTab(idx)}
                                                        className={`rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition ${
                                                            activeVisitTab === idx
                                                                ? "border-emerald-500 bg-emerald-600 text-white shadow-2xs"
                                                                : "border-slate-200 bg-white text-slate-600 hover:border-emerald-300 hover:text-emerald-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
                                                        }`}
                                                    >
                                                        Day {visitItem.day_number || idx + 1}
                                                        {idx === 0 ? " (Latest)" : ""}
                                                    </button>
                                                ))}
                                                <button
                                                    type="button"
                                                    onClick={() => setActiveVisitTab(activeVisitTab === "all" ? 0 : "all")}
                                                    className={`rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition ${
                                                        activeVisitTab === "all"
                                                            ? "border-emerald-500 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-200"
                                                            : "border-slate-200 bg-slate-50 text-slate-600 hover:border-emerald-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300"
                                                    }`}
                                                >
                                                    {activeVisitTab === "all" ? "Single Day View" : `View All Days (${taskVisits.length})`}
                                                </button>
                                            </div>
                                        ) : (
                                            <span className="text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                                                Latest: Day {taskVisits[0]?.day_number || 1}
                                            </span>
                                        )}
                                    </div>

                                    {(() => {
                                        const safeVisitIndex = Math.min(Number(activeVisitTab) || 0, Math.max(0, taskVisits.length - 1));
                                        const visibleVisits = activeVisitTab === "all" ? taskVisits : taskVisits.slice(safeVisitIndex, safeVisitIndex + 1);

                                        return visibleVisits.map((v, vIdx) => {
                                            const gpsStatus = resolveGpsLocationStatus(v);
                                            const visitSubmitter =
                                                v.checked_in_by?.name ||
                                                (isDriverTask ? "Driver" : isSurveyorTask ? "Field Surveyor" : "Team Member");
                                            const visitTimestamp = formatDateTime(v.updated_at || v.created_at) || "N/A";
                                            const hasElevation = v.elevation_m != null;
                                            const hasDistance = v.distance_covered_m != null;
                                            const hasPoints = v.total_points_captured != null;
                                            const hasSurveyData = hasElevation || hasDistance || hasPoints;
                                            const docHref = toSafePublicUrl(v.file_path);
                                            const safePhotos = (Array.isArray(v.photos) ? v.photos : [])
                                                .map((item) => toSafePublicUrl(typeof item === "string" ? item : item?.url || item?.path || ""))
                                                .filter(Boolean);

                                            return (
                                                <div
                                                    key={v.id || vIdx}
                                                    className="submission-visit-card rounded-2xl border border-slate-200 bg-slate-50/70 p-5 shadow-xs dark:border-slate-800 dark:bg-slate-950"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 pb-3 dark:border-slate-800">
                                                        <div className="flex items-center gap-3">
                                                            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300 font-bold text-sm">
                                                                {(v.checked_in_by?.name || (isDriverTask ? "D" : isSurveyorTask ? "S" : "M"))
                                                                    .charAt(0)
                                                                    .toUpperCase()}
                                                            </div>
                                                            <div>
                                                                <span className="font-bold text-emerald-600 dark:text-emerald-400">
                                                                    Day {v.day_number || 1}{" "}
                                                                    {isDriverTask ? "Driver Trip Update" : isSurveyorTask ? "Survey Update" : "Task Update"}
                                                                </span>
                                                                <p className="text-xs text-slate-500">
                                                                    Submitted by <span className="font-semibold text-slate-700 dark:text-slate-300">{visitSubmitter}</span> •{" "}
                                                                    {visitTimestamp}
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <span
                                                                className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                                    Number(v.status) === 2 || v.status_key === "approved"
                                                                        ? "bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300"
                                                                        : Number(v.status) === 3 || v.status_key === "rejected"
                                                                          ? "bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300"
                                                                          : "bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300"
                                                                }`}
                                                            >
                                                                {v.status_label || (Number(v.status) === 2 ? "Approved" : "Submitted for Review")}
                                                            </span>
                                                            {gpsStatus.hasCoords && (
                                                                <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${gpsStatus.badgeClass}`}>
                                                                    <span className={`h-1.5 w-1.5 rounded-full ${gpsStatus.dotClass}`} />
                                                                    {gpsStatus.label}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>

                                                    {hasSurveyData && (
                                                        <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                                                            <div className="rounded-xl border border-slate-200/80 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                                                                <p className="text-[11px] font-medium text-slate-400">Day Scheduled</p>
                                                                <p className="mt-1 text-base font-bold text-slate-900 dark:text-white">Day {v.day_number || 1}</p>
                                                            </div>
                                                            <div className="rounded-xl border border-slate-200/80 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                                                                <p className="text-[11px] font-medium text-slate-400">Elevation</p>
                                                                <p className="mt-1 text-base font-bold text-slate-900 dark:text-white">{hasElevation ? `${v.elevation_m} m` : "—"}</p>
                                                            </div>
                                                            <div className="rounded-xl border border-slate-200/80 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                                                                <p className="text-[11px] font-medium text-slate-400">Distance Covered</p>
                                                                <p className="mt-1 text-base font-bold text-slate-900 dark:text-white">{hasDistance ? `${v.distance_covered_m} m` : "—"}</p>
                                                            </div>
                                                            <div className="rounded-xl border border-slate-200/80 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                                                                <p className="text-[11px] font-medium text-slate-400">Points Captured</p>
                                                                <p className="mt-1 text-base font-bold text-emerald-600 dark:text-emerald-400 truncate">
                                                                    {hasPoints ? v.total_points_captured : "—"}
                                                                </p>
                                                            </div>
                                                        </div>
                                                    )}

                                                    {(v.check_in_latitude || v.check_in_longitude) && (
                                                        <ExpandableLocationMapCard
                                                            className="task-submission-coords mt-4"
                                                            latitude={v.check_in_latitude}
                                                            longitude={v.check_in_longitude}
                                                            gpsDistanceMeters={v.gps_distance_meters}
                                                            gpsVerified={v.gps_verified}
                                                            title={`Day ${v.day_number || 1} ${isDriverTask ? "Trip Location" : "Field Location"}`}
                                                            subtitle={`${task.task_code ? `${task.task_code} • ` : ""}${task.title || "Submission Pin"}`}
                                                            submittedBy={visitSubmitter}
                                                            timestamp={visitTimestamp}
                                                            compactHeight={170}
                                                        />
                                                    )}

                                                    {(v.remarks || v.notes) && (
                                                        <div className="mt-4 space-y-2.5">
                                                            {v.remarks && (
                                                                <div className="rounded-xl bg-amber-50/70 p-3 text-xs dark:bg-amber-950/20">
                                                                    <p className="font-semibold text-amber-900 dark:text-amber-200">
                                                                        {isDriverTask ? "Driver / Trip Remarks" : isSurveyorTask ? "Survey Remarks" : "Task Remarks"}
                                                                    </p>
                                                                    <p className="mt-1 text-slate-700 dark:text-slate-300 whitespace-pre-wrap">{v.remarks}</p>
                                                                </div>
                                                            )}
                                                            {v.notes && <FieldNotesDisplay notes={v.notes} hideRemarks={Boolean(v.remarks)} />}
                                                        </div>
                                                    )}

                                                    {(docHref || safePhotos.length > 0) && (
                                                        <div className={`mt-4 grid gap-4 ${docHref && safePhotos.length > 0 ? "lg:grid-cols-2 items-start" : ""}`}>
                                                            {docHref && (
                                                                <div className="rounded-xl border border-slate-200 bg-white p-3.5 dark:border-slate-800 dark:bg-slate-900">
                                                                    <p className="text-xs font-bold text-slate-700 dark:text-slate-300">
                                                                        {isDriverTask ? "Attached Trip & Vehicle Documents" : isSurveyorTask ? "Attached Survey Files & Reports" : "Attached Task Files & Reports"}
                                                                    </p>
                                                                    <div className="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                                                                        <div className="flex items-center gap-2 min-w-0">
                                                                            <span className="text-lg shrink-0">📄</span>
                                                                            <span className="text-xs font-medium text-slate-800 dark:text-slate-200 truncate">
                                                                                {String(v.file_path).split("/").pop() || "Attached Report"}
                                                                            </span>
                                                                        </div>
                                                                        <a
                                                                            href={docHref}
                                                                            target="_blank"
                                                                            rel="noreferrer noopener"
                                                                            className="shrink-0 inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-900/30 dark:text-emerald-300"
                                                                        >
                                                                            <span>Download / View File</span>
                                                                            <span>↓</span>
                                                                        </a>
                                                                    </div>
                                                                </div>
                                                            )}

                                                            {safePhotos.length > 0 && (
                                                                <div className="rounded-xl border border-slate-200 bg-white p-3.5 dark:border-slate-800 dark:bg-slate-900">
                                                                    <p className="text-xs font-bold text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
                                                                        <span>📸</span>
                                                                        <span>
                                                                            {isDriverTask ? "Driver Trip & Delivery Proof Photos" : isSurveyorTask ? "Site Survey Proof Photos" : "Task Proof Photos"} ({safePhotos.length})
                                                                        </span>
                                                                    </p>
                                                                    <div className="proof-photos-container mt-2.5 flex flex-wrap gap-3">
                                                                        {safePhotos.map((photoHref, pIdx) => (
                                                                            <button
                                                                                key={pIdx}
                                                                                type="button"
                                                                                onClick={() => setPreviewImage(photoHref)}
                                                                                className="group relative h-28 w-44 overflow-hidden rounded-xl border border-slate-200 bg-slate-100 shadow-2xs transition hover:scale-[1.02] hover:border-emerald-400 dark:border-slate-700 dark:bg-slate-900"
                                                                            >
                                                                                <img src={photoHref} alt={`Proof ${pIdx + 1}`} className="h-full w-full object-cover" />
                                                                                <span className="absolute inset-0 flex items-center justify-center bg-black/40 opacity-0 transition group-hover:opacity-100 text-white text-xs font-semibold">
                                                                                    🔍 Zoom
                                                                                </span>
                                                                            </button>
                                                                        ))}
                                                                    </div>
                                                                </div>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        });
                                    })()}
                                </div>
                            ) : (
                                <div className="rounded-2xl border-2 border-dashed border-slate-200 p-8 text-center dark:border-slate-800">
                                    <span className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-50 text-2xl dark:bg-amber-950/40">
                                        📋
                                    </span>
                                    <h4 className="mt-3 text-sm font-bold text-slate-900 dark:text-white">
                                        {isDriverTask ? "No Driver Submissions Yet" : isSurveyorTask ? "No Survey Submissions Yet" : "No Task Submissions Yet"}
                                    </h4>
                                    <p className="mt-1 max-w-md mx-auto text-xs text-slate-500">
                                        Submission details, GPS coordinates, field reports, and proof photos will appear here once submitted.
                                    </p>
                                </div>
                            )}

                            {taskChecklists.length > 0 && (() => {
                                const isChecklistsOpen = showModalChecklists ?? (completedChecklists < taskChecklists.length);
                                return (
                                    <div className="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 dark:border-slate-800 dark:bg-slate-950">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2">
                                                <h4 className="text-xs font-bold text-slate-800 dark:text-slate-200">
                                                    Task Checklists ({completedChecklists} of {taskChecklists.length} done)
                                                </h4>
                                                <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">
                                                    {progress}% Complete
                                                </span>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setShowModalChecklists((prev) => !(prev ?? (completedChecklists < taskChecklists.length)))
                                                }
                                                className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-600 hover:bg-emerald-50 dark:border-slate-700 dark:bg-slate-900 dark:text-emerald-400"
                                            >
                                                <span>{isChecklistsOpen ? "Hide Items" : `View Items (${taskChecklists.length})`}</span>
                                                <span>{isChecklistsOpen ? "▴" : "▾"}</span>
                                            </button>
                                        </div>

                                        {isChecklistsOpen && (
                                            <div className="mt-3 grid gap-2 sm:grid-cols-2 border-t border-slate-200/80 pt-3 dark:border-slate-800">
                                                {taskChecklists.map((c) => (
                                                    <div
                                                        key={c.id}
                                                        className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-white px-3 py-2 text-xs dark:border-slate-800 dark:bg-slate-900"
                                                    >
                                                        <div className="flex items-center gap-2 min-w-0">
                                                            <button
                                                                type="button"
                                                                disabled={!canToggleChecklist || togglingId === c.id}
                                                                onClick={() => handleToggleChecklist(c)}
                                                                className={`flex h-4 w-4 shrink-0 items-center justify-center rounded border transition ${
                                                                    c.is_completed
                                                                        ? "border-emerald-600 bg-emerald-600 text-white"
                                                                        : "border-slate-300 bg-white hover:border-emerald-500 dark:border-slate-600 dark:bg-slate-800"
                                                                } ${!canToggleChecklist ? "cursor-default opacity-70" : "cursor-pointer"}`}
                                                                title={!canToggleChecklist ? "View only" : c.is_completed ? "Click to reopen" : "Click to mark completed"}
                                                            >
                                                                {c.is_completed ? "✓" : ""}
                                                            </button>
                                                            <span className={`font-medium truncate ${c.is_completed ? "line-through text-slate-400" : "text-slate-800 dark:text-slate-200"}`}>
                                                                {c.item_title}
                                                            </span>
                                                        </div>
                                                        <span
                                                            className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                                                c.is_completed
                                                                    ? "bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300"
                                                                    : "bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400"
                                                            }`}
                                                        >
                                                            {c.is_completed ? "Done" : "Pending"}
                                                        </span>
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                );
                            })()}

                            {(isDraftingAssigned || drawingRevisions.length > 0 || isCurrentUserDraftPerson) && (
                                <div
                                    ref={draftWorkspaceRef}
                                    className="rounded-2xl border-2 border-emerald-200 bg-emerald-50/40 p-5 dark:border-emerald-900/60 dark:bg-emerald-950/20 shadow-sm"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-emerald-100 pb-3 dark:border-emerald-900/60">
                                        <div className="flex items-center gap-2">
                                            <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-600 text-base text-white shadow-xs">
                                                📐
                                            </span>
                                            <div>
                                                <h4 className="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">
                                                    Drafting & CAD Drawing Workspace
                                                </h4>
                                                <p className="text-[11px] text-slate-500 dark:text-slate-400">
                                                    {assignedDraftPerson ? (
                                                        <span>
                                                            Assigned Draft Person:{" "}
                                                            <strong className="text-emerald-700 dark:text-emerald-300">{assignedDraftPerson.name}</strong>
                                                        </span>
                                                    ) : isCurrentUserDraftPerson ? (
                                                        <span>
                                                            Assigned Draft Person:{" "}
                                                            <strong className="text-emerald-700 dark:text-emerald-300">{currentUser?.name || "You"}</strong>
                                                        </span>
                                                    ) : (
                                                        <span>Drafting job linked to this task</span>
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            {canUploadCadDrawing && (
                                                <button
                                                    type="button"
                                                    onClick={() => setShowDraftUploadSection(!shouldShowDraftUploadForm)}
                                                    className="inline-flex items-center gap-1 rounded-lg border border-emerald-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-700 shadow-2xs hover:bg-emerald-50 dark:border-emerald-800 dark:bg-slate-900 dark:text-emerald-300"
                                                >
                                                    <span>{shouldShowDraftUploadForm ? "Hide CAD Form" : "+ Upload CAD Drawing"}</span>
                                                </button>
                                            )}
                                            {String(auth?.guard || "").toLowerCase() === "superadmin" && canAssignApprovalAdmin && taskDraftingJob && companyApprovalAdmins.length > 0 && !isDrawingApproved && (
                                                <AssignApprovalAdminButton
                                                    projectId={project.id}
                                                    draftingJob={taskDraftingJob}
                                                    latestRevision={latestRevision}
                                                    pendingApproval={latestPendingApproval}
                                                    companyAdmins={companyApprovalAdmins}
                                                    routeName="member.construction.projects.drawing-approvals.assign-admin"
                                                    authorized={canAssignApprovalAdmin}
                                                />
                                            )}
                                            {isDrawingApproved ? (
                                                <span className="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                                                    ✓ CAD Drawing Approved
                                                </span>
                                            ) : isDrawingRevisionRequested ? (
                                                <span className="rounded-full bg-rose-100 px-2.5 py-1 text-[11px] font-bold text-rose-800 dark:bg-rose-950 dark:text-rose-200">
                                                    ↺ Revision Requested
                                                </span>
                                            ) : isDrawingSubmitted ? (
                                                <span className="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                                                    ⏳ Pending CAD Approval
                                                </span>
                                            ) : (
                                                <span className="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                                                    Drafting In Progress
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    {isDrawingRevisionRequested && (taskDraftingJob?.rejection_reason || latestPendingApproval?.remarks) && (
                                        <div className="mt-3 rounded-xl border border-rose-200 bg-rose-50/80 p-3 text-xs text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-200">
                                            <p className="font-bold">Revision Remarks from Reviewer:</p>
                                            <p className="mt-1">{taskDraftingJob?.rejection_reason || latestPendingApproval?.remarks}</p>
                                        </div>
                                    )}

                                    {shouldShowDraftUploadForm && (
                                        <form
                                            id={`cad-upload-form-${task.id}`}
                                            onSubmit={handleDraftSubmit}
                                            className="mt-4 space-y-3 rounded-xl border border-emerald-200/80 bg-white p-4 shadow-2xs dark:border-emerald-900/60 dark:bg-slate-900"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5 dark:border-slate-800">
                                                <div>
                                                    <h5 className="text-xs font-bold text-slate-900 dark:text-white">
                                                        Submit CAD Drawing Files (DWG / PDF / Image)
                                                    </h5>
                                                    <p className="text-[11px] text-slate-500 dark:text-slate-400">
                                                        Upload CAD drawings and site layout details based on the completed survey submission.
                                                    </p>
                                                </div>
                                                {(taskVisits.length > 0 || isSurveyorTask) && (
                                                    <button
                                                        type="button"
                                                        onClick={() => setShowClarificationBox((prev) => !prev)}
                                                        className="rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800 hover:bg-amber-100 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-300"
                                                    >
                                                        {showClarificationBox ? "Hide Clarification Box" : "Request Clarification from Surveyor"}
                                                    </button>
                                                )}
                                            </div>

                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        Drawing Title
                                                    </label>
                                                    <input
                                                        type="text"
                                                        value={draftUploadForm.data.drawing_title}
                                                        onChange={(e) => draftUploadForm.setData("drawing_title", e.target.value)}
                                                        placeholder="e.g. Plot Topographic & Boundary CAD"
                                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    />
                                                </div>
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        Drawing No. <span className="text-rose-500">*</span>
                                                    </label>
                                                    <input
                                                        type="text"
                                                        required
                                                        value={draftUploadForm.data.drawing_no}
                                                        onChange={(e) => draftUploadForm.setData("drawing_no", e.target.value)}
                                                        placeholder="e.g. DWG-001"
                                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    />
                                                    {draftUploadForm.errors?.drawing_no && (
                                                        <p className="mt-1 text-[11px] font-medium text-rose-600">{draftUploadForm.errors.drawing_no}</p>
                                                    )}
                                                </div>
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        Drawing Type <span className="text-rose-500">*</span>
                                                    </label>
                                                    <select
                                                        required
                                                        value={draftUploadForm.data.drawing_type}
                                                        onChange={(e) => draftUploadForm.setData("drawing_type", e.target.value)}
                                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    >
                                                        <option value="Architectural Plan / CAD">Architectural Plan / CAD</option>
                                                        <option value="Topographic Survey Map">Topographic Survey Map</option>
                                                        <option value="Boundary & Plot Layout">Boundary & Plot Layout</option>
                                                        <option value="Structural Layout">Structural Layout</option>
                                                        <option value="Working Drawing">Working Drawing</option>
                                                        <option value="As-Built Drawing">As-Built Drawing</option>
                                                    </select>
                                                    {draftUploadForm.errors?.drawing_type && (
                                                        <p className="mt-1 text-[11px] font-medium text-rose-600">{draftUploadForm.errors.drawing_type}</p>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        Khasra No.
                                                    </label>
                                                    <input
                                                        type="text"
                                                        value={draftUploadForm.data.khasra_number}
                                                        onChange={(e) => draftUploadForm.setData("khasra_number", e.target.value)}
                                                        placeholder="e.g. KH-104/2"
                                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    />
                                                </div>
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        Site Area
                                                    </label>
                                                    <input
                                                        type="text"
                                                        value={draftUploadForm.data.site_area}
                                                        onChange={(e) => draftUploadForm.setData("site_area", e.target.value)}
                                                        placeholder="e.g. 2400 sq.ft"
                                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    />
                                                </div>
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        Revision No.
                                                    </label>
                                                    <input
                                                        type="number"
                                                        min="1"
                                                        value={draftUploadForm.data.revision_no}
                                                        onChange={(e) => draftUploadForm.setData("revision_no", e.target.value)}
                                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    />
                                                </div>
                                            </div>

                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        DWG / CAD File
                                                    </label>
                                                    <input
                                                        type="file"
                                                        accept=".dwg,.dxf,.cad,.pdf,.png,.jpg,.jpeg,.webp,.zip"
                                                        onChange={(e) => draftUploadForm.setData("dwg_file", e.target.files?.[0] || null)}
                                                        className="mt-1 block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-2.5 file:py-1.5 file:text-xs file:font-semibold file:text-emerald-700 hover:file:bg-emerald-100 dark:text-slate-300 dark:file:bg-emerald-950/60 dark:file:text-emerald-300"
                                                    />
                                                    {draftUploadForm.errors?.dwg_file && (
                                                        <p className="mt-1 text-[11px] font-medium text-rose-600">{draftUploadForm.errors.dwg_file}</p>
                                                    )}
                                                </div>
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        PDF / Preview Sheet
                                                    </label>
                                                    <input
                                                        type="file"
                                                        accept=".pdf,.png,.jpg,.jpeg,.webp"
                                                        onChange={(e) => draftUploadForm.setData("pdf_file", e.target.files?.[0] || null)}
                                                        className="mt-1 block w-full text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-2.5 file:py-1.5 file:text-xs file:font-semibold file:text-emerald-700 hover:file:bg-emerald-100 dark:text-slate-300 dark:file:bg-emerald-950/60 dark:file:text-emerald-300"
                                                    />
                                                    {draftUploadForm.errors?.pdf_file && (
                                                        <p className="mt-1 text-[11px] font-medium text-rose-600">{draftUploadForm.errors.pdf_file}</p>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        Scope of Work Summary
                                                    </label>
                                                    <textarea
                                                        rows={2}
                                                        value={draftUploadForm.data.scope_of_work}
                                                        onChange={(e) => draftUploadForm.setData("scope_of_work", e.target.value)}
                                                        placeholder="Measured boundary, setbacks, levels..."
                                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    />
                                                </div>
                                                <div>
                                                    <label className="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                        Changes Made / Drafting Notes
                                                    </label>
                                                    <textarea
                                                        rows={2}
                                                        value={draftUploadForm.data.changes_made}
                                                        onChange={(e) => draftUploadForm.setData("changes_made", e.target.value)}
                                                        placeholder="Summary of CAD preparation or updates..."
                                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    />
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 pt-2.5 dark:border-slate-800">
                                                {shouldShowDraftUploadForm && drawingRevisions.length > 0 && !isDrawingRevisionRequested && (
                                                    <button
                                                        type="button"
                                                        onClick={() => setShowDraftUploadSection(false)}
                                                        className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                                                    >
                                                        Cancel
                                                    </button>
                                                )}
                                                <button
                                                    type="submit"
                                                    disabled={draftUploadForm.processing}
                                                    className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500 disabled:opacity-60"
                                                >
                                                    {draftUploadForm.processing ? "Uploading Drawing..." : "Submit CAD Drawing for Approval ➔"}
                                                </button>
                                            </div>
                                        </form>
                                    )}

                                    {showClarificationBox && (
                                        <form
                                            onSubmit={handleRequestClarification}
                                            className="mt-3 space-y-2.5 rounded-xl border border-amber-200 bg-amber-50/70 p-3.5 dark:border-amber-900/60 dark:bg-amber-950/30"
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <h5 className="text-xs font-bold text-amber-900 dark:text-amber-200">
                                                    Request Survey Clarification / Revision from Surveyor
                                                </h5>
                                                <button
                                                    type="button"
                                                    onClick={() => setShowClarificationBox(false)}
                                                    className="text-xs text-amber-700 hover:text-amber-900 dark:text-amber-300"
                                                >
                                                    ✕
                                                </button>
                                            </div>
                                            <textarea
                                                rows={2}
                                                required
                                                value={clarificationRemarks}
                                                onChange={(e) => setClarificationRemarks(e.target.value)}
                                                placeholder="Describe missing measurements, boundary doubts, or survey photo clarification needed..."
                                                className="w-full rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-amber-500 focus:ring-amber-500 dark:border-amber-800 dark:bg-slate-900 dark:text-white"
                                            />
                                            <div className="flex justify-end gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => setShowClarificationBox(false)}
                                                    className="rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-800 dark:border-amber-800 dark:bg-slate-900 dark:text-amber-200"
                                                >
                                                    Cancel
                                                </button>
                                                <button
                                                    type="submit"
                                                    disabled={submittingClarification}
                                                    className="rounded-lg bg-amber-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-amber-500 disabled:opacity-60"
                                                >
                                                    {submittingClarification ? "Sending..." : "Send to Surveyor"}
                                                </button>
                                            </div>
                                        </form>
                                    )}

                                    {drawingRevisions.length > 0 ? (
                                        <div className="mt-3.5 space-y-2.5">
                                            {drawingRevisions.map((rev) => {
                                                const dwgDoc = rev.dwg_document || rev.dwgDocument;
                                                const pdfDoc = rev.pdf_document || rev.pdfDocument;
                                                const dwgHref = resolveDocumentUrl(dwgDoc, rev.dwg_file_path || rev.dwg_url, docViewRoute);
                                                const dwgDownloadHref =
                                                    canViewDocuments && dwgDoc?.id
                                                        ? route("member.construction.documents.download", dwgDoc.id)
                                                        : dwgHref;
                                                const pdfHref = resolveDocumentUrl(
                                                    pdfDoc,
                                                    rev.pdf_file_path || rev.pdf_url || (!dwgHref ? rev.preview_image_path : null),
                                                    docViewRoute
                                                );
                                                const pdfIsImage = isImageDocument(pdfDoc, pdfHref);
                                                const rawDrawingType = String(rev.drawing_type || "").trim();
                                                const formattedDrawingType = rawDrawingType
                                                    ? (rawDrawingType.includes(" ")
                                                        ? rawDrawingType
                                                        : rawDrawingType
                                                              .replace(/[_-]+/g, " ")
                                                              .replace(/\b\w/g, (c) => c.toUpperCase()))
                                                    : "CAD Layout";
                                                const khasraNumber =
                                                    rev.khasra_number ||
                                                    taskDraftingJob?.khasra_number ||
                                                    project?.khasra_number ||
                                                    task?.khasra_number ||
                                                    "";
                                                const siteArea =
                                                    rev.site_area ||
                                                    taskDraftingJob?.site_area ||
                                                    project?.site_area ||
                                                    task?.site_area ||
                                                    "";
                                                const scopeOfWork =
                                                    rev.scope_of_work ||
                                                    taskDraftingJob?.scope_of_work ||
                                                    project?.scope_of_work ||
                                                    task?.scope_of_work ||
                                                    "";
                                                const notesParts = [rev.changes_made, rev.notes]
                                                    .map((v) => String(v || "").trim())
                                                    .filter(Boolean);
                                                const notesText = [...new Set(notesParts)].join(" — ");
                                                const hasFiles = Boolean(dwgHref || dwgDownloadHref || pdfHref);

                                                return (
                                                    <div
                                                        key={rev.id}
                                                        className="rounded-xl border border-emerald-200/80 bg-white p-3.5 shadow-2xs dark:border-emerald-900/50 dark:bg-slate-900"
                                                    >
                                                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5 dark:border-slate-800">
                                                            <div className="flex min-w-0 flex-wrap items-center gap-2">
                                                                <span className="rounded-md bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                                                                    Rev #{rev.revision_no || 1}
                                                                </span>
                                                                <span className="text-xs text-slate-600 dark:text-slate-300">
                                                                    <span className="font-medium text-slate-500 dark:text-slate-400">Drawing No.:</span>{" "}
                                                                    <strong className="font-bold text-slate-900 dark:text-white">
                                                                        {rev.drawing_no || "—"}
                                                                    </strong>
                                                                </span>
                                                                <StatusBadge value={rev.status || "submitted"} />
                                                            </div>
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                {dwgDownloadHref && (
                                                                    <a
                                                                        href={dwgDownloadHref}
                                                                        target="_blank"
                                                                        rel="noreferrer noopener"
                                                                        download={dwgDoc?.original_name || true}
                                                                        className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                                                                    >
                                                                        📥 Download CAD File
                                                                    </a>
                                                                )}
                                                                {pdfHref && (
                                                                    <a
                                                                        href={pdfHref}
                                                                        target="_blank"
                                                                        rel="noreferrer noopener"
                                                                        className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                                                                    >
                                                                        {pdfIsImage ? "🖼️ View Sheet Image" : "📄 View PDF Sheet"}
                                                                    </a>
                                                                )}
                                                                {!hasFiles && (
                                                                    <span className="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                                                        No files attached
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>

                                                        <div className="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-3">
                                                            <div className="rounded-lg border border-slate-100 bg-slate-50/70 px-2.5 py-2 dark:border-slate-800 dark:bg-slate-950/60">
                                                                <p className="text-[10px] font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">
                                                                    Drawing Type
                                                                </p>
                                                                <p className="mt-0.5 break-words text-xs font-semibold text-slate-800 dark:text-slate-100">
                                                                    {formattedDrawingType}
                                                                </p>
                                                            </div>
                                                            <div className="rounded-lg border border-slate-100 bg-slate-50/70 px-2.5 py-2 dark:border-slate-800 dark:bg-slate-950/60">
                                                                <p className="text-[10px] font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">
                                                                    Khasra Number
                                                                </p>
                                                                <p className="mt-0.5 break-words text-xs font-semibold text-slate-800 dark:text-slate-100">
                                                                    {khasraNumber || "—"}
                                                                </p>
                                                            </div>
                                                            <div className="rounded-lg border border-slate-100 bg-slate-50/70 px-2.5 py-2 dark:border-slate-800 dark:bg-slate-950/60">
                                                                <p className="text-[10px] font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">
                                                                    Site Area
                                                                </p>
                                                                <p className="mt-0.5 break-words text-xs font-semibold text-slate-800 dark:text-slate-100">
                                                                    {siteArea || "—"}
                                                                </p>
                                                            </div>
                                                        </div>

                                                        {(scopeOfWork || notesText) && (
                                                            <div className="mt-2 space-y-1.5">
                                                                {scopeOfWork && (
                                                                    <div className="rounded-lg border border-slate-100 bg-slate-50/50 px-2.5 py-1.5 text-xs text-slate-700 dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-200">
                                                                        <span className="font-semibold text-slate-500 dark:text-slate-400">Scope of Work:</span>{" "}
                                                                        <span className="break-words">{scopeOfWork}</span>
                                                                    </div>
                                                                )}
                                                                {notesText && (
                                                                    <div className="rounded-lg border border-slate-100 bg-slate-50/50 px-2.5 py-1.5 text-xs text-slate-700 dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-200">
                                                                        <span className="font-semibold text-slate-500 dark:text-slate-400">Drafting Notes:</span>{" "}
                                                                        <span className="break-words">{notesText}</span>
                                                                    </div>
                                                                )}
                                                            </div>
                                                        )}

                                                        <div className="mt-2.5 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2 text-[11px] text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                                            <span>
                                                                <span className="font-medium text-slate-400 dark:text-slate-500">Uploaded:</span>{" "}
                                                                {rev.uploaded_at ? formatDate(rev.uploaded_at) : "Recently"}
                                                            </span>
                                                            {rev.uploaded_by?.name && (
                                                                <span>
                                                                    <span className="font-medium text-slate-400 dark:text-slate-500">Uploaded By:</span>{" "}
                                                                    <strong className="font-semibold text-slate-700 dark:text-slate-200">
                                                                        {rev.uploaded_by.name}
                                                                    </strong>
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    ) : !shouldShowDraftUploadForm ? (
                                        <p className="mt-3 text-xs text-slate-500 dark:text-slate-400">
                                            No drawing revisions uploaded yet.
                                        </p>
                                    ) : null}

                                    {canApproveCadDrawing && (isDrawingSubmitted || isDrawingRevisionRequested) && (
                                        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/80 px-4 py-3 dark:border-amber-900/60 dark:bg-amber-950/30">
                                            <div>
                                                <p className="text-xs font-bold text-amber-900 dark:text-amber-200">
                                                    CAD Drawing Review & Approval Action
                                                </p>
                                                <p className="text-[11px] text-amber-700 dark:text-amber-300">
                                                    Review the uploaded drawing sheets to approve or request a revision.
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => openCadReview("revision_requested")}
                                                    className="rounded-xl border border-rose-300 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:bg-slate-900 dark:text-rose-300"
                                                >
                                                    ↺ Request Drawing Revision
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openCadReview("approved")}
                                                    className="rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500"
                                                >
                                                    ✓ Approve CAD Drawing & Advance Stage
                                                </button>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>

                        {(isCurrentUserDraftPerson || showGenericTaskProgressActions) && (
                            <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 px-6 py-3.5 bg-slate-50/70 dark:border-slate-800 dark:bg-slate-900/60">
                                {isCurrentUserDraftPerson ? (
                                    <>
                                        <div className="flex items-center gap-3">
                                            <button
                                                type="button"
                                                onClick={() => setShowDetailsModal(false)}
                                                className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                                            >
                                                Close
                                            </button>
                                            <span className="text-xs text-slate-500 dark:text-slate-400">
                                                {drawingRevisions.length > 0
                                                    ? `${drawingRevisions.length} CAD revision${drawingRevisions.length > 1 ? "s" : ""} uploaded`
                                                    : "Ready for CAD Drawing upload"}
                                            </span>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            {!isDrawingApproved && !shouldShowDraftUploadForm && !showClarificationBox && (taskVisits.length > 0 || isSurveyorTask) && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setShowClarificationBox(true);
                                                        draftWorkspaceRef.current?.scrollIntoView({ behavior: "smooth", block: "center" });
                                                    }}
                                                    className="rounded-xl border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300"
                                                >
                                                    Need Survey Clarification?
                                                </button>
                                            )}
                                            {isDrawingApproved ? (
                                                <span className="rounded-xl bg-emerald-100 px-3.5 py-1.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                                                    ✓ CAD Drawing Approved
                                                </span>
                                            ) : !shouldShowDraftUploadForm && canUploadCadDrawing ? (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setShowDraftUploadSection(true);
                                                        draftWorkspaceRef.current?.scrollIntoView({ behavior: "smooth", block: "center" });
                                                    }}
                                                    className="rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500"
                                                >
                                                    Upload & Submit CAD Drawing ➔
                                                </button>
                                            ) : null}
                                        </div>
                                    </>
                                ) : (
                                    <>
                                        <span className="text-xs text-slate-500 dark:text-slate-400">
                                            Task progress: <strong className="text-slate-800 dark:text-slate-200">{progress}%</strong>
                                        </span>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setShowDetailsModal(false);
                                                    setShowProgressModal(true);
                                                }}
                                                className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                                            >
                                                Update Status & Progress
                                            </button>
                                            {!isTaskCompleted && (
                                                <button
                                                    type="button"
                                                    disabled={completingTask}
                                                    onClick={() => {
                                                        setShowDetailsModal(false);
                                                        handleMarkTaskComplete();
                                                    }}
                                                    className="rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500 disabled:opacity-60"
                                                >
                                                    {completingTask ? "Completing..." : "✓ Mark Task Complete"}
                                                </button>
                                            )}
                                        </div>
                                    </>
                                )}
                            </div>
                        )}
                    </div>
                </Modal>
            )}

            {showProgressModal && (
                <Modal show={true} onClose={() => setShowProgressModal(false)} maxWidth="md">
                    <form onSubmit={handleSubmitProgress} className="p-6">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-3 dark:border-slate-800">
                            <div>
                                <h3 className="text-base font-bold text-slate-900 dark:text-white">
                                    Update Task Progress & Status
                                </h3>
                                <p className="mt-0.5 text-xs text-slate-500">
                                    {task.task_code} • {task.title}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowProgressModal(false)}
                                className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="mt-4 space-y-4">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Task Status
                                </label>
                                <select
                                    value={progressForm.data.status}
                                    onChange={(e) => {
                                        const nextStatus = e.target.value;
                                        progressForm.setData((prev) => ({
                                            ...prev,
                                            status: nextStatus,
                                            progress_percent: nextStatus === "completed" ? 100 : prev.progress_percent,
                                        }));
                                    }}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                >
                                    <option value="planned">Planned</option>
                                    <option value="in_progress">In Progress</option>
                                    <option value="completed">Completed</option>
                                    <option value="blocked">Blocked</option>
                                </select>
                            </div>

                            <div>
                                <div className="flex items-center justify-between text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    <label>Progress %</label>
                                    <span className="font-mono text-emerald-700 dark:text-emerald-300">
                                        {progressForm.data.progress_percent}%
                                    </span>
                                </div>
                                <div className="mt-1.5 flex items-center gap-3">
                                    <input
                                        type="range"
                                        min="0"
                                        max="100"
                                        value={progressForm.data.progress_percent}
                                        onChange={(e) => progressForm.setData("progress_percent", Number(e.target.value))}
                                        className="flex-1 accent-emerald-600"
                                    />
                                    <input
                                        type="number"
                                        min="0"
                                        max="100"
                                        value={progressForm.data.progress_percent}
                                        onChange={(e) => progressForm.setData("progress_percent", Number(e.target.value))}
                                        className="w-20 rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-center text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                    />
                                </div>
                            </div>

                            {task.planned_quantity ? (
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                        Completed Quantity ({task.unit || "units"} of {task.planned_quantity})
                                    </label>
                                    <input
                                        type="number"
                                        min="0"
                                        step="any"
                                        value={progressForm.data.completed_quantity}
                                        onChange={(e) => progressForm.setData("completed_quantity", e.target.value)}
                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                    />
                                </div>
                            ) : null}

                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Completion / Work Remarks
                                </label>
                                <textarea
                                    rows={3}
                                    value={progressForm.data.remarks}
                                    onChange={(e) => progressForm.setData("remarks", e.target.value)}
                                    placeholder="Optional notes about survey progress, completion, or blockers..."
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                />
                            </div>
                        </div>

                        <div className="mt-5 flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setShowProgressModal(false)}
                                className="rounded-xl border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={progressForm.processing}
                                className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500 disabled:opacity-60"
                            >
                                {progressForm.processing ? "Saving..." : "Save Update"}
                            </button>
                        </div>
                    </form>
                </Modal>
            )}

            {showAddChecklistModal && (
                <Modal show={true} onClose={() => setShowAddChecklistModal(false)}>
                    <form onSubmit={handleDetailedAdd} className="p-6">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-3 dark:border-slate-800">
                            <div>
                                <h3 className="text-base font-bold text-slate-900 dark:text-white">Add Checklist to Task</h3>
                                <p className="mt-0.5 text-xs text-slate-500">
                                    Linking directly to{" "}
                                    <span className="font-semibold text-emerald-600 dark:text-emerald-400">"{task.title}"</span> ({task.task_code})
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowAddChecklistModal(false)}
                                className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="mt-4 space-y-4">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Checklist Title <span className="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    required
                                    value={addChecklistForm.data.item_title}
                                    onChange={(e) => addChecklistForm.setData("item_title", e.target.value)}
                                    placeholder="e.g. Inspect boundary pillars & benchmarks"
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                />
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Day #</label>
                                    <input
                                        type="number"
                                        min="1"
                                        max="366"
                                        required
                                        value={addChecklistForm.data.day_number}
                                        onChange={(e) => addChecklistForm.setData("day_number", e.target.value)}
                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                        Assigned Hours
                                    </label>
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.5"
                                        value={addChecklistForm.data.assign_hours}
                                        onChange={(e) => addChecklistForm.setData("assign_hours", e.target.value)}
                                        placeholder="Optional"
                                        className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                    />
                                </div>
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Notes</label>
                                <textarea
                                    rows={2}
                                    value={addChecklistForm.data.notes}
                                    onChange={(e) => addChecklistForm.setData("notes", e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                />
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Proof Photo 1</label>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0] || null;
                                            addChecklistForm.setData("image_1", file);
                                            setImg1Preview(file ? URL.createObjectURL(file) : null);
                                        }}
                                        className="mt-1 w-full text-xs text-slate-600 dark:text-slate-300"
                                    />
                                    {img1Preview && <img src={img1Preview} alt="Preview 1" className="mt-2 h-14 w-14 rounded-lg object-cover" />}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Proof Photo 2</label>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0] || null;
                                            addChecklistForm.setData("image_2", file);
                                            setImg2Preview(file ? URL.createObjectURL(file) : null);
                                        }}
                                        className="mt-1 w-full text-xs text-slate-600 dark:text-slate-300"
                                    />
                                    {img2Preview && <img src={img2Preview} alt="Preview 2" className="mt-2 h-14 w-14 rounded-lg object-cover" />}
                                </div>
                            </div>
                            <label className="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={addChecklistForm.data.is_completed}
                                    onChange={(e) => {
                                        addChecklistForm.setData("is_completed", e.target.checked);
                                        addChecklistForm.setData("status", e.target.checked ? "completed" : "pending");
                                    }}
                                    className="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                />
                                Mark as completed immediately
                            </label>
                        </div>

                        <div className="mt-5 flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setShowAddChecklistModal(false)}
                                className="rounded-xl border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={addChecklistForm.processing}
                                className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500 disabled:opacity-60"
                            >
                                {addChecklistForm.processing ? "Saving..." : "Add Checklist"}
                            </button>
                        </div>
                    </form>
                </Modal>
            )}

            {showEditModal && canEditTask && (
                <Modal show={true} onClose={() => setShowEditModal(false)}>
                    <form onSubmit={handleSubmitEdit} className="p-6">
                        <h3 className="mb-4 text-base font-bold text-slate-900 dark:text-white">
                            Edit Execution Task - {task.task_code}
                        </h3>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="sm:col-span-2">
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Title</label>
                                <input
                                    type="text"
                                    required
                                    value={editForm.data.title}
                                    onChange={(e) => editForm.setData("title", e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Status</label>
                                <select
                                    value={editForm.data.status}
                                    onChange={(e) => editForm.setData("status", e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                >
                                    <option value="planned">Planned</option>
                                    <option value="in_progress">In Progress</option>
                                    <option value="completed">Completed</option>
                                    <option value="blocked">Blocked</option>
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Priority</label>
                                <select
                                    value={editForm.data.priority}
                                    onChange={(e) => editForm.setData("priority", e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                >
                                    <option value="low">Low</option>
                                    <option value="medium">Medium</option>
                                    <option value="high">High</option>
                                    <option value="critical">Critical</option>
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Planned Start</label>
                                <input
                                    type="date"
                                    value={editForm.data.planned_start_date}
                                    onChange={(e) => editForm.setData("planned_start_date", e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Planned End</label>
                                <input
                                    type="date"
                                    value={editForm.data.planned_end_date}
                                    onChange={(e) => editForm.setData("planned_end_date", e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">Description</label>
                                <textarea
                                    rows={3}
                                    value={editForm.data.description}
                                    onChange={(e) => editForm.setData("description", e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                />
                            </div>
                        </div>
                        <div className="mt-5 flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setShowEditModal(false)}
                                className="rounded-xl border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={editForm.processing}
                                className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500 disabled:opacity-60"
                            >
                                {editForm.processing ? "Saving..." : "Save Changes"}
                            </button>
                        </div>
                    </form>
                </Modal>
            )}

            {confirmingDelete && canDeleteTask && (
                <Modal show={true} onClose={() => setConfirmingDelete(false)} maxWidth="sm">
                    <div className="p-6">
                        <h3 className="text-base font-bold text-slate-900 dark:text-white">Delete Execution Task</h3>
                        <p className="mt-2 text-xs text-slate-600 dark:text-slate-300">
                            Are you sure you want to remove <strong>{task.task_code} • {task.title}</strong>?
                        </p>
                        <div className="mt-5 flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => setConfirmingDelete(false)}
                                className="rounded-xl border border-slate-300 px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={handleDeleteTask}
                                className="rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-rose-500"
                            >
                                Delete Task
                            </button>
                        </div>
                    </div>
                </Modal>
            )}

            {showTransferModal && canTransferTask && (
                <Modal show={true} onClose={() => setShowTransferModal(false)} maxWidth="lg">
                    <form onSubmit={handleSubmitTransfer} className="p-6">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-3 dark:border-slate-800">
                            <div>
                                <h3 className="text-base font-bold text-slate-900 dark:text-white">
                                    {isDraftingAssigned ? "Re-assign / Transfer Task" : "Assign / Transfer Task"}
                                </h3>
                                <p className="mt-0.5 text-xs text-slate-500">
                                    {task.task_code} • {task.title}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowTransferModal(false)}
                                className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="mt-4 space-y-4">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    Assign To Project Team Member <span className="text-rose-500">*</span>
                                </label>
                                <select
                                    required
                                    value={transferForm.data.member_id}
                                    onChange={(e) => transferForm.setData("member_id", e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                >
                                    <option value="">-- Choose Project Team Member --</option>
                                    {projectTeamMembers.map((tm) => (
                                        <option key={tm.id} value={tm.member_id}>
                                            {tm.name} ({tm.role_name})
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    Target Due Date
                                </label>
                                <input
                                    type="date"
                                    value={transferForm.data.due_date}
                                    onChange={(e) => transferForm.setData("due_date", e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    Transfer Notes
                                </label>
                                <textarea
                                    rows={3}
                                    value={transferForm.data.notes}
                                    onChange={(e) => transferForm.setData("notes", e.target.value)}
                                    placeholder="Optional handover instructions..."
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs text-slate-900 focus:border-emerald-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                />
                            </div>
                        </div>

                        <div className="mt-5 flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setShowTransferModal(false)}
                                className="rounded-xl border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={transferForm.processing}
                                className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500 disabled:opacity-60"
                            >
                                {transferForm.processing ? "Saving..." : "Save Transfer"}
                            </button>
                        </div>
                    </form>
                </Modal>
            )}

            {cadReviewTarget && (
                <CadReviewModal
                    reviewTarget={cadReviewTarget}
                    form={cadReviewForm}
                    onClose={() => {
                        setCadReviewTarget(null);
                        cadReviewForm.reset();
                    }}
                    onSubmit={handleCadReviewSubmit}
                />
            )}
        </>
    );
}
