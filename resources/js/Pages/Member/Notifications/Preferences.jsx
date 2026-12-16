import React, { useState } from "react";
import { Head, Link } from "@inertiajs/react";
import AuthenticatedLayout from "../Layouts/AuthenticatedLayout";
import toast from "react-hot-toast";
import { FaArrowLeft, FaLock, FaSave } from "react-icons/fa";

const getCsrfToken = () =>
    document?.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

export default function Preferences({ preferences = { categories: [], events: [] } }) {
    const [events, setEvents] = useState(preferences.events || []);
    const [saving, setSaving] = useState(false);

    const toggleChannel = (eventKey, channelField) => {
        setEvents((prev) =>
            prev.map((ev) => {
                if (ev.event_key !== eventKey || ev.policy_locked) return ev;
                return { ...ev, [channelField]: !ev[channelField] };
            })
        );
    };

    const handleSave = async () => {
        setSaving(true);
        try {
            const editable = events
                .filter((ev) => !ev.policy_locked)
                .map((ev) => ({
                    event_key: ev.event_key,
                    push_enabled: Boolean(ev.push_enabled),
                    email_enabled: Boolean(ev.email_enabled),
                    in_app_enabled: Boolean(ev.in_app_enabled),
                }));

            const res = await fetch("/member/notifications/preferences", {
                method: "PUT",
                credentials: "same-origin",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": getCsrfToken(),
                },
                body: JSON.stringify({ items: editable }),
            });

            const payload = await res.json();
            if (payload?.success) {
                if (payload?.data?.events) {
                    setEvents(payload.data.events);
                }
                toast.success("Notification preferences saved.");
            } else {
                toast.error(payload?.message || "Failed to save preferences.");
            }
        } catch {
            toast.error("Network error while saving preferences.");
        } finally {
            setSaving(false);
        }
    };

    return (
        <AuthenticatedLayout>
            <Head title="Notification Preferences" />

            <div className="mx-auto max-w-5xl space-y-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <Link
                            href="/member/notifications"
                            className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-600 hover:underline"
                        >
                            <FaArrowLeft /> Back to Notification Centre
                        </Link>
                        <h1 className="mt-1 text-2xl font-bold text-slate-900 dark:text-white">
                            Notification Preferences
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Customize non-critical alerts. Critical operational, GPS, and security alerts are governed by company policy.
                        </p>
                    </div>

                    <button
                        type="button"
                        disabled={saving}
                        onClick={handleSave}
                        className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                    >
                        <FaSave /> {saving ? "Saving..." : "Save Preferences"}
                    </button>
                </div>

                <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <table className="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                            <tr>
                                <th className="px-4 py-3 text-left">Notification Event</th>
                                <th className="px-4 py-3 text-left">Priority</th>
                                <th className="px-4 py-3 text-center">Mobile Push</th>
                                <th className="px-4 py-3 text-center">In-App</th>
                                <th className="px-4 py-3 text-center">Email</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {events.map((ev) => (
                                <tr key={ev.event_key} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-2 font-medium text-slate-900 dark:text-white">
                                            <span>{ev.label}</span>
                                            {ev.policy_locked && (
                                                <span className="inline-flex items-center gap-1 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                    <FaLock size={9} /> Policy Locked
                                                </span>
                                            )}
                                        </div>
                                        <span className="text-xs text-slate-400">Section {ev.section}</span>
                                    </td>
                                    <td className="px-4 py-3 capitalize text-xs font-semibold text-slate-600 dark:text-slate-300">
                                        {ev.priority}
                                    </td>
                                    {["push_enabled", "in_app_enabled", "email_enabled"].map((field) => (
                                        <td key={field} className="px-4 py-3 text-center">
                                            <input
                                                type="checkbox"
                                                checked={Boolean(ev[field])}
                                                disabled={ev.policy_locked}
                                                onChange={() => toggleChannel(ev.event_key, field)}
                                                className="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 disabled:opacity-50"
                                            />
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
