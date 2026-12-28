import { useEffect, useRef, useState } from 'react';
import { Snowflake } from 'lucide-react';
import { isChristmasSeason } from '@/lib/festiveSeason';

const STORAGE_KEY = 'tms_snow_drift_mode';

function readInitialEnabled() {
    if (typeof window === 'undefined') return false;

    try {
        const saved = window.sessionStorage.getItem(STORAGE_KEY);
        if (saved === 'off') return false;
        if (saved === 'normal') return true;
    } catch {
        // Ignore storage access errors in restricted browsing modes
    }

    const prefersReduced =
        window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false;
    return !prefersReduced;
}

/**
 * Festive Snow Drift & Santa Sleigh overlay powered by `@wojcieh/snow-drift`.
 * Dynamically imported client-side only during Dec 15 – Dec 26 (or `?festive=christmas`),
 * with mobile tuning, dark/light sync, reduced-motion respect, and a session toggle.
 */
export default function SnowDriftLayer({ isDark = false }) {
    const snowRef = useRef(null);
    const [activeSeason, setActiveSeason] = useState(false);
    const [ready, setReady] = useState(false);
    const [enabled, setEnabled] = useState(false);
    const [isMobile, setIsMobile] = useState(false);

    // Evaluate Christmas date gate and initial user preference strictly on the client
    useEffect(() => {
        if (!isChristmasSeason()) {
            setActiveSeason(false);
            return undefined;
        }

        setActiveSeason(true);
        setEnabled(readInitialEnabled());

        const mq = window.matchMedia?.('(max-width: 767px)');
        if (!mq) return undefined;

        const updateMobile = (e) => setIsMobile(Boolean(e.matches));
        updateMobile(mq);

        if (mq.addEventListener) {
            mq.addEventListener('change', updateMobile);
            return () => mq.removeEventListener('change', updateMobile);
        }
        mq.addListener?.(updateMobile);
        return () => mq.removeListener?.(updateMobile);
    }, []);

    // Dynamically import @wojcieh/snow-drift only when the festive gate is active
    useEffect(() => {
        if (!activeSeason) return undefined;

        let cancelled = false;
        import('@wojcieh/snow-drift')
            .then(() => {
                if (!cancelled) setReady(true);
            })
            .catch(() => {
                // Fail silently if optional festive package cannot load
            });

        return () => {
            cancelled = true;
        };
    }, [activeSeason]);

    // Keep the custom element's live mode property synchronized with the toggle button
    useEffect(() => {
        const el = snowRef.current;
        if (!ready || !el) return;
        el.mode = enabled ? 'normal' : 'off';
    }, [ready, enabled]);

    // Trigger immediate Santa flyby on load and randomized 7-15s gift drops on desktop
    useEffect(() => {
        const el = snowRef.current;
        if (!ready || !enabled || !el) return undefined;

        const prefersReduced =
            window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false;
        if (prefersReduced) return undefined;

        const santaTimeout = window.setTimeout(() => {
            snowRef.current?.flySanta?.();
        }, 150);

        let giftTimeout = null;
        if (!isMobile) {
            const scheduleNextDrop = () => {
                const delay = 7000 + Math.floor(Math.random() * 8001); // 7-15s
                giftTimeout = window.setTimeout(() => {
                    if (!document.hidden) {
                        const count = 1 + Math.floor(Math.random() * 3); // 1-3 gifts
                        snowRef.current?.dropGift?.({ count });
                    }
                    scheduleNextDrop();
                }, delay);
            };
            scheduleNextDrop();
        }

        return () => {
            window.clearTimeout(santaTimeout);
            if (giftTimeout !== null) {
                window.clearTimeout(giftTimeout);
            }
        };
    }, [ready, enabled, isMobile]);

    const handleToggle = () => {
        setEnabled((prev) => {
            const next = !prev;
            if (snowRef.current) {
                snowRef.current.mode = next ? 'normal' : 'off';
            }
            try {
                window.sessionStorage.setItem(STORAGE_KEY, next ? 'normal' : 'off');
            } catch {
                // Ignore storage write errors
            }
            return next;
        });
    };

    if (!activeSeason || !ready) return null;

    return (
        <>
            <snow-drift
                ref={snowRef}
                mode={enabled ? 'normal' : 'off'}
                theme={isDark ? 'dark' : 'light'}
                flake-style="mixed"
                controls="false"
                surfaces=".rounded-2xl, .rounded-3xl, header"
                floor="true"
                max-floor-height={isMobile ? '22' : '42'}
                density={isMobile ? '0.55' : '1.05'}
                z-index="40"
                respect-reduced-motion="true"
                santa="frequent"
                santa-interval="14"
                santa-reindeer="4"
                santa-elves="3"
                santa-speed="normal"
                santa-scale={isMobile ? '0.85' : '1.15'}
                santa-gifts={isMobile ? 'none' : 'rain'}
                santa-message="Ho ho ho!"
                snowballs={isMobile ? 'false' : 'true'}
            />

            <button
                type="button"
                onClick={handleToggle}
                aria-pressed={enabled}
                aria-label={enabled ? 'Turn snow effect off' : 'Turn snow effect on'}
                className={`fixed bottom-5 left-5 z-50 inline-flex items-center gap-2 rounded-full border px-3.5 py-2 text-xs font-bold shadow-lg backdrop-blur-md transition-all duration-200 hover:scale-105 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] sm:bottom-6 sm:left-6 ${
                    enabled
                        ? isDark
                            ? 'border-emerald-400/40 bg-[#081C15]/90 text-emerald-300 shadow-black/40 hover:bg-[#0B261C]'
                            : 'border-emerald-200 bg-white/95 text-[#3A8400] shadow-emerald-950/10 hover:bg-emerald-50'
                        : isDark
                            ? 'border-slate-700 bg-slate-900/90 text-slate-300 shadow-black/40 hover:border-slate-500'
                            : 'border-slate-200 bg-white/90 text-slate-600 shadow-slate-900/10 hover:bg-slate-50'
                }`}
            >
                <Snowflake
                    size={14}
                    className={
                        enabled
                            ? 'text-[#50B000] dark:text-emerald-400'
                            : 'opacity-55'
                    }
                />
                <span>{enabled ? 'Snow On' : 'Snow Off'}</span>
            </button>
        </>
    );
}
