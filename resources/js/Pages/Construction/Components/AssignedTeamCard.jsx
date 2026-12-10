import { useEffect, useRef, useState } from "react";
import gsap from "gsap";
import Modal from "@/Components/Modal";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import EmptyState from "@/Pages/Construction/Components/EmptyState";

const prefersReducedMotion = () =>
    typeof window !== "undefined" &&
    typeof window.matchMedia === "function" &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches;

function formatAttendanceClock(ts) {
    if (!ts) return "-";
    const d = new Date(ts);
    if (Number.isNaN(d.getTime())) return "-";
    return d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
}

/**
 * Compute deduplicated check-in/check-out status and total logged working hours for one project team member.
 */
export function computeMemberAttendanceStats(memberId, project = {}) {
    const allLogs = [];

    (project.attendance_records || []).forEach((r) => {
        if (Number(r.member_id) === Number(memberId)) {
            allLogs.push({
                check_in_at: r.check_in_at,
                check_out_at: r.check_out_at,
                duration_minutes: r.duration_minutes || null,
            });
        }
    });

    (project.survey_plans || []).forEach((plan) => {
        (plan.visits || []).forEach((v) => {
            const checkedInId = v.checked_in_by_member_id || v.checkedInBy?.id || v.checked_in_by?.id;
            if (Number(checkedInId) === Number(memberId)) {
                allLogs.push({
                    check_in_at: v.check_in_at,
                    check_out_at: v.check_out_at,
                    duration_minutes: v.duration_minutes || null,
                });
            }
        });
    });

    if (Array.isArray(project.survey_visits)) {
        project.survey_visits.forEach((v) => {
            const checkedInId = v.checked_in_by_member_id || v.checkedInBy?.id || v.checked_in_by?.id;
            if (Number(checkedInId) === Number(memberId)) {
                allLogs.push({
                    check_in_at: v.check_in_at,
                    check_out_at: v.check_out_at,
                    duration_minutes: v.duration_minutes || null,
                });
            }
        });
    }

    const dedupedByCheckIn = new Map();
    allLogs.forEach((log) => {
        if (!log.check_in_at) return;
        const key = new Date(log.check_in_at).getTime();
        if (!dedupedByCheckIn.has(key)) {
            dedupedByCheckIn.set(key, { ...log });
        } else {
            const existing = dedupedByCheckIn.get(key);
            if (!existing.check_out_at && log.check_out_at) {
                existing.check_out_at = log.check_out_at;
            }
            if (!existing.duration_minutes && log.duration_minutes) {
                existing.duration_minutes = log.duration_minutes;
            }
        }
    });

    const sortedLogs = [...dedupedByCheckIn.values()].sort((a, b) => {
        const at = a.check_in_at ? new Date(a.check_in_at).getTime() : 0;
        const bt = b.check_in_at ? new Date(b.check_in_at).getTime() : 0;
        return bt - at;
    });

    const latestLog = sortedLogs[0];
    let totalMinutes = 0;

    sortedLogs.forEach((r) => {
        if (r.check_in_at && r.check_out_at) {
            totalMinutes += Math.max(0, (new Date(r.check_out_at).getTime() - new Date(r.check_in_at).getTime()) / 60000);
        } else if (r.duration_minutes) {
            totalMinutes += Number(r.duration_minutes);
        } else if (r.check_in_at && !r.check_out_at) {
            totalMinutes += Math.max(0, (Date.now() - new Date(r.check_in_at).getTime()) / 60000);
        }
    });

    const hrs = Math.floor(totalMinutes / 60);
    const mins = Math.floor(totalMinutes % 60);

    return {
        checkInTimeStr: latestLog?.check_in_at ? formatAttendanceClock(latestLog.check_in_at) : "-",
        checkOutTimeStr: latestLog?.check_out_at
            ? formatAttendanceClock(latestLog.check_out_at)
            : latestLog?.check_in_at
                ? "Checked In (Active)"
                : "-",
        isCheckedIn: Boolean(latestLog?.check_in_at && !latestLog?.check_out_at),
        workingHoursStr: totalMinutes > 0 ? `${hrs}h ${mins}m` : "0h 0m",
    };
}

/**
 * Extract 1-2 uppercase initials for a project team member avatar badge.
 */
export function getMemberInitials(name = "") {
    const parts = String(name || "")
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (!parts.length) return "?";
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return `${parts[0][0] || ""}${parts[parts.length - 1][0] || ""}`.toUpperCase();
}

/**
 * Shared initials avatar badge for inline and modal project team member cards.
 */
export function TeamMemberAvatar({ name = "", isPrimary = false, size = "md" }) {
    const dimensions = size === "sm" ? "h-9 w-9 text-xs rounded-xl" : "h-10 w-10 text-xs rounded-xl";
    const tone = isPrimary
        ? "border-emerald-200 bg-emerald-100 text-emerald-700 dark:border-emerald-500/40 dark:bg-emerald-950/70 dark:text-emerald-200"
        : "border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200";

    return (
        <div
            aria-hidden="true"
            className={`flex shrink-0 items-center justify-center border font-bold tracking-wide shadow-2xs ${dimensions} ${tone}`}
        >
            {getMemberInitials(name)}
        </div>
    );
}

/**
 * Shared Check-In / Check-Out / Working Hours strip rendered on inline & popup team cards.
 */
export function MemberAttendanceBar({ stats, compact = false }) {
    const safeStats = stats || {
        checkInTimeStr: "-",
        checkOutTimeStr: "-",
        isCheckedIn: false,
        workingHoursStr: "0h 0m",
    };

    if (compact) {
        return (
            <div className="mt-3 grid grid-cols-3 divide-x divide-slate-200/80 rounded-xl border border-slate-200/80 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-950">
                <div className="px-2.5 py-2">
                    <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Check-In</p>
                    <p className="mt-0.5 truncate text-xs font-bold text-slate-800 dark:text-slate-200" title={safeStats.checkInTimeStr}>
                        {safeStats.checkInTimeStr}
                    </p>
                </div>
                <div className="px-2.5 py-2">
                    <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Check-Out</p>
                    <p
                        className={`mt-0.5 truncate text-xs font-bold ${
                            safeStats.isCheckedIn ? "text-emerald-600 animate-pulse" : "text-slate-800 dark:text-slate-200"
                        }`}
                        title={safeStats.checkOutTimeStr}
                    >
                        {safeStats.checkOutTimeStr}
                    </p>
                </div>
                <div className="px-2.5 py-2 text-right">
                    <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Hours</p>
                    <span className="mt-0.5 inline-flex items-center rounded-md bg-emerald-50 px-1.5 py-0.5 text-[11px] font-bold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">
                        {safeStats.workingHoursStr}
                    </span>
                </div>
            </div>
        );
    }

    return (
        <div className="mt-3 grid gap-2 rounded-xl border border-slate-200/80 bg-white p-3 sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-950">
            <div className="flex items-center gap-2">
                <span className="text-xs font-semibold text-slate-500">📥 Check-In:</span>
                <span className="text-xs font-bold text-slate-800 dark:text-slate-200">{safeStats.checkInTimeStr}</span>
            </div>
            <div className="flex items-center gap-2">
                <span className="text-xs font-semibold text-slate-500">📤 Check-Out:</span>
                <span
                    className={`text-xs font-bold ${
                        safeStats.isCheckedIn ? "text-emerald-600 animate-pulse" : "text-slate-800 dark:text-slate-200"
                    }`}
                >
                    {safeStats.checkOutTimeStr}
                </span>
            </div>
            <div className="flex items-center gap-2 sm:justify-end">
                <span className="text-xs font-semibold text-slate-500">⏱️ Working Hours:</span>
                <span className="inline-flex items-center rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-bold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">
                    {safeStats.workingHoursStr}
                </span>
            </div>
        </div>
    );
}

function EyeIcon({ className = "h-3.5 w-3.5" }) {
    return (
        <svg className={className} fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
            <path strokeLinecap="round" strokeLinejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"
            />
        </svg>
    );
}

/**
 * Shared GSAP loading indicator with spinning ring & pulsing dots, auto-respecting prefers-reduced-motion.
 */
export function GsapLoadingBanner({ label = "Loading...", markerClass = "gsap-loading-banner", compact = false }) {
    const containerRef = useRef(null);

    useEffect(() => {
        if (!containerRef.current || prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            gsap.fromTo(
                ".gsap-loader-shell",
                { opacity: 0, y: -4, scale: 0.98 },
                { opacity: 1, y: 0, scale: 1, duration: 0.22, ease: "power2.out" }
            );
            gsap.to(".gsap-loader-ring", {
                rotation: 360,
                duration: 0.78,
                repeat: -1,
                ease: "none",
                transformOrigin: "50% 50%",
            });
            gsap.to(".gsap-loader-dot", {
                y: -3,
                opacity: 1,
                duration: 0.34,
                stagger: 0.1,
                repeat: -1,
                yoyo: true,
                ease: "sine.inOut",
            });
        }, containerRef);

        return () => ctx.revert();
    }, []);

    return (
        <div ref={containerRef} className={markerClass}>
            <div
                className={`gsap-loader-shell flex items-center justify-between gap-3 rounded-xl border border-emerald-200/80 bg-emerald-50/75 text-xs text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/35 dark:text-emerald-200 ${
                    compact ? "px-3 py-1.5" : "px-3.5 py-2.5"
                }`}
            >
                <div className="flex items-center gap-2">
                    <svg className="gsap-loader-ring h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-300" viewBox="0 0 24 24" fill="none">
                        <circle className="opacity-25" cx="12" cy="12" r="9" stroke="currentColor" strokeWidth="3" />
                        <path className="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z" />
                    </svg>
                    <span className="font-semibold">{label}</span>
                </div>
                <span className="flex items-center gap-1" aria-hidden="true">
                    <span className="gsap-loader-dot h-1.5 w-1.5 rounded-full bg-emerald-500 opacity-50" />
                    <span className="gsap-loader-dot h-1.5 w-1.5 rounded-full bg-emerald-500 opacity-50" />
                    <span className="gsap-loader-dot h-1.5 w-1.5 rounded-full bg-emerald-500 opacity-50" />
                </span>
            </div>
        </div>
    );
}

/**
 * Displays at most 2 assigned project team members inline, moving any extra members
 * into a "More Details / View More" Modal popup with GSAP entrance and loading transitions.
 */
export default function AssignedTeamCard({
    title = "Assigned Team",
    description = "Current team and role coverage for this project.",
    teamMembers = [],
    emptyTitle = "No team assigned yet.",
    emptyDescription = "Team members assigned to this project will appear here.",
    projectCode = "",
    projectName = "",
    isLoading = false,
    maxInline = 2,
    gridClassName = "space-y-3",
    modalGridClassName = "space-y-3",
    headerSummary = null,
    renderMember,
}) {
    const [showAllModal, setShowAllModal] = useState(false);
    const inlineContainerRef = useRef(null);
    const modalListRef = useRef(null);

    const memberList = Array.isArray(teamMembers) ? teamMembers : [];
    const resolvedMaxInline = Number.isInteger(maxInline) && maxInline > 0 ? maxInline : 2;
    const visibleMembers = resolvedMaxInline === 2 ? memberList.slice(0, 2) : memberList.slice(0, resolvedMaxInline);
    const hasMoreMembers = resolvedMaxInline === 2 ? memberList.length > 2 : memberList.length > resolvedMaxInline;
    const extraCount = Math.max(0, memberList.length - visibleMembers.length);

    // Subtle GSAP card entrance whenever the visible inline team updates
    useEffect(() => {
        if (!inlineContainerRef.current || !visibleMembers.length || prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            gsap.fromTo(
                ".team-member-card",
                { opacity: 0, y: 12, scale: 0.985 },
                {
                    opacity: 1,
                    y: 0,
                    scale: 1,
                    duration: 0.36,
                    stagger: 0.08,
                    ease: "power3.out",
                    clearProps: "transform,opacity",
                }
            );
        }, inlineContainerRef);

        return () => ctx.revert();
    }, [visibleMembers.length, memberList.length]);

    // Stagger animation for team cards inside the View More popup modal
    useEffect(() => {
        if (!showAllModal || !modalListRef.current || prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            gsap.fromTo(
                ".team-modal-member-card",
                { opacity: 0, y: 14, scale: 0.985 },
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
        }, modalListRef);

        return () => ctx.revert();
    }, [showAllModal, memberList.length]);

    return (
        <>
            <SectionCard
                title={title}
                description={description}
                className="flex flex-col"
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="inline-flex items-center rounded-full border border-slate-200 bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                            {memberList.length} {memberList.length === 1 ? "Member" : "Members"}
                        </span>
                        {hasMoreMembers ? (
                            <button
                                type="button"
                                onClick={() => setShowAllModal(true)}
                                aria-label="View More Team Members"
                                title={`More Details (${memberList.length} Members)`}
                                className="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 shadow-2xs transition hover:border-emerald-300 hover:bg-emerald-100 dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/25"
                            >
                                <EyeIcon className="h-3.5 w-3.5" />
                                <span>More Details</span>
                            </button>
                        ) : null}
                    </div>
                }
            >
                {isLoading ? (
                    <div className="mb-3">
                        <GsapLoadingBanner label="Updating assigned project team..." markerClass="team-roster-loader" />
                    </div>
                ) : null}

                {headerSummary ? <div className="mb-4">{headerSummary}</div> : null}

                {visibleMembers.length ? (
                    <>
                        <div ref={inlineContainerRef} className={gridClassName}>
                            {visibleMembers.map((member, idx) => (
                                <div key={member.id ?? idx} className="team-member-card h-full">
                                    {renderMember ? renderMember(member, idx, { inModal: false }) : null}
                                </div>
                            ))}
                        </div>

                        {hasMoreMembers ? (
                            <div className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50/80 px-3.5 py-2.5 dark:border-slate-800 dark:bg-slate-900/70">
                                <span className="text-xs font-medium text-slate-500 dark:text-slate-400">
                                    Showing {visibleMembers.length} of {memberList.length} members • +{extraCount} more in popup
                                </span>
                                <button
                                    type="button"
                                    onClick={() => setShowAllModal(true)}
                                    className="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 shadow-2xs transition hover:border-emerald-300 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/25"
                                >
                                    <EyeIcon className="h-3.5 w-3.5" />
                                    <span>View More</span>
                                    <span className="inline-flex items-center justify-center rounded-full bg-emerald-600 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white dark:bg-emerald-500">
                                        {memberList.length}
                                    </span>
                                    <span aria-hidden="true">↗</span>
                                </button>
                            </div>
                        ) : null}
                    </>
                ) : (
                    <EmptyState title={emptyTitle} description={emptyDescription} />
                )}
            </SectionCard>

            <Modal show={showAllModal} onClose={() => setShowAllModal(false)} maxWidth="5xl" flush>
                <div className="flex max-h-[85vh] flex-col overflow-hidden bg-white dark:bg-slate-900">
                    <div className="flex items-start justify-between gap-3 border-b border-slate-200/80 px-6 py-4 dark:border-slate-800">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-bold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                    <EyeIcon className="h-3.5 w-3.5" />
                                    <span>{memberList.length} Members</span>
                                </span>
                                <h3 className="text-base font-bold text-slate-900 dark:text-white">
                                    All Assigned Team Members ({memberList.length})
                                </h3>
                            </div>
                            {projectCode || projectName ? (
                                <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                    {[projectCode, projectName].filter(Boolean).join(" • ")}
                                </p>
                            ) : null}
                        </div>
                        <button
                            type="button"
                            onClick={() => setShowAllModal(false)}
                            aria-label="Close assigned team popup"
                            className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                        >
                            ✕
                        </button>
                    </div>

                    <div ref={modalListRef} className={`flex-1 overflow-y-auto px-6 py-4 ${modalGridClassName}`.trim()}>
                        {memberList.map((member, idx) => (
                            <div key={member.id ?? idx} className="team-modal-member-card h-full">
                                {renderMember ? renderMember(member, idx, { inModal: true }) : null}
                            </div>
                        ))}
                    </div>

                    <div className="flex items-center justify-between gap-3 border-t border-slate-200/80 bg-slate-50/70 px-6 py-3 dark:border-slate-800 dark:bg-slate-900/80">
                        <span className="text-xs text-slate-500 dark:text-slate-400">
                            Showing all {memberList.length} {memberList.length === 1 ? "member" : "members"} assigned to this project
                        </span>
                        <button
                            type="button"
                            onClick={() => setShowAllModal(false)}
                            className="rounded-xl border border-slate-300 bg-white px-4 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                        >
                            Close
                        </button>
                    </div>
                </div>
            </Modal>
        </>
    );
}
