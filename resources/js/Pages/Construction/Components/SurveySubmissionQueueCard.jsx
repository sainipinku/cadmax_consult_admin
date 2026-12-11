import { useState } from "react";
import Modal from "@/Components/Modal";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import EmptyState from "@/Pages/Construction/Components/EmptyState";
import FieldNotesDisplay from "@/Pages/Construction/Components/FieldNotesDisplay";
import ExpandableLocationMapCard from "@/Components/ExpandableLocationMapCard";
import { toSafePublicUrl } from "@/lib/constructionDocuments";
import { resolveGpsLocationStatus } from "@/lib/gpsStatus";

function formatSubmissionDateTime(value) {
    if (!value) return "";
    try {
        return new Date(value).toLocaleString("en-IN", {
            day: "2-digit",
            month: "short",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit",
        });
    } catch {
        return String(value);
    }
}

function formatMetricNumber(value) {
    if (value === null || value === undefined || value === "") return "-";
    const numeric = Number(value);
    if (!Number.isFinite(numeric)) return String(value);
    return new Intl.NumberFormat("en-IN", { maximumFractionDigits: 2 }).format(numeric);
}

function SubmissionMetric({ label, value, span = "" }) {
    return (
        <div className={span}>
            <p className="text-[11px] uppercase tracking-wide text-slate-400">{label}</p>
            <p className="mt-0.5 font-semibold text-slate-800 dark:text-slate-100">{value ?? "-"}</p>
        </div>
    );
}

function SubmissionFileLink({ path, span = "" }) {
    const href = toSafePublicUrl(path);
    if (!href) return <div className={span} />;
    const fileName = String(path).split("/").pop() || "document";

    return (
        <div className={span}>
            <p className="text-[11px] uppercase tracking-wide text-slate-400">Report / File</p>
            <a
                href={href}
                target="_blank"
                rel="noreferrer noopener"
                className="mt-0.5 inline-flex items-center gap-1.5 rounded-md border border-emerald-200 bg-emerald-50 px-2 py-1 text-[11px] font-medium text-emerald-700 hover:bg-emerald-100 dark:border-emerald-900/40 dark:bg-emerald-950/30 dark:text-emerald-300 dark:hover:bg-emerald-950/60"
            >
                <span>📄</span>
                <span className="truncate max-w-[220px]">{fileName}</span>
            </a>
        </div>
    );
}

function SubmissionPhotoGrid({ photos = [], maxVisible = null, className = "" }) {
    const safePhotos = (Array.isArray(photos) ? photos : [])
        .map((photo) => toSafePublicUrl(typeof photo === "string" ? photo : photo?.url || photo?.path || ""))
        .filter(Boolean);

    if (!safePhotos.length) return null;

    const displayed = maxVisible && safePhotos.length > maxVisible ? safePhotos.slice(0, maxVisible) : safePhotos;
    const hiddenCount = safePhotos.length - displayed.length;

    return (
        <div className={`grid gap-2 sm:grid-cols-3 ${className}`.trim()}>
            {displayed.map((href, idx) => (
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
                    {hiddenCount > 0 && idx === displayed.length - 1 ? (
                        <span className="absolute inset-0 flex items-center justify-center bg-slate-900/60 text-xs font-bold text-white">
                            +{hiddenCount} more
                        </span>
                    ) : null}
                </a>
            ))}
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

function SurveySubmissionItem({ submission, compact = false }) {
    const [showInlineNotes, setShowInlineNotes] = useState(false);

    const visit = submission.survey_visit;
    const gpsStatus = visit ? resolveGpsLocationStatus(visit) : null;
    const submitterName = submission.submitted_by?.name || submission.submittedBy?.name || "Unknown";
    const reviewerLabel = submission.reviewed_by?.name
        ? submission.reviewed_by.name
        : submission.reviewed_at
            ? "authorized reviewer"
            : "Pending review";
    const hasRemarksOrNotes = Boolean(visit?.remarks || visit?.notes);
    const shouldRenderNotes = hasRemarksOrNotes && (!compact || showInlineNotes);

    return (
        <div className="rounded-2xl border border-slate-200/70 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-900">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-medium text-slate-900 dark:text-white">
                        Visit #{submission.survey_visit_id}
                    </p>
                    <p className="mt-1 text-xs text-slate-500">
                        Submitted by{" "}
                        <span className="font-medium text-slate-700 dark:text-slate-200">{submitterName}</span>
                        {" • "}
                        {formatSubmissionDateTime(submission.submitted_at) || "No timestamp"}
                    </p>
                </div>
                <div className="flex flex-wrap items-center justify-end gap-1.5">
                    <StatusBadge value={submission.status_key || submission.status} />
                    {gpsStatus?.hasCoords ? (
                        <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold ${gpsStatus.badgeClass}`}>
                            <span className={`h-1.5 w-1.5 rounded-full ${gpsStatus.dotClass}`} />
                            {gpsStatus.label}
                        </span>
                    ) : null}
                </div>
            </div>

            <p className="mt-2 text-sm text-slate-500">Reviewed by {reviewerLabel}</p>
            <p className="mt-1.5 whitespace-pre-wrap break-words text-sm text-slate-600 dark:text-slate-300">
                {submission.review_notes || "No review notes yet."}
            </p>

            {visit ? (
                <div className="mt-3.5 grid gap-2 border-t border-slate-200 pt-3 text-xs sm:grid-cols-2 dark:border-slate-700">
                    <SubmissionMetric label="Points" value={visit.total_points_captured} />
                    <SubmissionMetric label="Distance (m)" value={formatMetricNumber(visit.distance_covered_m)} />
                    <SubmissionMetric label="Elevation (m)" value={formatMetricNumber(visit.elevation_m)} />
                    <SubmissionMetric label="Day" value={visit.day_number} />
                    {!gpsStatus?.hasCoords && visit.check_in_at ? (
                        <SubmissionMetric label="Checked in" value={formatSubmissionDateTime(visit.check_in_at)} span="sm:col-span-2" />
                    ) : null}
                    <SubmissionFileLink path={visit.file_path} span="sm:col-span-2" />
                </div>
            ) : null}

            {gpsStatus?.hasCoords ? (
                <ExpandableLocationMapCard
                    className="mt-3"
                    latitude={visit.check_in_latitude}
                    longitude={visit.check_in_longitude}
                    gpsDistanceMeters={visit.gps_distance_meters}
                    gpsVerified={visit.gps_verified}
                    title={`Visit #${submission.survey_visit_id} Field Pin`}
                    submittedBy={submitterName}
                    timestamp={formatSubmissionDateTime(submission.submitted_at) || ""}
                    compactHeight={compact ? 140 : 165}
                />
            ) : null}

            {visit?.photos?.length ? (
                <SubmissionPhotoGrid photos={visit.photos} maxVisible={compact ? 3 : null} className="mt-3" />
            ) : null}

            {compact && hasRemarksOrNotes ? (
                <div className="mt-3 border-t border-slate-200/70 pt-2.5 dark:border-slate-800">
                    <button
                        type="button"
                        onClick={() => setShowInlineNotes((prev) => !prev)}
                        className="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300"
                    >
                        <span>📋</span>
                        <span>{showInlineNotes ? "Hide Field Notes & Remarks" : "Show Field Notes & Remarks"}</span>
                    </button>
                </div>
            ) : null}

            {shouldRenderNotes ? (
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
        </div>
    );
}

/**
 * Displays only the latest field submission inline so the Scope & Queue row stays compact,
 * with a "View More" icon trigger that opens all submissions inside a scrollable Modal popup.
 */
export default function SurveySubmissionQueueCard({
    title = "Survey Submission Queue",
    description = "Review outcomes with full GPS/photos/report references before drafting starts.",
    submissions = [],
    emptyDescription = "Submitted field-duty reports render here with full GPS/photos/report payloads without manual frontend changes.",
    projectCode = "",
    projectName = "",
}) {
    const [showAllModal, setShowAllModal] = useState(false);

    const submissionList = Array.isArray(submissions) ? submissions : [];
    const visibleSubmissions = submissionList.slice(0, 1);
    const hasMoreSubmissions = submissionList.length > 1;
    const extraCount = Math.max(0, submissionList.length - 1);

    return (
        <>
            <SectionCard
                title={title}
                description={description}
                className="flex flex-col"
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="inline-flex items-center rounded-full border border-slate-200 bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                            {submissionList.length} {submissionList.length === 1 ? "Submission" : "Submissions"}
                        </span>
                        {hasMoreSubmissions ? (
                            <button
                                type="button"
                                onClick={() => setShowAllModal(true)}
                                title={`View all ${submissionList.length} submissions`}
                                aria-label="View More Submissions"
                                className="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 shadow-2xs transition hover:border-emerald-300 hover:bg-emerald-100 dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/25"
                            >
                                <EyeIcon className="h-3.5 w-3.5" />
                                <span>View More</span>
                            </button>
                        ) : null}
                    </div>
                }
            >
                {visibleSubmissions.length ? (
                    <div className="space-y-3">
                        {visibleSubmissions.map((submission, index) => (
                            <SurveySubmissionItem
                                key={submission.id ?? index}
                                submission={submission}
                                compact={true}
                            />
                        ))}

                        {hasMoreSubmissions ? (
                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5 dark:border-slate-800 dark:bg-slate-900/70">
                                <span className="text-xs font-medium text-slate-500 dark:text-slate-400">
                                    +{extraCount} more {extraCount === 1 ? "submission" : "submissions"} in queue
                                </span>
                                <button
                                    type="button"
                                    onClick={() => setShowAllModal(true)}
                                    className="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 shadow-2xs transition hover:border-emerald-300 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/25"
                                >
                                    <EyeIcon className="h-3.5 w-3.5" />
                                    <span>View More</span>
                                    <span className="inline-flex items-center justify-center rounded-full bg-emerald-600 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white dark:bg-emerald-500">
                                        {submissionList.length}
                                    </span>
                                    <span aria-hidden="true">↗</span>
                                </button>
                            </div>
                        ) : null}
                    </div>
                ) : (
                    <EmptyState title="No survey submissions yet." description={emptyDescription} />
                )}
            </SectionCard>

            <Modal show={showAllModal} onClose={() => setShowAllModal(false)} maxWidth="5xl" flush>
                <div className="flex max-h-[85vh] flex-col overflow-hidden bg-white dark:bg-slate-900">
                    <div className="flex items-start justify-between gap-3 border-b border-slate-200/80 px-6 py-4 dark:border-slate-800">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-bold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                    <EyeIcon className="h-3.5 w-3.5" />
                                    <span>{submissionList.length} Total</span>
                                </span>
                                <h3 className="text-base font-bold text-slate-900 dark:text-white">
                                    All Survey Submissions ({submissionList.length})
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
                            aria-label="Close survey submissions popup"
                            className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                        >
                            ✕
                        </button>
                    </div>

                    <div className="flex-1 space-y-3 overflow-y-auto px-6 py-4">
                        {submissionList.map((submission, index) => (
                            <SurveySubmissionItem
                                key={submission.id ?? index}
                                submission={submission}
                                compact={false}
                            />
                        ))}
                    </div>

                    <div className="flex items-center justify-between gap-3 border-t border-slate-200/80 bg-slate-50/70 px-6 py-3 dark:border-slate-800 dark:bg-slate-900/80">
                        <span className="text-xs text-slate-500 dark:text-slate-400">
                            Showing all {submissionList.length} {submissionList.length === 1 ? "submission" : "submissions"}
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
