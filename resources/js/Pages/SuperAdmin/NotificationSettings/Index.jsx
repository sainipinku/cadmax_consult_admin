import React, { useState } from "react";
import { Head, router } from "@inertiajs/react";
import AuthenticatedLayout from "../Layouts/AuthenticatedLayout";
import toast from "react-hot-toast";
import { FaBell, FaBroadcastTower, FaHistory, FaSave, FaSlidersH } from "react-icons/fa";

const getCsrfToken = () =>
    document?.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

export default function Index({
    selectedProjectId = null,
    projects = [],
    effective = {},
    dispatchLogs = [],
    appVersions = [],
}) {
    const [activeTab, setActiveTab] = useState("rules");
    const [form, setForm] = useState({ ...effective });
    const [savingRules, setSavingRules] = useState(false);

    const [appForm, setAppForm] = useState({
        platform: "all",
        version_code: "",
        version_name: "",
        is_mandatory: false,
        release_notes: "",
    });
    const [broadcasting, setBroadcasting] = useState(false);

    const handleProjectSwitch = (projectIdValue) => {
        const query = projectIdValue ? { project_id: projectIdValue } : {};
        router.get(route("super.notification_settings.index"), query, { preserveScroll: true });
    };

    const handleSaveRules = async (e) => {
        e.preventDefault();
        setSavingRules(true);
        try {
            const res = await fetch(route("super.notification_settings.update_rules"), {
                method: "PUT",
                credentials: "same-origin",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": getCsrfToken(),
                },
                body: JSON.stringify({
                    ...form,
                    project_id: selectedProjectId || null,
                }),
            });
            const data = await res.json();
            if (data?.success) {
                toast.success("Notification rules updated.");
                if (data.effective) setForm(data.effective);
            } else {
                toast.error(data?.message || "Failed to update rules.");
            }
        } catch {
            toast.error("Error saving notification rules.");
        } finally {
            setSavingRules(false);
        }
    };

    const handleBroadcastAppUpdate = async (e) => {
        e.preventDefault();
        setBroadcasting(true);
        try {
            const res = await fetch(route("super.notification_settings.broadcast_app_update"), {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": getCsrfToken(),
                },
                body: JSON.stringify(appForm),
            });
            const data = await res.json();
            if (data?.success) {
                toast.success(data.message || "App update broadcasted.");
                router.reload({ only: ["appVersions"] });
            } else {
                toast.error(data?.message || "Failed to broadcast app update.");
            }
        } catch {
            toast.error("Error broadcasting app update.");
        } finally {
            setBroadcasting(false);
        }
    };

    const numberFields = [
        ["geofence_radius_meters", "Geofence Radius (meters)"],
        ["gps_max_accuracy_meters", "GPS Max Accuracy Ceiling (meters)"],
        ["gps_signal_lost_minutes", "GPS Signal Lost Timeout (minutes)"],
        ["gps_no_movement_minutes", "No Movement Window (minutes)"],
        ["gps_no_movement_radius_meters", "No Movement Radius (meters)"],
        ["gps_unusual_speed_kmh", "Unusual Movement Speed Limit (km/h)"],
        ["assignment_acceptance_timeout_minutes", "Assignment Acceptance Timeout (minutes)"],
        ["task_not_started_grace_minutes", "Task Not Started Grace (minutes)"],
        ["task_overdue_escalation_minutes", "Task Overdue Escalation (minutes)"],
        ["approval_sla_hours", "Approval Pending SLA (hours)"],
        ["approval_escalation_hours", "Approval Overdue Escalation (hours)"],
        ["project_deadline_warning_days", "Project Deadline Warning (days)"],
        ["project_starting_soon_days", "Project Starting Soon Window (days)"],
        ["project_inactivity_days", "Project Inactivity Threshold (days)"],
        ["vehicle_doc_expiry_warning_days", "Vehicle Document Expiry Warning (days)"],
        ["trip_delay_grace_minutes", "Trip Delay Grace (minutes)"],
        ["duplicate_cooldown_minutes", "Duplicate Alert Cooldown (minutes)"],
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Notification Rules & Delivery Logs" />

            <div className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-white">
                            <FaBell className="text-emerald-600" />
                            Track My Survey — Notification Rules & Delivery
                        </h1>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Configure geofences, reporting cutoffs, SLA escalations, app update alerts, and inspect delivery logs.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        {[
                            { key: "rules", label: "Rules & Geofencing", icon: FaSlidersH },
                            { key: "app_update", label: "App Update Alert", icon: FaBroadcastTower },
                            { key: "logs", label: "Delivery & Audit Logs", icon: FaHistory },
                        ].map(({ key, label, icon: Icon }) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => setActiveTab(key)}
                                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold ${
                                    activeTab === key
                                        ? "bg-slate-900 text-white dark:bg-emerald-600"
                                        : "border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                }`}
                            >
                                <Icon /> {label}
                            </button>
                        ))}
                    </div>
                </div>

                {activeTab === "rules" && (
                    <form
                        onSubmit={handleSaveRules}
                        className="space-y-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4 dark:border-slate-800">
                            <div>
                                <label className="block text-xs font-semibold uppercase text-slate-500">
                                    Rule Scope
                                </label>
                                <select
                                    value={selectedProjectId ?? ""}
                                    onChange={(e) => handleProjectSwitch(e.target.value)}
                                    className="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                >
                                    <option value="">Company-Wide Default Rules</option>
                                    {projects.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            Project Override: {p.name} ({p.project_code})
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <button
                                type="submit"
                                disabled={savingRules}
                                className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                            >
                                <FaSave /> {savingRules ? "Saving..." : "Save Rules"}
                            </button>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {numberFields.map(([field, label]) => (
                                <div key={field}>
                                    <label className="block text-xs font-medium text-slate-600 dark:text-slate-300">
                                        {label}
                                    </label>
                                    <input
                                        type="number"
                                        value={form[field] ?? ""}
                                        onChange={(e) => setForm({ ...form, [field]: Number(e.target.value) })}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                    />
                                </div>
                            ))}

                            <div>
                                <label className="block text-xs font-medium text-slate-600 dark:text-slate-300">
                                    Daily Report Cutoff Time (HH:MM IST)
                                </label>
                                <input
                                    type="time"
                                    value={form.daily_report_cutoff_time || "19:00"}
                                    onChange={(e) => setForm({ ...form, daily_report_cutoff_time: e.target.value })}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-medium text-slate-600 dark:text-slate-300">
                                    Attendance Cutoff Time (HH:MM IST)
                                </label>
                                <input
                                    type="time"
                                    value={form.attendance_cutoff_time || "10:30"}
                                    onChange={(e) => setForm({ ...form, attendance_cutoff_time: e.target.value })}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-3 border-t border-slate-100 pt-4 sm:grid-cols-3 dark:border-slate-800">
                            {[
                                ["escalate_critical_to_admin", "Escalate Critical Alerts to Admin"],
                                ["email_critical_escalations", "Send Email on Critical Escalations"],
                                ["email_admin_summaries", "Enable Admin Email Summaries"],
                            ].map(([flag, label]) => (
                                <label key={flag} className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(form[flag])}
                                        onChange={(e) => setForm({ ...form, [flag]: e.target.checked })}
                                        className="h-4 w-4 rounded border-slate-300 text-emerald-600"
                                    />
                                    <span>{label}</span>
                                </label>
                            ))}
                        </div>
                    </form>
                )}

                {activeTab === "app_update" && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <form
                            onSubmit={handleBroadcastAppUpdate}
                            className="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                        >
                            <h2 className="text-lg font-semibold text-slate-900 dark:text-white">
                                Broadcast App Update Available
                            </h2>
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-medium text-slate-600">Platform</label>
                                    <select
                                        value={appForm.platform}
                                        onChange={(e) => setAppForm({ ...appForm, platform: e.target.value })}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                                    >
                                        <option value="all">All Platforms</option>
                                        <option value="android">Android</option>
                                        <option value="ios">iOS</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="block text-xs font-medium text-slate-600">Version Code</label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="e.g. 210"
                                        value={appForm.version_code}
                                        onChange={(e) => setAppForm({ ...appForm, version_code: e.target.value })}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                                    />
                                </div>
                            </div>
                            <div>
                                <label className="block text-xs font-medium text-slate-600">Version Name</label>
                                <input
                                    type="text"
                                    required
                                    placeholder="e.g. 2.1.0"
                                    value={appForm.version_name}
                                    onChange={(e) => setAppForm({ ...appForm, version_name: e.target.value })}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-medium text-slate-600">Release Notes</label>
                                <textarea
                                    rows={3}
                                    value={appForm.release_notes}
                                    onChange={(e) => setAppForm({ ...appForm, release_notes: e.target.value })}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                                />
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={appForm.is_mandatory}
                                    onChange={(e) => setAppForm({ ...appForm, is_mandatory: e.target.checked })}
                                />
                                <span>Mandatory Update</span>
                            </label>
                            <button
                                type="submit"
                                disabled={broadcasting}
                                className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                            >
                                {broadcasting ? "Broadcasting..." : "Broadcast Update Notification"}
                            </button>
                        </form>

                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="mb-3 text-lg font-semibold text-slate-900 dark:text-white">
                                Recent App Releases
                            </h2>
                            <div className="space-y-3">
                                {appVersions.length === 0 ? (
                                    <p className="text-sm text-slate-500">No app update broadcasts recorded yet.</p>
                                ) : (
                                    appVersions.map((v) => (
                                        <div key={v.id} className="rounded-lg border border-slate-100 p-3 text-sm dark:border-slate-800">
                                            <div className="flex items-center justify-between font-semibold">
                                                <span>v{v.version_name} ({v.version_code}) — {v.platform}</span>
                                                {v.is_mandatory && (
                                                    <span className="rounded bg-rose-100 px-2 py-0.5 text-xs text-rose-700">Mandatory</span>
                                                )}
                                            </div>
                                            {v.release_notes && <p className="mt-1 text-xs text-slate-500">{v.release_notes}</p>}
                                        </div>
                                    ))
                                )}
                            </div>
                        </div>
                    </div>
                )}

                {activeTab === "logs" && (
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <table className="min-w-full divide-y divide-slate-200 text-xs dark:divide-slate-800">
                            <thead className="bg-slate-50 uppercase text-slate-500 dark:bg-slate-800/60">
                                <tr>
                                    <th className="px-4 py-3 text-left">Event</th>
                                    <th className="px-4 py-3 text-left">Channel</th>
                                    <th className="px-4 py-3 text-left">Recipient</th>
                                    <th className="px-4 py-3 text-left">Status</th>
                                    <th className="px-4 py-3 text-left">Attempts</th>
                                    <th className="px-4 py-3 text-left">Error</th>
                                    <th className="px-4 py-3 text-left">Created</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {dispatchLogs.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="px-4 py-6 text-center text-slate-500">
                                            No dispatch logs yet.
                                        </td>
                                    </tr>
                                ) : (
                                    dispatchLogs.map((log) => (
                                        <tr key={log.id}>
                                            <td className="px-4 py-2.5 font-medium text-slate-900 dark:text-white">
                                                {log.event_key}
                                            </td>
                                            <td className="px-4 py-2.5 uppercase">{log.channel}</td>
                                            <td className="px-4 py-2.5">
                                                {log.recipient_model} #{log.recipient_id}
                                            </td>
                                            <td className="px-4 py-2.5 font-semibold">{log.status}</td>
                                            <td className="px-4 py-2.5">{log.attempts}</td>
                                            <td className="px-4 py-2.5 text-rose-600">{log.error_message || "—"}</td>
                                            <td className="px-4 py-2.5 text-slate-400">
                                                {new Date(log.created_at).toLocaleString()}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
