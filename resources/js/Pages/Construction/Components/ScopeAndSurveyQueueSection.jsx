import { useState } from "react";
import { useForm } from "@inertiajs/react";
import { toast } from "react-hot-toast";
import ExpandableLocationMapCard from "@/Components/ExpandableLocationMapCard";
import Modal from "@/Components/Modal";
import FieldNotesDisplay from "@/Pages/Construction/Components/FieldNotesDisplay";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import SurveySubmissionQueueCard from "@/Pages/Construction/Components/SurveySubmissionQueueCard";
import { toSafePublicUrl } from "@/lib/constructionDocuments";
import { resolveGpsLocationStatus } from "@/lib/gpsStatus";

function formatDate(dateString) {
    if (!dateString) return "-";
    const date = new Date(dateString);
    if (Number.isNaN(date.getTime())) return String(dateString);
    return date.toLocaleDateString("en-GB", {
        day: "2-digit",
        month: "short",
        year: "numeric",
    });
}

function formatDateTime(dateString) {
    if (!dateString) return "-";
    const date = new Date(dateString);
    if (Number.isNaN(date.getTime())) return String(dateString);
    return date.toLocaleString("en-GB", {
        timeZone: "Asia/Kolkata",
        day: "2-digit",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
        hour12: true,
    });
}

function formatNumber(value) {
    if (value === null || value === undefined || value === "") return "-";
    const num = Number(value);
    if (!Number.isFinite(num)) return String(value);
    return new Intl.NumberFormat("en-IN", { maximumFractionDigits: 2 }).format(num);
}

function SubMetric({ label, value, span = "" }) {
    return (
        <div className={span}>
            <p className="text-[11px] uppercase tracking-wide text-slate-400">{label}</p>
            <p className="mt-0.5 font-semibold text-slate-800 dark:text-slate-100">{value ?? "-"}</p>
        </div>
    );
}

function FileAttachment({ path, span = "" }) {
    const href = toSafePublicUrl(path);
    if (!href) return <div className={span} />;
    const name = String(path).split("/").pop() || "document";
    return (
        <div className={span}>
            <p className="text-[11px] uppercase tracking-wide text-slate-400">Report / File</p>
            <a
                href={href}
                target="_blank"
                rel="noreferrer noopener"
                className="mt-0.5 inline-flex items-center gap-1.5 rounded-md border border-emerald-200 bg-emerald-50 px-2 py-1 text-[11px] font-medium text-emerald-700 hover:bg-emerald-100 dark:border-emerald-900/40 dark:bg-emerald-950/30 dark:text-emerald-300 dark:hover:bg-emerald-950/60"
            >
                📄 <span className="truncate max-w-[220px]">{name}</span>
            </a>
        </div>
    );
}

function PhotoGrid({ photos = [], className = "" }) {
    const safePhotos = (Array.isArray(photos) ? photos : [])
        .map((p) => toSafePublicUrl(typeof p === "string" ? p : p?.url || p?.path || ""))
        .filter(Boolean);
    if (!safePhotos.length) return null;

    return (
        <div className={`grid gap-2 sm:grid-cols-3 ${className}`}>
            {safePhotos.map((href, idx) => (
                <a
                    key={idx}
                    href={href}
                    target="_blank"
                    rel="noreferrer noopener"
                    className="group relative block aspect-video w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800"
                >
                    <img
                        src={href}
                        alt={`Survey photo ${idx + 1}`}
                        loading="lazy"
                        className="h-full w-full object-cover transition group-hover:scale-[1.03]"
                    />
                </a>
            ))}
        </div>
    );
}

export function SurveyVisitCard({ visit }) {
    const hasSubmitted = Boolean(visit.submission) || String(visit.status || "").toLowerCase() === "submitted";
    const gpsStatus = resolveGpsLocationStatus(visit);
    const visitorName = visit.checked_in_by?.name || visit.checkedInBy?.name || "Unknown";

    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-950">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-semibold text-slate-900 dark:text-white">Visit #{visit.id}</p>
                    <p className="mt-1 text-xs text-slate-500">
                        Check-in by <span className="font-medium text-slate-700 dark:text-slate-200">{visitorName}</span>
                        {" • "}
                        {formatDateTime(visit.check_in_at) || "No timestamp"}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <StatusBadge value={visit.status_key || visit.status || (hasSubmitted ? "submitted" : "planned")} />
                    <span className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-semibold ${gpsStatus.badgeClass}`}>
                        <span className={`h-1.5 w-1.5 rounded-full ${gpsStatus.dotClass}`} />
                        {gpsStatus.label}
                    </span>
                    {visit.day_number ? (
                        <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                            Day {visit.day_number}
                        </span>
                    ) : null}
                </div>
            </div>

            {visit.submission ? (
                <div className="mt-3 rounded-xl bg-emerald-50/60 p-3 text-xs dark:bg-emerald-950/20">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="font-medium text-emerald-900 dark:text-emerald-100">Submission Status</p>
                        <StatusBadge value={visit.submission.status_key || visit.submission.status} />
                    </div>
                    <p className="mt-1 text-emerald-700/80 dark:text-emerald-200/80">
                        Submitted by {visit.submission.submitted_by?.name || visit.submission.submittedBy?.name || "Unknown"}
                        {" • "}
                        {formatDateTime(visit.submission.submitted_at) || "—"}
                    </p>
                </div>
            ) : null}

            <div className="mt-4 grid gap-2 text-xs sm:grid-cols-2">
                <SubMetric label="Total Points" value={visit.total_points_captured} />
                <SubMetric label="Distance (m)" value={formatNumber(visit.distance_covered_m)} />
                <SubMetric label="Elevation (m)" value={formatNumber(visit.elevation_m)} />
                <SubMetric label="Entries / Meas." value={`${visit.entries?.length || 0} / ${visit.measurements?.length || 0}`} />
                <FileAttachment path={visit.file_path} span="sm:col-span-2" />
            </div>

            {(visit.check_in_latitude || visit.check_in_longitude) ? (
                <ExpandableLocationMapCard
                    className="mt-3"
                    latitude={visit.check_in_latitude}
                    longitude={visit.check_in_longitude}
                    gpsDistanceMeters={visit.gps_distance_meters}
                    gpsVerified={visit.gps_verified}
                    title={`Visit #${visit.id} Check-in Location`}
                    submittedBy={visitorName}
                    timestamp={formatDateTime(visit.check_in_at) || ""}
                    compactHeight={150}
                />
            ) : null}

            {visit.remarks || visit.notes ? (
                <div className="mt-3 space-y-2">
                    {visit.remarks ? (
                        <div className="rounded-xl bg-amber-50/70 p-3 text-xs text-amber-900 dark:bg-amber-950/20 dark:text-amber-100">
                            <p className="font-semibold">Remarks</p>
                            <p className="mt-1 whitespace-pre-wrap break-words">{visit.remarks}</p>
                        </div>
                    ) : null}
                    {visit.notes ? <FieldNotesDisplay notes={visit.notes} /> : null}
                </div>
            ) : null}

            <PhotoGrid photos={visit.photos} className="mt-4" />
        </div>
    );
}

export function SurveyPlanCard({ plan }) {
    const [showModal, setShowModal] = useState(false);
    const visits = plan.visits || [];

    return (
        <div className="rounded-2xl border border-slate-200/90 bg-slate-50/70 p-5 shadow-xs transition-all duration-200 hover:border-emerald-300/80 hover:bg-white hover:shadow-md dark:border-slate-800 dark:bg-slate-900/90 dark:hover:border-emerald-500/40">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1 space-y-2">
                    <div className="flex flex-wrap items-center gap-2.5">
                        <span className="inline-flex items-center rounded-lg border border-emerald-200/70 bg-emerald-50 px-2.5 py-1 font-mono text-xs font-bold text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-300">
                            {plan.survey_code}
                        </span>
                        <h4 className="text-sm sm:text-base font-bold text-slate-900 dark:text-white tracking-tight">
                            {plan.title}
                        </h4>
                    </div>

                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-slate-500 dark:text-slate-400">
                        <span className="inline-flex items-center gap-1.5">
                            <span>📅</span>
                            <span>Planned Date:</span>
                            <strong className="font-semibold text-slate-700 dark:text-slate-200">
                                {formatDate(plan.planned_date) || "Not scheduled"}
                            </strong>
                        </span>
                        <span className="inline-flex items-center gap-1.5">
                            <span>📍</span>
                            <span className="truncate max-w-md text-slate-600 dark:text-slate-300">
                                {plan.site_address || "No site address recorded"}
                            </span>
                        </span>
                    </div>
                </div>

                <div className="shrink-0 flex items-center gap-2">
                    <StatusBadge value={plan.status_key || plan.status} />
                </div>
            </div>

            {(plan.plan_members || []).length > 0 && (
                <div className="mt-4 flex flex-wrap items-center gap-2">
                    {plan.plan_members.map((member) => (
                        <span
                            key={member.id}
                            className="inline-flex items-center gap-1.5 rounded-full border border-slate-200/90 bg-white px-3 py-1 text-xs font-medium text-slate-700 shadow-2xs dark:border-slate-700/80 dark:bg-slate-800/90 dark:text-slate-200"
                        >
                            <span className="text-[11px]">👤</span>
                            <span className="font-semibold">{member.member?.name || "Unknown"}</span>
                            <span className="text-slate-300 dark:text-slate-600">•</span>
                            <span className="capitalize text-slate-500 dark:text-slate-400">{member.role_in_survey}</span>
                        </span>
                    ))}
                </div>
            )}

            <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200/70 pt-3.5 dark:border-slate-800">
                <div className="flex items-center gap-2.5 text-xs text-slate-500 dark:text-slate-400">
                    <span className="flex h-6 w-6 items-center justify-center rounded-full border border-emerald-200/60 bg-emerald-50 text-[11px] font-bold text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-300">
                        {visits.length}
                    </span>
                    <span className="font-medium">
                        {visits.length === 0
                            ? "No field check-in visits yet"
                            : `${visits.length} field visit${visits.length > 1 ? "s" : ""} recorded`}
                    </span>
                </div>

                <button
                    type="button"
                    onClick={() => setShowModal(true)}
                    className="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50/90 px-4 py-2 text-xs font-semibold text-emerald-700 shadow-xs transition hover:border-emerald-300 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:border-emerald-400 dark:hover:bg-emerald-500/25"
                >
                    <span>👁️</span>
                    <span>View More Details</span>
                    {visits.length > 0 && (
                        <span className="inline-flex items-center justify-center rounded-full bg-emerald-600 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white dark:bg-emerald-500">
                            {visits.length}
                        </span>
                    )}
                    <span className="text-emerald-500 dark:text-emerald-300">↗</span>
                </button>
            </div>

            {showModal && (
                <Modal show={true} onClose={() => setShowModal(false)} maxWidth="5xl">
                    <div className="flex max-h-[88vh] flex-col overflow-hidden rounded-2xl bg-white shadow-xl dark:bg-slate-900">
                        <div className="flex items-center justify-between border-b border-slate-200/80 px-6 py-4 dark:border-slate-800">
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="rounded-md bg-emerald-50 px-2 py-0.5 font-mono text-xs font-bold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                        {plan.survey_code}
                                    </span>
                                    <h3 className="text-base font-bold text-slate-900 dark:text-white">{plan.title}</h3>
                                    <StatusBadge value={plan.status_key || plan.status} />
                                </div>
                                <p className="mt-0.5 text-xs text-slate-500">
                                    Planned Date: {formatDate(plan.planned_date) || "No planned date"}
                                    {plan.site_address ? ` • 📍 ${plan.site_address}` : ""}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowModal(false)}
                                className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="flex-1 space-y-6 overflow-y-auto p-6">
                            <div className="rounded-2xl border border-slate-200 bg-gradient-to-br from-slate-50 via-white to-emerald-50/20 p-5 shadow-2xs dark:border-slate-800 dark:from-slate-900 dark:to-slate-950">
                                <h4 className="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    Survey Plan Overview
                                </h4>
                                <div className="mt-3 grid grid-cols-2 gap-4 text-xs sm:grid-cols-4">
                                    <div>
                                        <p className="text-slate-400">Survey Code</p>
                                        <p className="font-mono font-bold text-emerald-600 dark:text-emerald-400">{plan.survey_code}</p>
                                    </div>
                                    <div>
                                        <p className="text-slate-400">Planned Date</p>
                                        <p className="font-semibold text-slate-800 dark:text-slate-200">{formatDate(plan.planned_date) || "N/A"}</p>
                                    </div>
                                    <div>
                                        <p className="text-slate-400">Status</p>
                                        <p className="font-semibold text-slate-800 dark:text-slate-200">{plan.status_key || plan.status || "In Progress"}</p>
                                    </div>
                                    <div>
                                        <p className="text-slate-400">Field Visits</p>
                                        <p className="font-semibold text-slate-800 dark:text-slate-200">{visits.length} recorded</p>
                                    </div>
                                </div>
                                {plan.site_address && (
                                    <div className="mt-3 rounded-xl bg-slate-100/70 p-3 text-xs text-slate-700 dark:bg-slate-800/60 dark:text-slate-300">
                                        <span className="font-semibold text-slate-900 dark:text-white">📍 Site Location: </span>
                                        {plan.site_address}
                                    </div>
                                )}
                                {(plan.plan_members || []).length > 0 && (
                                    <div className="mt-3 border-t border-slate-200/60 pt-3 dark:border-slate-800">
                                        <p className="text-[11px] font-medium text-slate-400 mb-1.5">Assigned Survey Team:</p>
                                        <div className="flex flex-wrap gap-1.5">
                                            {plan.plan_members.map((m) => (
                                                <span
                                                    key={m.id}
                                                    className="rounded-lg bg-white px-2.5 py-1 text-xs border border-slate-200 font-medium text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                                                >
                                                    👤 {m.member?.name || "Unknown"} ({m.role_in_survey})
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>

                            <div className="space-y-4">
                                <div className="flex items-center justify-between">
                                    <h4 className="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 flex items-center gap-2">
                                        <span>📍</span>
                                        <span>Field Check-in Visits & Survey Reports ({visits.length})</span>
                                    </h4>
                                    {visits.length > 0 && (
                                        <span className="text-xs text-emerald-600 dark:text-emerald-400 font-semibold">
                                            Latest: Day {visits[0]?.day_number || 1}
                                        </span>
                                    )}
                                </div>

                                {visits.length > 0 ? (
                                    <div className="space-y-4">
                                        {visits.map((visit) => (
                                            <SurveyVisitCard key={visit.id} visit={visit} />
                                        ))}
                                    </div>
                                ) : (
                                    <div className="rounded-2xl border-2 border-dashed border-slate-200 p-8 text-center dark:border-slate-800">
                                        <span className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-50 text-2xl dark:bg-amber-950/40">
                                            📋
                                        </span>
                                        <h4 className="mt-3 text-sm font-bold text-slate-900 dark:text-white">
                                            No Field Visits Captured Yet
                                        </h4>
                                        <p className="mt-1 max-w-md mx-auto text-xs text-slate-500">
                                            Field surveyors have not submitted check-in visits for this survey plan yet.
                                        </p>
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="flex items-center justify-end border-t border-slate-200/80 bg-slate-50/80 px-6 py-4 dark:border-slate-800 dark:bg-slate-950">
                            <button
                                type="button"
                                onClick={() => setShowModal(false)}
                                className="rounded-xl border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                </Modal>
            )}
        </div>
    );
}

/**
 * Shared Scope of Work + Linked Survey Plans + Survey Submission Queue row matching SuperAdmin Projects/Show.
 */
export default function ScopeAndSurveyQueueSection({
    project,
    canEditScope = false,
    scopeUpdateRouteName = "member.construction.projects.scope-of-work.update",
    activeRoleSlug = "",
}) {
    const [showScopeModal, setShowScopeModal] = useState(false);
    const scopeOfWorkForm = useForm({
        scope_of_work: project?.scope_of_work || "",
    });

    const openScopeModal = () => {
        scopeOfWorkForm.setData("scope_of_work", project?.scope_of_work || "");
        scopeOfWorkForm.clearErrors();
        setShowScopeModal(true);
    };

    const submitScopeOfWork = (e) => {
        e.preventDefault();
        const roleQuery = activeRoleSlug ? { role: activeRoleSlug } : {};
        scopeOfWorkForm.patch(route(scopeUpdateRouteName, { project: project.id, ...roleQuery }), {
            preserveScroll: true,
            onSuccess: () => {
                setShowScopeModal(false);
                toast.success("Scope of work updated successfully.");
            },
            onError: (errors) => {
                const firstError = Object.values(errors)[0];
                toast.error(firstError || "Failed to update scope of work.");
            },
        });
    };

    const surveyPlans = Array.isArray(project?.survey_plans) ? project.survey_plans : [];

    return (
        <div id="survey-reference-section" className="grid gap-4 xl:grid-cols-3 items-start">
            <SectionCard
                title="Scope of Work"
                description="Project scope of work, deliverables, and linked field survey plans."
                className="xl:col-span-2 flex flex-col"
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {surveyPlans.length > 0 && (
                            <span className="inline-flex items-center rounded-full border border-emerald-200/70 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-300">
                                {surveyPlans.length} {surveyPlans.length === 1 ? "Plan" : "Plans"}
                            </span>
                        )}
                        {canEditScope && (
                            <button
                                type="button"
                                onClick={openScopeModal}
                                className="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 shadow-2xs transition hover:bg-emerald-100 hover:border-emerald-300 dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/25"
                            >
                                <svg className="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth="2"
                                        d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"
                                    />
                                </svg>
                                <span>Edit Scope of Work</span>
                            </button>
                        )}
                    </div>
                }
            >
                <div className="space-y-4">
                    <div className="rounded-2xl border border-slate-200/80 bg-slate-50/80 p-4 dark:border-slate-800 dark:bg-slate-900/70">
                        <div className="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-200/70 dark:border-slate-800">
                            <span className="text-[11px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">
                                Defined Project Scope
                            </span>
                            <div className="flex flex-wrap items-center gap-2">
                                {project?.khasra_number && (
                                    <span className="inline-flex items-center rounded-md bg-white px-2 py-0.5 text-[11px] font-medium text-slate-600 ring-1 ring-slate-200/80 dark:bg-slate-950 dark:text-slate-300 dark:ring-slate-700">
                                        Khasra: {project.khasra_number}
                                    </span>
                                )}
                                {project?.site_area && (
                                    <span className="inline-flex items-center rounded-md bg-white px-2 py-0.5 text-[11px] font-medium text-slate-600 ring-1 ring-slate-200/80 dark:bg-slate-950 dark:text-slate-300 dark:ring-slate-700">
                                        Area: {project.site_area}
                                    </span>
                                )}
                            </div>
                        </div>

                        {project?.scope_of_work ? (
                            <p className="mt-3 whitespace-pre-wrap break-words text-sm leading-relaxed text-slate-700 dark:text-slate-200">
                                {project.scope_of_work}
                            </p>
                        ) : (
                            <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-slate-300/80 bg-white/70 px-4 py-3.5 dark:border-slate-700 dark:bg-slate-950/40">
                                <div>
                                    <p className="text-xs font-semibold text-slate-700 dark:text-slate-200">
                                        No scope of work added yet.
                                    </p>
                                    <p className="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">
                                        Project scope deliverables and site instructions will appear here.
                                    </p>
                                </div>
                                {canEditScope && (
                                    <button
                                        type="button"
                                        onClick={openScopeModal}
                                        className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-500"
                                    >
                                        <span>+ Add Scope</span>
                                    </button>
                                )}
                            </div>
                        )}
                    </div>

                    {surveyPlans.length > 0 && (
                        <div className="space-y-3">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                Linked Survey Plans ({surveyPlans.length})
                            </p>
                            {surveyPlans.map((plan) => (
                                <SurveyPlanCard key={plan.id} plan={plan} />
                            ))}
                        </div>
                    )}
                </div>
            </SectionCard>

            {canEditScope && (
                <Modal show={showScopeModal} onClose={() => setShowScopeModal(false)} maxWidth="2xl">
                    <form onSubmit={submitScopeOfWork} className="p-6">
                        <div className="flex items-start justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                            <div>
                                <h3 className="text-base font-bold text-slate-900 dark:text-white">Edit Scope of Work</h3>
                                <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                    {project?.project_code} • {project?.name}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowScopeModal(false)}
                                className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="mt-4">
                            <label className="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                Scope of Work Details
                            </label>
                            <textarea
                                rows={6}
                                maxLength={5000}
                                value={scopeOfWorkForm.data.scope_of_work}
                                onChange={(e) => scopeOfWorkForm.setData("scope_of_work", e.target.value)}
                                placeholder="Enter detailed project scope of work, surveying requirements, CAD deliverables, milestones, or special instructions..."
                                className="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-xs focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                            />
                            <div className="mt-1.5 flex items-center justify-between text-[11px] text-slate-400">
                                <span>
                                    {scopeOfWorkForm.errors.scope_of_work ? (
                                        <span className="text-rose-500 font-medium">{scopeOfWorkForm.errors.scope_of_work}</span>
                                    ) : (
                                        "Visible to the project team on Project Details."
                                    )}
                                </span>
                                <span>{(scopeOfWorkForm.data.scope_of_work || "").length} / 5000</span>
                            </div>
                        </div>

                        <div className="mt-5 flex items-center justify-end gap-2.5 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setShowScopeModal(false)}
                                className="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={scopeOfWorkForm.processing}
                                className="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-500 disabled:opacity-60"
                            >
                                {scopeOfWorkForm.processing ? "Saving..." : "Save Scope of Work"}
                            </button>
                        </div>
                    </form>
                </Modal>
            )}

            <SurveySubmissionQueueCard
                title="Survey Submission Queue"
                description="Review outcomes with full GPS/photos/report references before drafting starts."
                emptyDescription="Submitted field-duty reports render here with full GPS/photos/report payloads without manual frontend changes."
                submissions={project?.survey_submissions}
                projectCode={project?.project_code}
                projectName={project?.name}
            />
        </div>
    );
}
