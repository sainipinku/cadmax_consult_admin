// Mirrors App\Support\Construction\ProjectPortfolioClassifier so UI buckets match the backend.
const CANCELLED = ["cancelled", "canceled"];
const COMPLETED_STAGES = ["completed", "closed", "handed_over", "client_handover_completed", "project_closed"];
const COMPLETED_STATUSES = ["completed", "closed", "handed_over"];
const PENDING_STAGES = ["budget_pending", "draft", "pending", "on_hold"];
const PENDING_STATUSES = ["draft", "pending", "on_hold"];

export const PROJECT_BUCKETS = ["running", "completed", "pending", "cancelled"];

export function classifyProjectBucket(project) {
    const stage = String(project?.current_stage ?? "").trim().toLowerCase();
    const status = String(project?.status ?? "").trim().toLowerCase();

    if (CANCELLED.includes(stage) || CANCELLED.includes(status)) return "cancelled";
    if (COMPLETED_STAGES.includes(stage) || COMPLETED_STATUSES.includes(status)) return "completed";
    if (PENDING_STAGES.includes(stage)) return "pending";
    if (stage === "") {
        return status === "" || PENDING_STATUSES.includes(status) ? "pending" : "running";
    }
    return "running";
}
