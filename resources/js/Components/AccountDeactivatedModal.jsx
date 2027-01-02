import { useCallback, useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { LogOut, ShieldAlert } from 'lucide-react';

const HEARTBEAT_INTERVAL_MS = 10_000;
const AUTO_REDIRECT_SECONDS = 5;
const DEACTIVATED_EVENT = 'tms:account-deactivated';

function resolveHeadline(code) {
    if (code === 'PROJECT_ACCESS_DEACTIVATED') {
        return 'Project Access Deactivated';
    }
    if (code === 'ACCOUNT_REJECTED') {
        return 'Account Access Revoked';
    }
    return 'Account Deactivated';
}

function isLoginRoutePath(pathname = '') {
    const clean = String(pathname || '').toLowerCase().replace(/\/+$/, '') || '/';
    return (
        clean === '/login' ||
        clean === '/calling-team/login' ||
        clean === '/admin/login' ||
        clean === '/member/login' ||
        clean === '/surveyor/login' ||
        clean === '/driver/login' ||
        clean === '/draftman/login'
    );
}

/**
 * Global real-time session guard modal.
 * - Watches Inertia page state to detect when a user is signed in (dormant for guests/impersonation).
 * - Polls GET /auth/session-status every 10s while visible + on tab focus.
 * - Listens for `tms:account-deactivated` events dispatched by axios/fetch interceptors on 401 `force_logout`.
 * - Locks the screen with a clear logout popup and redirects cleanly to the login page.
 */
export default function AccountDeactivatedModal({ initialProps = {} }) {
    const [isAuthenticated, setIsAuthenticated] = useState(
        Boolean(initialProps?.auth?.user && !initialProps?.auth?.is_impersonating)
    );
    const [alertState, setAlertState] = useState(() => {
        const flashDeactivated = initialProps?.flash?.account_deactivated;
        if (flashDeactivated?.message) {
            return {
                code: flashDeactivated.code || 'ACCOUNT_DEACTIVATED',
                message: flashDeactivated.message,
                redirectTo: '/login',
                alreadyOnLogin: isLoginRoutePath(window.location.pathname),
            };
        }
        return null;
    });
    const [countdown, setCountdown] = useState(AUTO_REDIRECT_SECONDS);
    const checkingRef = useRef(false);

    const triggerDeactivated = useCallback((detail = {}) => {
        const redirectTo = detail.redirect_to || detail.redirectTo || '/login';
        const message =
            detail.message ||
            'Your account has been deactivated by an administrator. Please sign in again or contact support.';
        const code = detail.error_code || detail.code || 'ACCOUNT_DEACTIVATED';
        const alreadyOnLogin = isLoginRoutePath(window.location.pathname);

        setIsAuthenticated(false);
        setCountdown(AUTO_REDIRECT_SECONDS);
        setAlertState((prev) => {
            if (prev && prev.message === message && prev.code === code) {
                return prev;
            }
            return { code, message, redirectTo, alreadyOnLogin };
        });
    }, []);

    const performLogoutRedirect = useCallback(() => {
        if (!alertState) return;
        if (alertState.alreadyOnLogin) {
            setAlertState(null);
            return;
        }
        const target = alertState.redirectTo || '/login';
        window.location.assign(target);
    }, [alertState]);

    // Sync authentication state and Inertia flash on every Inertia navigation
    useEffect(() => {
        const syncFromPage = (page) => {
            const props = page?.props || {};
            const authed = Boolean(props?.auth?.user && !props?.auth?.is_impersonating);
            setIsAuthenticated(authed);

            const flashDeactivated = props?.flash?.account_deactivated;
            if (flashDeactivated?.message) {
                triggerDeactivated({
                    code: flashDeactivated.code,
                    message: flashDeactivated.message,
                    redirectTo: '/login',
                });
            }
        };

        const unbindNavigate = router.on('navigate', (event) => syncFromPage(event?.detail?.page));
        const unbindSuccess = router.on('success', (event) => syncFromPage(event?.detail?.page));

        return () => {
            unbindNavigate?.();
            unbindSuccess?.();
        };
    }, [triggerDeactivated]);

    // Listen for 401 force_logout signals from global axios & fetch interceptors
    useEffect(() => {
        const onForceLogout = (event) => {
            triggerDeactivated(event?.detail || {});
        };

        window.addEventListener(DEACTIVATED_EVENT, onForceLogout);
        return () => window.removeEventListener(DEACTIVATED_EVENT, onForceLogout);
    }, [triggerDeactivated]);

    // Lightweight 10s heartbeat + tab focus check while authenticated
    useEffect(() => {
        if (!isAuthenticated || alertState) return undefined;

        let cancelled = false;

        const checkSessionStatus = async () => {
            if (cancelled || checkingRef.current || document.visibilityState === 'hidden') {
                return;
            }
            checkingRef.current = true;
            try {
                const response = await window.fetch('/auth/session-status', {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (cancelled) return;

                if (response.status === 401) {
                    let data = {};
                    try {
                        data = await response.json();
                    } catch {
                        // Ignore non-JSON body
                    }
                    if (data?.force_logout) {
                        triggerDeactivated(data);
                    }
                }
            } catch {
                // Ignore transient offline network blips
            } finally {
                checkingRef.current = false;
            }
        };

        const intervalId = window.setInterval(checkSessionStatus, HEARTBEAT_INTERVAL_MS);

        const onVisibilityOrFocus = () => {
            if (document.visibilityState === 'visible') {
                checkSessionStatus();
            }
        };

        window.addEventListener('focus', onVisibilityOrFocus);
        document.addEventListener('visibilitychange', onVisibilityOrFocus);

        return () => {
            cancelled = true;
            window.clearInterval(intervalId);
            window.removeEventListener('focus', onVisibilityOrFocus);
            document.removeEventListener('visibilitychange', onVisibilityOrFocus);
        };
    }, [isAuthenticated, alertState, triggerDeactivated]);

    // Auto-redirect countdown when forced out from a protected page
    useEffect(() => {
        if (!alertState || alertState.alreadyOnLogin) return undefined;

        if (countdown <= 0) {
            performLogoutRedirect();
            return undefined;
        }

        const timer = window.setTimeout(() => {
            setCountdown((prev) => Math.max(0, prev - 1));
        }, 1000);

        return () => window.clearTimeout(timer);
    }, [alertState, countdown, performLogoutRedirect]);

    if (!alertState) {
        return null;
    }

    const headline = resolveHeadline(alertState.code);

    return (
        <div
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="tms-deactivated-title"
            aria-describedby="tms-deactivated-desc"
            className="fixed inset-0 z-[9999] flex items-center justify-center bg-slate-950/80 p-4 backdrop-blur-md"
        >
            <div className="w-full max-w-md overflow-hidden rounded-2xl border border-rose-500/35 bg-white shadow-2xl dark:bg-[#071A13] dark:text-white">
                {/* Top Alert Bar */}
                <div className="flex items-center gap-3 border-b border-rose-500/20 bg-rose-50 px-6 py-4 dark:bg-rose-950/40">
                    <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-600 text-white shadow-lg shadow-rose-600/30">
                        <ShieldAlert className="h-6 w-6" />
                    </div>
                    <div>
                        <p className="text-[11px] font-bold uppercase tracking-[0.14em] text-rose-600 dark:text-rose-400">
                            Session Terminated
                        </p>
                        <h2
                            id="tms-deactivated-title"
                            className="text-lg font-extrabold text-slate-900 dark:text-white"
                        >
                            {headline}
                        </h2>
                    </div>
                </div>

                {/* Body */}
                <div className="px-6 py-5">
                    <p
                        id="tms-deactivated-desc"
                        className="text-sm leading-relaxed text-slate-600 dark:text-slate-300"
                    >
                        {alertState.message}
                    </p>

                    {!alertState.alreadyOnLogin && (
                        <div className="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-semibold text-amber-800 dark:border-amber-500/30 dark:bg-amber-950/35 dark:text-amber-300">
                            You have been logged out automatically. Redirecting to the login page in{' '}
                            <span className="font-mono font-bold tabular-nums">{countdown}s</span>...
                        </div>
                    )}

                    <div className="mt-5 flex justify-end">
                        <button
                            type="button"
                            autoFocus
                            onClick={performLogoutRedirect}
                            className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-rose-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-rose-600/25 transition hover:bg-rose-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2"
                        >
                            <LogOut className="h-4 w-4" />
                            <span>
                                {alertState.alreadyOnLogin ? 'Understood' : 'Log Out & Go to Login'}
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}
