import { useEffect, useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import { toast } from "react-hot-toast";
import { route } from "ziggy-js";
import {
    FaBell,
    FaCheckDouble,
    FaChevronDown,
    FaChevronRight,
    FaFilter,
    FaSave,
    FaSearch,
    FaTimesCircle,
} from "react-icons/fa";

const getCsrfToken = () =>
    document?.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

function safeNotificationsUpdateUrl(projectId) {
    const isAdminPrefix =
        typeof window !== "undefined" && window.location?.pathname?.startsWith("/admin");

    if (isAdminPrefix) {
        try {
            return route("admin.construction.projects.notifications.update", projectId);
        } catch {
            return `/admin/construction/projects/${projectId}/notifications`;
        }
    }

    try {
        return route("super.construction.projects.notifications.update", projectId);
    } catch {
        return `/super/construction/projects/${projectId}/notifications`;
    }
}

function buildSettingsMap(sections = []) {
    const map = {};
    sections.forEach((section) => {
        (section.events || []).forEach((ev) => {
            map[ev.event_key] = ev.is_enabled !== false;
        });
    });
    return map;
}

function priorityBadgeClass(priority) {
    switch (String(priority || "").toLowerCase()) {
        case "critical":
            return "bg-rose-100 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800/70";
        case "important":
            return "bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800/70";
        default:
            return "bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700";
    }
}

/**
 * Dynamic notification configuration matrix usable at SuperAdmin/Company ("All Projects")
 * level or per-project level. All notifications default to enabled (checked). Unchecking any
 * notification prevents that action from firing notifications for the configured scope.
 */
export default function ProjectNotificationsTab({
    project = null,
    notificationSettingsData = { sections: [], total_count: 0, enabled_count: 0, seeded_from_db: true },
    canManage = true,
    saveUrl = null,
    extraPayload = null,
    reloadOnly = ["notificationSettingsData"],
    scopeTitle = null,
    scopeDescription = null,
}) {
    const sections = notificationSettingsData?.sections || [];

    const initialMap = useMemo(() => buildSettingsMap(sections), [sections]);
    const [settingsMap, setSettingsMap] = useState(initialMap);
    const [savedMap, setSavedMap] = useState(initialMap);
    const [searchQuery, setSearchQuery] = useState("");
    const [statusFilter, setStatusFilter] = useState("all"); // all | enabled | disabled | phase1
    const [collapsedSections, setCollapsedSections] = useState({});
    const [isSaving, setIsSaving] = useState(false);

    useEffect(() => {
        const nextMap = buildSettingsMap(sections);
        setSettingsMap(nextMap);
        setSavedMap(nextMap);
    }, [notificationSettingsData]);

    const allEventKeys = useMemo(() => Object.keys(settingsMap), [settingsMap]);

    const totalCount = allEventKeys.length;
    const enabledCount = useMemo(
        () => allEventKeys.filter((k) => Boolean(settingsMap[k])).length,
        [allEventKeys, settingsMap]
    );
    const disabledCount = totalCount - enabledCount;

    const hasUnsavedChanges = useMemo(
        () => allEventKeys.some((k) => Boolean(settingsMap[k]) !== Boolean(savedMap[k])),
        [allEventKeys, settingsMap, savedMap]
    );

    const toggleEvent = (eventKey) => {
        if (!canManage) return;
        setSettingsMap((prev) => ({
            ...prev,
            [eventKey]: !prev[eventKey],
        }));
    };

    const toggleSection = (sectionEvents, nextValue) => {
        if (!canManage) return;
        setSettingsMap((prev) => {
            const next = { ...prev };
            sectionEvents.forEach((ev) => {
                next[ev.event_key] = nextValue;
            });
            return next;
        });
    };

    const toggleAll = (nextValue) => {
        if (!canManage) return;
        setSettingsMap((prev) => {
            const next = {};
            Object.keys(prev).forEach((k) => {
                next[k] = nextValue;
            });
            return next;
        });
    };

    const toggleCollapse = (sectionCode) => {
        setCollapsedSections((prev) => ({
            ...prev,
            [sectionCode]: !prev[sectionCode],
        }));
    };

    const filteredSections = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();

        return sections
            .map((section) => {
                const matchingEvents = (section.events || []).filter((ev) => {
                    const isEnabled = Boolean(settingsMap[ev.event_key]);
                    if (statusFilter === "enabled" && !isEnabled) return false;
                    if (statusFilter === "disabled" && isEnabled) return false;
                    if (statusFilter === "phase1" && Number(ev.phase) !== 1) return false;

                    if (q !== "") {
                        const haystack = [
                            ev.label,
                            ev.event_key,
                            ev.recipient_label,
                            ev.trigger_description,
                            section.section_name,
                        ]
                            .filter(Boolean)
                            .join(" ")
                            .toLowerCase();
                        if (!haystack.includes(q)) return false;
                    }

                    return true;
                });

                const sectionAllEvents = section.events || [];
                const sectionEnabledCount = sectionAllEvents.filter((ev) => Boolean(settingsMap[ev.event_key])).length;

                return {
                    ...section,
                    filteredEvents: matchingEvents,
                    liveEnabledCount: sectionEnabledCount,
                    liveTotalCount: sectionAllEvents.length,
                };
            })
            .filter((section) => section.filteredEvents.length > 0);
    }, [sections, settingsMap, searchQuery, statusFilter]);

    const handleSave = async () => {
        if (!canManage || isSaving) return;
        const targetUrl = saveUrl || (project?.id ? safeNotificationsUpdateUrl(project.id) : null);
        if (!targetUrl) {
            toast.error("No target endpoint configured for saving notification settings.");
            return;
        }

        setIsSaving(true);

        try {
            const requestBody = {
                ...(extraPayload || {}),
                settings: settingsMap,
            };

            const response = await fetch(targetUrl, {
                method: "PUT",
                credentials: "same-origin",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": getCsrfToken(),
                },
                body: JSON.stringify(requestBody),
            });

            const payload = await response.json().catch(() => ({}));
            if (response.ok && payload?.success !== false) {
                setSavedMap({ ...settingsMap });
                toast.success(payload?.message || "Notification settings saved.");
                if (Array.isArray(reloadOnly) && reloadOnly.length > 0) {
                    router.reload({ only: reloadOnly, preserveScroll: true });
                } else {
                    router.reload({ preserveScroll: true });
                }
            } else {
                toast.error(payload?.message || "Failed to save notification settings.");
            }
        } catch {
            toast.error("Network error while saving notification settings.");
        } finally {
            setIsSaving(false);
        }
    };

    const thBaseClass =
        "bg-emerald-50/70 dark:bg-emerald-950/50 border-t-0 border-b border-emerald-200/70 dark:border-emerald-800/50 first:rounded-none first:border-l-0 last:rounded-none last:border-r-0 px-4 py-3 text-[11px] font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300";

    return (
        <div className="space-y-4">
            {/* Header & Save Bar */}
            <div className="rounded-2xl border border-slate-200/90 bg-white p-4 sm:p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex min-w-0 flex-1 items-start gap-3">
                        <span className="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-200/80 dark:bg-emerald-950/60 dark:text-emerald-400 dark:ring-emerald-800/70">
                            <FaBell size={16} />
                        </span>
                        <div className="min-w-0 flex-1">
                            <h2 className="text-base sm:text-lg font-bold leading-snug text-slate-900 dark:text-white">
                                {scopeTitle || "Project Notification Controls"}
                            </h2>
                            <p className="mt-0.5 text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                                {scopeDescription ? (
                                    scopeDescription
                                ) : (
                                    <>
                                        All notifications are enabled by default. Uncheck any notification and save to stop it from firing for{" "}
                                        <span className="font-semibold text-slate-700 dark:text-slate-200">
                                            {project?.name || "this project"}
                                        </span>
                                        .
                                    </>
                                )}
                            </p>
                        </div>
                    </div>

                    <div className="flex shrink-0 flex-wrap items-center gap-2.5 lg:justify-end">
                        <span className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300">
                            {enabledCount} / {totalCount} Enabled
                        </span>
                        {disabledCount > 0 && (
                            <span className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border border-rose-200 bg-rose-50 px-3 py-1 text-xs font-semibold text-rose-700 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-300">
                                {disabledCount} Disabled
                            </span>
                        )}
                        {hasUnsavedChanges && (
                            <span className="inline-flex items-center whitespace-nowrap rounded-full border border-amber-300 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300">
                                Unsaved changes
                            </span>
                        )}

                        {canManage && (
                            <button
                                type="button"
                                onClick={handleSave}
                                disabled={isSaving}
                                className="inline-flex h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-xl bg-emerald-600 px-4 text-xs sm:text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:opacity-60"
                            >
                                <FaSave size={13} />
                                {isSaving ? "Saving..." : "Save Notification Settings"}
                            </button>
                        )}
                    </div>
                </div>

                {notificationSettingsData?.seeded_from_db === false && (
                    <div className="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/40 dark:text-amber-200">
                        Notification master catalog has not been seeded into the database yet (showing canonical defaults). Run{" "}
                        <code className="rounded bg-amber-100 px-1.5 py-0.5 font-mono dark:bg-amber-900/60">
                            php artisan migrate && php artisan db:seed --class=NotificationEventSeeder
                        </code>{" "}
                        to persist database catalog entries.
                    </div>
                )}

                {/* Search, Filter & Bulk Actions */}
                <div className="mt-4 flex flex-col gap-3 border-t border-slate-100 pt-4 lg:flex-row lg:items-center lg:justify-between dark:border-slate-800">
                    <div className="flex flex-1 flex-wrap items-center gap-2">
                        <div className="relative flex-1 min-w-[240px] max-w-lg">
                            <FaSearch className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" size={12} />
                            <input
                                type="text"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder="Search notification, recipient, or trigger..."
                                className="h-9 w-full rounded-xl border border-slate-200 bg-white pl-9 pr-3 text-xs sm:text-sm text-slate-700 placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200 dark:focus:ring-emerald-900/40"
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-1.5">
                            <FaFilter className="text-slate-400 mr-1" size={11} />
                            {[
                                { key: "all", label: "All" },
                                { key: "enabled", label: "Enabled" },
                                { key: "disabled", label: "Disabled" },
                                { key: "phase1", label: "Phase 1 Core" },
                            ].map((pill) => (
                                <button
                                    key={pill.key}
                                    type="button"
                                    onClick={() => setStatusFilter(pill.key)}
                                    className={`inline-flex h-9 items-center whitespace-nowrap rounded-lg px-3 text-xs font-semibold transition ${
                                        statusFilter === pill.key
                                            ? "bg-slate-900 text-white dark:bg-emerald-600"
                                            : "border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300"
                                    }`}
                                >
                                    {pill.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {canManage && (
                        <div className="flex shrink-0 items-center gap-2">
                            <button
                                type="button"
                                onClick={() => toggleAll(true)}
                                className="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-lg border border-emerald-200 bg-emerald-50 px-3 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300"
                            >
                                <FaCheckDouble size={11} /> Check All
                            </button>
                            <button
                                type="button"
                                onClick={() => toggleAll(false)}
                                className="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-lg border border-rose-200 bg-rose-50 px-3 text-xs font-semibold text-rose-700 transition hover:bg-rose-100 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-300"
                            >
                                <FaTimesCircle size={11} /> Uncheck All
                            </button>
                        </div>
                    )}
                </div>
            </div>

            {/* Sections A - J */}
            {filteredSections.length === 0 ? (
                <div className="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
                    No notifications match your current search or filter.
                </div>
            ) : (
                <div className="space-y-4">
                    {filteredSections.map((section) => {
                        const isCollapsed = Boolean(collapsedSections[section.section_code]);
                        const allSectionChecked = section.liveEnabledCount === section.liveTotalCount && section.liveTotalCount > 0;

                        return (
                            <div
                                key={section.section_code}
                                className="overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900"
                            >
                                {/* Section Header */}
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/80 px-5 py-3.5 dark:border-slate-800 dark:bg-slate-800/50">
                                    <button
                                        type="button"
                                        onClick={() => toggleCollapse(section.section_code)}
                                        className="flex min-w-0 items-center gap-2.5 text-left"
                                    >
                                        <span className="inline-flex h-5 w-5 shrink-0 items-center justify-center text-slate-400">
                                            {isCollapsed ? <FaChevronRight size={12} /> : <FaChevronDown size={12} />}
                                        </span>
                                        <span className="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-slate-900 text-xs font-bold text-white dark:bg-emerald-600">
                                            {section.section_code}
                                        </span>
                                        <span className="text-sm font-bold text-slate-900 dark:text-white">
                                            {section.section_name}
                                        </span>
                                        <span className="shrink-0 whitespace-nowrap rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-700">
                                            {section.liveEnabledCount} / {section.liveTotalCount} enabled
                                        </span>
                                    </button>

                                    {canManage && (
                                        <label className="inline-flex shrink-0 items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700 dark:text-slate-200 select-none">
                                            <input
                                                type="checkbox"
                                                checked={allSectionChecked}
                                                onChange={(e) => toggleSection(section.events || [], e.target.checked)}
                                                className="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                            />
                                            <span>{allSectionChecked ? "All Checked" : "Check All in Section"}</span>
                                        </label>
                                    )}
                                </div>

                                {/* Section Table */}
                                {!isCollapsed && (
                                    <div className="overflow-x-auto">
                                        <table className="w-full min-w-[820px] table-fixed divide-y divide-slate-100 text-xs sm:text-sm dark:divide-slate-800">
                                            <colgroup>
                                                <col className="w-20" />
                                                <col className="w-[34%]" />
                                                <col className="w-[20%]" />
                                                <col />
                                                <col className="w-28" />
                                            </colgroup>
                                            <thead>
                                                <tr>
                                                    <th className={`${thBaseClass} text-center`}>Active</th>
                                                    <th className={`${thBaseClass} text-left`}>Notification</th>
                                                    <th className={`${thBaseClass} text-left`}>Recipient</th>
                                                    <th className={`${thBaseClass} text-left`}>Trigger Action</th>
                                                    <th className={`${thBaseClass} text-center`}>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                {section.filteredEvents.map((ev) => {
                                                    const checked = Boolean(settingsMap[ev.event_key]);
                                                    return (
                                                        <tr
                                                            key={ev.event_key}
                                                            onClick={() => canManage && toggleEvent(ev.event_key)}
                                                            className={`transition ${
                                                                canManage ? "cursor-pointer hover:bg-slate-50/80 dark:hover:bg-slate-800/30" : ""
                                                            } ${!checked ? "bg-rose-50/30 dark:bg-rose-950/10" : ""}`}
                                                        >
                                                            <td
                                                                className="px-4 py-3.5 text-center align-middle"
                                                                onClick={(e) => e.stopPropagation()}
                                                            >
                                                                <input
                                                                    type="checkbox"
                                                                    checked={checked}
                                                                    disabled={!canManage}
                                                                    onChange={() => toggleEvent(ev.event_key)}
                                                                    aria-label={`Toggle ${ev.label}`}
                                                                    className="mx-auto block h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 disabled:opacity-60 cursor-pointer"
                                                                />
                                                            </td>
                                                            <td className="px-4 py-3.5 align-middle whitespace-normal">
                                                                <div className="flex flex-wrap items-center gap-1.5">
                                                                    <span
                                                                        className={`font-semibold ${
                                                                            checked
                                                                                ? "text-slate-900 dark:text-white"
                                                                                : "text-slate-500 line-through dark:text-slate-400"
                                                                        }`}
                                                                    >
                                                                        {ev.label}
                                                                    </span>
                                                                    <span
                                                                        className={`rounded-full border px-2 py-0.5 text-[10px] font-semibold capitalize ${priorityBadgeClass(
                                                                            ev.priority
                                                                        )}`}
                                                                    >
                                                                        {ev.priority}
                                                                    </span>
                                                                    {Number(ev.phase) === 1 && (
                                                                        <span className="rounded-full border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 dark:border-indigo-800/70 dark:bg-indigo-950/50 dark:text-indigo-300">
                                                                            Phase 1{ev.phase1_priority ? ` · ${ev.phase1_priority}` : ""}
                                                                        </span>
                                                                    )}
                                                                    {!ev.is_project_configurable && (
                                                                        <span
                                                                            className="rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-[10px] font-medium text-sky-700 dark:border-sky-800/70 dark:bg-sky-950/50 dark:text-sky-300"
                                                                            title="Account/System events without a project context use global defaults"
                                                                        >
                                                                            System / Global
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                <div className="mt-0.5 font-mono text-[10px] text-slate-400">
                                                                    {ev.event_key}
                                                                </div>
                                                            </td>
                                                            <td className="px-4 py-3.5 align-middle whitespace-normal text-xs sm:text-[13px] text-slate-700 dark:text-slate-300">
                                                                {ev.recipient_label || "-"}
                                                            </td>
                                                            <td className="px-4 py-3.5 align-middle whitespace-normal text-xs sm:text-[13px] text-slate-600 dark:text-slate-400">
                                                                {ev.trigger_description || "-"}
                                                            </td>
                                                            <td className="px-4 py-3.5 text-center align-middle">
                                                                {checked ? (
                                                                    <span className="inline-flex min-w-[76px] justify-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                                                                        Enabled
                                                                    </span>
                                                                ) : (
                                                                    <span className="inline-flex min-w-[76px] justify-center rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-semibold text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">
                                                                        Disabled
                                                                    </span>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}

            {/* Bottom Sticky Save Bar when Unsaved */}
            {canManage && hasUnsavedChanges && (
                <div className="sticky bottom-4 z-20 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-emerald-200 bg-white/95 px-5 py-3 shadow-lg backdrop-blur-md dark:border-emerald-800 dark:bg-slate-900/95">
                    <span className="text-xs sm:text-sm font-medium text-slate-700 dark:text-slate-200">
                        You have unsaved notification changes ({enabledCount} / {totalCount} enabled).
                    </span>
                    <button
                        type="button"
                        onClick={handleSave}
                        disabled={isSaving}
                        className="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-xl bg-emerald-600 px-4 py-2 text-xs sm:text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:opacity-60"
                    >
                        <FaSave size={13} />
                        {isSaving ? "Saving..." : "Save Notification Settings"}
                    </button>
                </div>
            )}
        </div>
    );
}
