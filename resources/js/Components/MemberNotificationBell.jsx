import { useCallback, useEffect, useRef, useState } from "react";
import { Link, router } from "@inertiajs/react";
import { FaBell, FaCheckDouble, FaCog, FaEnvelope, FaEnvelopeOpen, FaTrash, FaTrashAlt } from "react-icons/fa";
import toast from "react-hot-toast";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/Components/ui/dropdown-menu";

const POLL_INTERVAL_MS = 30000;

const getCsrfToken = () =>
    document?.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

const isNotificationUnread = (notification) =>
    notification?.status === "unread" && !notification?.viewed_at;

const formatRelativeTime = (value) => {
    if (!value) return "";
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;

    const diffInSeconds = Math.floor((date.getTime() - Date.now()) / 1000);
    const rtf = new Intl.RelativeTimeFormat("en", { numeric: "auto" });
    const units = [
        { unit: "year", seconds: 60 * 60 * 24 * 365 },
        { unit: "month", seconds: 60 * 60 * 24 * 30 },
        { unit: "week", seconds: 60 * 60 * 24 * 7 },
        { unit: "day", seconds: 60 * 60 * 24 },
        { unit: "hour", seconds: 60 * 60 },
        { unit: "minute", seconds: 60 },
    ];

    for (const { unit, seconds } of units) {
        if (Math.abs(diffInSeconds) >= seconds) {
            return rtf.format(Math.round(diffInSeconds / seconds), unit);
        }
    }

    return rtf.format(diffInSeconds, "second");
};

const resolveNotificationTarget = (notification) => {
    if (notification?.data?.action_url) {
        return notification.data.action_url;
    }
    if (notification?.data?.project_id) {
        return `/member/construction/projects/${notification.data.project_id}`;
    }
    return "/member/construction/execution";
};

export default function MemberNotificationBell() {
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [filter, setFilter] = useState("all");
    const [unreadCount, setUnreadCount] = useState(0);
    const [notifications, setNotifications] = useState([]);
    const previousUnreadRef = useRef(null);
    const openRef = useRef(open);
    const filterRef = useRef(filter);

    useEffect(() => {
        openRef.current = open;
    }, [open]);

    useEffect(() => {
        filterRef.current = filter;
    }, [filter]);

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

    const fetchUnreadCount = useCallback(async () => {
        try {
            const payload = await requestJson("/member/api/notifications/unread-count", {
                method: "GET",
            });
            if (!payload?.success) return;

            const nextUnread = Number(payload.unread ?? 0);
            if (
                previousUnreadRef.current !== null &&
                nextUnread > previousUnreadRef.current
            ) {
                toast("You have a new task notification.", {
                    icon: "🔔",
                });
            }
            previousUnreadRef.current = nextUnread;
            setUnreadCount(nextUnread);
        } catch {
            // Keep UI quiet on transient polling errors
        }
    }, [requestJson]);

    const fetchNotifications = useCallback(
        async (activeFilter = filter) => {
            setLoading(true);
            try {
                const params = new URLSearchParams({ per_page: "15" });
                if (activeFilter !== "all") {
                    params.set("status", activeFilter);
                }

                const payload = await requestJson(
                    `/member/api/notifications/list?${params.toString()}`,
                    { method: "GET" }
                );

                if (payload?.success) {
                    const items = Array.isArray(payload?.data?.data) ? payload.data.data : [];
                    const nextUnread = Number(payload.unread ?? 0);
                    setNotifications(items);
                    setUnreadCount(nextUnread);
                    previousUnreadRef.current = nextUnread;
                } else {
                    setNotifications([]);
                }
            } catch {
                setNotifications([]);
            } finally {
                setLoading(false);
            }
        },
        [filter, requestJson]
    );

    const toggleReadStatus = async (notification) => {
        const unread = isNotificationUnread(notification);
        const endpoint = unread
            ? `/member/api/notifications/${notification.uuid}/read`
            : `/member/api/notifications/${notification.uuid}/unread`;

        try {
            const payload = await requestJson(endpoint, { method: "PATCH" });
            if (!payload?.success) return;

            const nextUnread = Number(payload.unread ?? 0);
            setUnreadCount(nextUnread);
            previousUnreadRef.current = nextUnread;

            setNotifications((prev) => {
                const updated = prev.map((item) =>
                    item.uuid === notification.uuid
                        ? {
                              ...item,
                              status: unread ? "read" : "unread",
                              viewed_at: unread ? new Date().toISOString() : null,
                          }
                        : item
                );

                if (filter === "unread" && unread) {
                    return updated.filter((item) => item.uuid !== notification.uuid);
                }
                if (filter === "read" && !unread) {
                    return updated.filter((item) => item.uuid !== notification.uuid);
                }
                return updated;
            });
        } catch {
            // Ignore failed toggle
        }
    };

    const markAllRead = async () => {
        try {
            const payload = await requestJson("/member/api/notifications/read-all", {
                method: "PATCH",
            });
            if (!payload?.success) return;

            const nextUnread = Number(payload.unread ?? 0);
            setUnreadCount(nextUnread);
            previousUnreadRef.current = nextUnread;

            if (filter === "unread") {
                setNotifications([]);
            } else {
                setNotifications((prev) =>
                    prev.map((item) => ({
                        ...item,
                        status: "read",
                        viewed_at: item.viewed_at ?? new Date().toISOString(),
                    }))
                );
            }
        } catch {
            // Ignore failure
        }
    };

    const clearSingleNotification = async (notificationUuid) => {
        try {
            const payload = await requestJson(
                `/member/api/notifications/${notificationUuid}`,
                { method: "DELETE" }
            );
            if (!payload?.success) return;

            const nextUnread = Number(payload.unread ?? 0);
            setUnreadCount(nextUnread);
            previousUnreadRef.current = nextUnread;
            setNotifications((prev) => prev.filter((item) => item.uuid !== notificationUuid));
        } catch {
            // Ignore failure
        }
    };

    const clearAllNotifications = async () => {
        try {
            const payload = await requestJson("/member/api/notifications/delete-all", {
                method: "DELETE",
            });
            if (!payload?.success) return;

            setUnreadCount(0);
            previousUnreadRef.current = 0;
            setNotifications([]);
        } catch {
            // Ignore failure
        }
    };

    const handleOpenNotification = async (notification) => {
        if (isNotificationUnread(notification)) {
            await toggleReadStatus(notification);
        }
        setOpen(false);
        router.visit(resolveNotificationTarget(notification));
    };

    useEffect(() => {
        fetchUnreadCount();

        const pollIfVisible = () => {
            if (typeof document === "undefined" || document.visibilityState === "visible") {
                fetchUnreadCount();
            }
        };

        const handleVisibilityChange = () => {
            if (document.visibilityState === "visible") {
                if (openRef.current) {
                    fetchNotifications(filterRef.current);
                } else {
                    fetchUnreadCount();
                }
            }
        };

        const intervalId = setInterval(pollIfVisible, POLL_INTERVAL_MS);
        document.addEventListener("visibilitychange", handleVisibilityChange);
        return () => {
            clearInterval(intervalId);
            document.removeEventListener("visibilitychange", handleVisibilityChange);
        };
    }, [fetchUnreadCount, fetchNotifications]);

    useEffect(() => {
        if (open) {
            fetchNotifications(filter);
        }
    }, [open, filter, fetchNotifications]);

    return (
        <DropdownMenu open={open} onOpenChange={setOpen}>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    aria-label="Notifications"
                    className="relative flex shrink-0 items-center justify-center bg-white dark:bg-[#61CC681A] w-[40px] h-[40px] border-[1px] border-[#0000001A] dark:border-[#61CC681A] rounded-[10px] transition text-[currentColor] dark:text-[currentColor] hover:bg-gray-50 dark:hover:bg-[#61CC6820]"
                >
                    <FaBell size={17} />
                    {unreadCount > 0 && (
                        <span className="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] leading-[18px] text-center font-semibold shadow-sm">
                            {unreadCount > 99 ? "99+" : unreadCount}
                        </span>
                    )}
                </button>
            </DropdownMenuTrigger>

            <DropdownMenuContent align="end" className="w-[380px] p-0">
                <DropdownMenuLabel className="flex items-center justify-between px-3 py-2.5">
                    <span className="text-sm font-semibold">Notifications</span>
                    <div className="flex items-center gap-3">
                        <button
                            type="button"
                            onClick={(e) => {
                                e.preventDefault();
                                e.stopPropagation();
                                markAllRead();
                            }}
                            className="inline-flex items-center gap-1 text-xs font-medium text-emerald-600 hover:underline dark:text-emerald-400"
                        >
                            <FaCheckDouble size={11} />
                            Mark all read
                        </button>
                        <button
                            type="button"
                            onClick={(e) => {
                                e.preventDefault();
                                e.stopPropagation();
                                clearAllNotifications();
                            }}
                            className="inline-flex items-center gap-1 text-xs font-medium text-rose-600 hover:underline dark:text-rose-400"
                        >
                            <FaTrashAlt size={10} />
                            Clear all
                        </button>
                    </div>
                </DropdownMenuLabel>

                <div className="flex items-center gap-1 px-3 pb-2">
                    {[
                        { key: "all", label: "All" },
                        { key: "unread", label: "Unread" },
                        { key: "read", label: "Read" },
                    ].map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={(e) => {
                                e.preventDefault();
                                e.stopPropagation();
                                setFilter(tab.key);
                            }}
                            className={`rounded-md px-2.5 py-1 text-xs font-medium transition ${
                                filter === tab.key
                                    ? "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-300"
                                    : "text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                <DropdownMenuSeparator className="my-0" />

                {loading ? (
                    <div className="p-4 text-center text-sm text-gray-500">Loading...</div>
                ) : notifications.length === 0 ? (
                    <div className="p-4 text-center text-sm text-gray-500">
                        No {filter === "all" ? "" : `${filter} `}notifications
                    </div>
                ) : (
                    <div className="max-h-[380px] divide-y divide-gray-100 overflow-auto dark:divide-slate-800">
                        {notifications.map((n) => {
                            const unread = isNotificationUnread(n);
                            const title = n?.data?.title || "Notification";
                            const message = n?.data?.message || n?.data?.task_title || title;

                            return (
                                <div
                                    key={n.uuid}
                                    className={`flex items-start justify-between gap-2 px-3 py-2.5 transition hover:bg-slate-50 dark:hover:bg-slate-800/60 ${
                                        unread ? "bg-emerald-50/40 dark:bg-emerald-950/20" : ""
                                    }`}
                                >
                                    <button
                                        type="button"
                                        onClick={() => handleOpenNotification(n)}
                                        className="min-w-0 flex-1 text-left focus:outline-none"
                                    >
                                        <div className="flex items-center gap-1.5">
                                            {unread && (
                                                <span className="h-2 w-2 shrink-0 rounded-full bg-emerald-600" />
                                            )}
                                            <p
                                                className={`truncate text-xs ${
                                                    unread
                                                        ? "font-semibold text-slate-900 dark:text-white"
                                                        : "font-medium text-slate-600 dark:text-slate-300"
                                                }`}
                                            >
                                                {title}
                                            </p>
                                            {(n.priority === "critical" || n?.data?.priority === "critical") && (
                                                <span className="shrink-0 rounded bg-rose-100 px-1.5 py-0.5 text-[9px] font-bold uppercase text-rose-700">
                                                    Critical
                                                </span>
                                            )}
                                        </div>
                                        <p className="mt-0.5 line-clamp-2 text-xs text-slate-600 dark:text-slate-400">
                                            {message}
                                        </p>
                                        <span className="mt-1 block text-[11px] text-slate-400">
                                            {formatRelativeTime(n.created_at)}
                                        </span>
                                    </button>

                                    <div className="flex shrink-0 items-center gap-1 pt-0.5">
                                        <button
                                            type="button"
                                            title={unread ? "Mark as read" : "Mark as unread"}
                                            aria-label={unread ? "Mark as read" : "Mark as unread"}
                                            onClick={(e) => {
                                                e.preventDefault();
                                                e.stopPropagation();
                                                toggleReadStatus(n);
                                            }}
                                            className="rounded p-1.5 text-slate-400 hover:bg-slate-200/70 hover:text-emerald-600 dark:hover:bg-slate-700 dark:hover:text-emerald-400"
                                        >
                                            {unread ? <FaEnvelopeOpen size={12} /> : <FaEnvelope size={12} />}
                                        </button>
                                        <button
                                            type="button"
                                            title="Clear notification"
                                            aria-label="Clear notification"
                                            onClick={(e) => {
                                                e.preventDefault();
                                                e.stopPropagation();
                                                clearSingleNotification(n.uuid);
                                            }}
                                            className="rounded p-1.5 text-slate-400 hover:bg-rose-100 hover:text-rose-600 dark:hover:bg-rose-900/40 dark:hover:text-rose-400"
                                        >
                                            <FaTrash size={11} />
                                        </button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}

                <DropdownMenuSeparator className="my-0" />
                <div className="flex items-center justify-between px-3 py-2 text-xs">
                    <Link
                        href="/member/notifications"
                        className="font-semibold text-emerald-600 hover:underline dark:text-emerald-400"
                    >
                        View all notifications
                    </Link>
                    <Link
                        href="/member/notifications/preferences"
                        className="inline-flex items-center gap-1 font-medium text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white"
                    >
                        <FaCog size={11} /> Preferences
                    </Link>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
