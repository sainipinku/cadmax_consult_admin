import { useEffect, useState } from "react";
import { useForm } from "@inertiajs/react";
import { toast } from "react-hot-toast";
import Modal from "@/Components/Modal";

const resolveAssignUrl = (projectId, isAdminVariant) => {
    const routeName = isAdminVariant
        ? "admin.construction.projects.assign-senior-survey"
        : "super.construction.projects.assign-senior-survey";
    try {
        return route(routeName, projectId);
    } catch {
        return `/${isAdminVariant ? "admin" : "super"}/construction/projects/${projectId}/assign-senior-survey`;
    }
};

export default function AssignSeniorSurveyButton({
    projectId,
    projectName = "",
    candidates = [],
    assignedSenior = null,
    canAssign = false,
    isAdminVariant = false,
    compact = false,
}) {
    const [open, setOpen] = useState(false);
    const list = Array.isArray(candidates) ? candidates : [];

    const form = useForm({
        member_id: assignedSenior?.id
            ? String(assignedSenior.id)
            : list[0]?.id
                ? String(list[0].id)
                : "",
    });

    useEffect(() => {
        if (!open) return;
        form.setData(
            "member_id",
            assignedSenior?.id
                ? String(assignedSenior.id)
                : list[0]?.id
                    ? String(list[0].id)
                    : ""
        );
        form.clearErrors();
    }, [open, assignedSenior?.id, list.length]);

    if (list.length === 0) {
        return (
            <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                No Senior Survey Men
            </span>
        );
    }

    if (list.length === 1) {
        const soleName = assignedSenior?.name || list[0]?.name || "Senior Survey Men";
        return (
            <span
                className="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800 dark:border-emerald-800/70 dark:bg-emerald-950/50 dark:text-emerald-200"
                title="Automatically assigned (only Senior Survey Men in company)"
            >
                <span className="max-w-[140px] truncate">{soleName}</span>
                <span className="rounded bg-emerald-200/80 px-1 py-0.5 text-[9px] font-bold uppercase tracking-wide text-emerald-900 dark:bg-emerald-800 dark:text-emerald-100">
                    Auto
                </span>
            </span>
        );
    }

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!form.data.member_id) {
            toast.error("Please select a Senior Survey Men.");
            return;
        }

        form.post(resolveAssignUrl(projectId, isAdminVariant), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                toast.success("Senior Survey Men assigned to project.");
            },
            onError: (errors) => {
                const firstErr = Object.values(errors || {})[0];
                if (firstErr) toast.error(String(firstErr));
            },
        });
    };

    return (
        <>
            <div className={`inline-flex flex-wrap items-center gap-1.5 ${compact ? "" : "gap-2"}`}>
                {assignedSenior?.name ? (
                    <span
                        className="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-800 dark:border-indigo-800/70 dark:bg-indigo-950/50 dark:text-indigo-200"
                        title={`Assigned Senior Survey Men: ${assignedSenior.name}`}
                    >
                        <span className="max-w-[130px] truncate">{assignedSenior.name}</span>
                    </span>
                ) : (
                    <span className="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/50 dark:text-amber-200">
                        Unassigned
                    </span>
                )}

                {canAssign && (
                    <button
                        type="button"
                        onClick={() => setOpen(true)}
                        className="inline-flex items-center rounded-lg border border-indigo-300 bg-indigo-600 px-2.5 py-1 text-[10px] font-semibold text-white shadow-2xs transition hover:bg-indigo-700 cursor-pointer"
                    >
                        {assignedSenior
                            ? compact
                                ? "Change"
                                : "Change Senior Survey"
                            : compact
                                ? "Assign"
                                : "Assign Senior Survey"}
                    </button>
                )}
            </div>

            <Modal show={open} maxWidth="md" onClose={() => setOpen(false)}>
                <form onSubmit={handleSubmit} className="p-5">
                    <div className="flex items-start justify-between gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
                        <div>
                            <h3 className="text-base font-bold text-slate-900 dark:text-white">
                                Assign Senior Survey Men
                            </h3>
                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                {projectName
                                    ? `Select who will manage "${projectName}".`
                                    : "Select the Senior Survey Men for this project."}
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                        >
                            ✕
                        </button>
                    </div>

                    <div className="mt-4 space-y-3">
                        <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                            Senior Survey Men *
                            <select
                                value={form.data.member_id}
                                onChange={(e) => form.setData("member_id", e.target.value)}
                                className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                required
                            >
                                <option value="">Select Senior Survey Men...</option>
                                {list.map((person) => (
                                    <option key={person.id} value={String(person.id)}>
                                        {person.name}
                                        {person.employee_code ? ` (${person.employee_code})` : ""}
                                        {person.email ? ` — ${person.email}` : ""}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {form.errors.member_id && (
                            <p className="text-xs font-medium text-rose-600">{form.errors.member_id}</p>
                        )}
                    </div>

                    <div className="mt-5 flex items-center justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            className="rounded-lg bg-slate-100 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-indigo-700 disabled:opacity-60"
                        >
                            {form.processing ? "Saving..." : "Save Assignment"}
                        </button>
                    </div>
                </form>
            </Modal>
        </>
    );
}
