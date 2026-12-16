import React, { useCallback, useEffect, useState } from "react";
import { Head, Link, router } from "@inertiajs/react";
import AuthenticatedLayout from "../Layouts/AuthenticatedLayout";
import toast from "react-hot-toast";
import {
    FaBell,
    FaCheckDouble,
    FaCog,
    FaEnvelope,
    FaEnvelopeOpen,
    FaExclamationTriangle,
    FaTrash,
} from "react-icons/fa";

const getCsrfToken = () =>
    document?.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

const PRIORITY_STYLES = {
    critical: "bg-rose-100 text-rose-800 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800",
    important: "bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800",
    normal: "bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700",
};

export default function Index({
    categories = {},
    unread = 0,
    unreadByCategory = {},
    initialCategory = "all",
    initialStatus = "all",
}) {
    const [activeCategory, setActiveCategory] = useState(initialCategory);
    const [statusFilter, setStatusFilter] = useState(initialStatus);
    const [priorityFilter, setPriorityFilter] = useState("all");
    const [loading, setLoading] = useState(false);
    const [items, setItems] = useState([]);
    const [totalUnread, setTotalUnread] = useState(unread);
    const [catUnread, setCatUnread] = useState(unreadByCategory);

    const requestJson = useCallback(async (url, options = {}) => {
        const res = await fetch(url, {
            credentials: "same-origin",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-Requested-With": "XMLHttpRequest",
                "X-CSRF-TOKEN": getCsrfToken(),
                ...(options.headers || {}),
            },
            ...options,
        });
        if (!res.ok) return null;
        return res.json();
    }, []);

    const loadNotifications = useCallback(async () => {
        setLoading(true);
        try {
            const params = new URLSearchParams({ per_page: "30" });
            if (activeCategory !== "all") params.set("category", activeCategory);
            if (statusFilter !== "all") params.set("status", statusFilter);
            if (priorityFilter !== "all") params.set("priority", priorityFilter);

            const payload = await requestJson(`/member/api/notifications/list?${params.toString()}`);
            if (payload?.success) {
                setItems(Array.isArray(payload?.data?.data) ? payload.data.data : []);
                setTotalUnread(Number(payload.unread ?? 0));
                if (payload.unread_by_category) {
                    setCatUnread(payload.unread_by_category);
                }
            }
        } finally {
            setLoading(false);
        }
    }, [activeCategory, statusFilter, priorityFilter, requestJson]);

    useEffect(() => {
        loadNotifications();
    }, [loadNotifications]);

    const toggleRead = async (n) => {
        const isUnread = n.status === "unread" && !n.viewed_at;
        const endpoint = isUnread
            ? `/member/api/notifications/${n.uuid}/read`
            : `/member/api/notifications/${n.uuid}/unread`;

        const payload = await requestJson(endpoint, { method: "PATCH" });
        if (payload?.success) {
            setTotalUnread(Number(payload.unread ?? 0));
            loadNotifications();
        }
    };

    const markAllRead = async () => {
        const payload = await requestJson("/member/api/notifications/read-all", { method: "PATCH" });
        if (payload?.success) {
            toast.success("Notifications marked as read.");
            loadNotifications();
        }
    };

    const deleteSingle = async (uuid) => {
        const payload = await requestJson(`/member/api/notifications/${uuid}`, { method: "DELETE" });
        if (payload?.success) {
            setItems((prev) => prev.filter((item) => item.uuid !== uuid));
            setTotalUnread(Number(payload.unread ?? 0));
        }
    };

    const openDeepLink = async (n) => {
        if (n.status === "unread" && !n.viewed_at) {
            await requestJson(`/member/api/notifications/${n.uuid}/read`, { method: "PATCH" });
        }
        const target =
            n?.data?.action_url ||
            (n?.project_id ? `/member/construction/projects/${n.project_id}` : "/member/construction/execution");
        router.visit(target);
    };

    return (
        <AuthenticatedLayout>
            <Head title="Notification Centre" />

            <div className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-white">
                            <FaBell className="text-emerald-600" />
                            Notification Centre
                            {totalUnread > 0 && (
                                <span className="rounded-full bg-emerald-600 px-2.5 py-0.5 text-xs font-semibold text-white">
                                    {totalUnread} unread
                                </span>
                            )}
                        </h1>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Field alerts, GPS boundary warnings, daily reports, fleet events, and system updates.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={markAllRead}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300"
                        >
                            <FaCheckDouble /> Mark all read
                        </button>
                        <Link
                            href="/member/notifications/preferences"
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                        >
                            <FaCog /> Alert Preferences
                        </Link>
                    </div>
                </div>

                {/* 5 In-App Categories */}
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        onClick={() => setActiveCategory("all")}
                        className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                            activeCategory === "all"
                                ? "bg-slate-900 text-white dark:bg-emerald-600"
                                : "bg-white text-slate-700 border border-slate-200 hover:bg-slate-50 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700"
                        }`}
                    >
                        All Categories ({totalUnread})
                    </button>
                    {Object.entries(categories).map(([key, label]) => {
                        const count = Number(catUnread?.[key] ?? 0);
                        return (
                            <button
                                key={key}
                                type="button"
                                onClick={() => setActiveCategory(key)}
                                className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                                    activeCategory === key
                                        ? "bg-slate-900 text-white dark:bg-emerald-600"
                                        : "bg-white text-slate-700 border border-slate-200 hover:bg-slate-50 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700"
                                }`}
                            >
                                {label}
                                {count > 0 && (
                                    <span className="ml-1.5 rounded-full bg-rose-600 px-1.5 py-0.5 text-[10px] text-white">
                                        {count}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {/* Filters */}
                <div className="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex items-center gap-1">
                        {["all", "unread", "read"].map((st) => (
                            <button
                                key={st}
                                type="button"
                                onClick={() => setStatusFilter(st)}
                                className={`rounded-md px-3 py-1 text-xs font-medium capitalize ${
                                    statusFilter === st
                                        ? "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-300"
                                        : "text-slate-600 hover:bg-slate-100 dark:text-slate-400"
                                }`}
                            >
                                {st}
                            </button>
                        ))}
                    </div>

                    <div className="ml-auto flex items-center gap-2 text-xs">
                        <span className="text-slate-500">Priority:</span>
                        {["all", "critical", "important", "normal"].map((pr) => (
                            <button
                                key={pr}
                                type="button"
                                onClick={() => setPriorityFilter(pr)}
                                className={`rounded-md px-2.5 py-1 font-medium capitalize ${
                                    priorityFilter === pr
                                        ? "bg-slate-800 text-white dark:bg-slate-700"
                                        : "text-slate-600 hover:bg-slate-100 dark:text-slate-400"
                                }`}
                            >
                                {pr}
                            </button>
                        ))}
                    </div>
                </div>

                {/* Notification List */}
                <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    {loading ? (
                        <div className="p-8 text-center text-sm text-slate-500">Loading notifications...</div>
                    ) : items.length === 0 ? (
                        <div className="p-8 text-center text-sm text-slate-500">
                            No notifications match the selected filters.
                        </div>
                    ) : (
                        <div className="divide-y divide-slate-100 dark:divide-slate-800">
                            {items.map((n) => {
                                const isUnread = n.status === "unread" && !n.viewed_at;
                                const priority = (n.priority || n?.data?.priority || "normal").toLowerCase();
                                const categoryLabel = categories?.[n.category || n?.data?.category] || "General";

                                return (
                                    <div
                                        key={n.uuid}
                                        className={`flex items-start justify-between gap-4 p-4 transition hover:bg-slate-50 dark:hover:bg-slate-800/40 ${
                                            isUnread ? "bg-emerald-50/30 dark:bg-emerald-950/10" : ""
                                        }`}
                                    >
                                        <button
                                            type="button"
                                            onClick={() => openDeepLink(n)}
                                            className="min-w-0 flex-1 text-left"
                                        >
                                            <div className="flex flex-wrap items-center gap-2">
                                                {isUnread && <span className="h-2 w-2 rounded-full bg-emerald-600" />}
                                                <span className="text-sm font-semibold text-slate-900 dark:text-white">
                                                    {n?.data?.title || "Notification"}
                                                </span>
                                                <span
                                                    className={`inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-semibold uppercase ${
                                                        PRIORITY_STYLES[priority] || PRIORITY_STYLES.normal
                                                    }`}
                                                >
                                                    {priority === "critical" && <FaExclamationTriangle size={9} />}
                                                    {priority}
                                                </span>
                                                <span className="rounded bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                    {categoryLabel}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                                {n?.data?.message || n?.data?.title}
                                            </p>
                                            <p className="mt-1 text-xs text-slate-400">
                                                {new Date(n.created_at).toLocaleString()}
                                            </p>
                                        </button>

                                        <div className="flex shrink-0 items-center gap-1">
                                            <button
                                                type="button"
                                                onClick={() => toggleRead(n)}
                                                title={isUnread ? "Mark as read" : "Mark as unread"}
                                                className="rounded p-2 text-slate-400 hover:bg-slate-100 hover:text-emerald-600 dark:hover:bg-slate-800"
                                            >
                                                {isUnread ? <FaEnvelopeOpen size={13} /> : <FaEnvelope size={13} />}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => deleteSingle(n.uuid)}
                                                title="Delete notification"
                                                className="rounded p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
                                            >
                                                <FaTrash size={12} />
                                            </button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
