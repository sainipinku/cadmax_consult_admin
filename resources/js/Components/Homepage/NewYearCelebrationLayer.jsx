import { useCallback, useEffect, useRef, useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ChevronDown,
    ChevronUp,
    Flame,
    PartyPopper,
    Power,
    Sparkles,
    Wand2,
    X,
} from 'lucide-react';
import { useLanguage } from '@/Contexts/LanguageContext';
import { getCelebrationYear, isNewYearSeason } from '@/lib/festiveSeason';
import { prefersReducedMotion } from '@/lib/motionConfig';

const STORAGE_KEY = 'tms_new_year_mode';

function readInitialEnabled() {
    if (typeof window === 'undefined') return false;
    try {
        const saved = window.sessionStorage.getItem(STORAGE_KEY);
        if (saved === 'off') return false;
        if (saved === 'on') return true;
    } catch {
        // Ignore storage errors in restricted browsing modes
    }
    return !prefersReducedMotion();
}

function computeCountdown(targetYear) {
    const now = new Date();
    const target = new Date(targetYear, 0, 1, 0, 0, 0, 0);
    const diff = target.getTime() - now.getTime();
    if (diff <= 0) {
        return { isCelebrationLive: true, days: 0, hours: 0, minutes: 0, seconds: 0 };
    }
    return {
        isCelebrationLive: false,
        days: Math.floor(diff / (1000 * 60 * 60 * 24)),
        hours: Math.floor((diff / (1000 * 60 * 60)) % 24),
        minutes: Math.floor((diff / (1000 * 60)) % 60),
        seconds: Math.floor((diff / 1000) % 60),
    };
}

function FlipDigitTile({ value, label, isDark }) {
    const formatted = String(value).padStart(2, '0');
    return (
        <div
            className={`relative overflow-hidden rounded-xl border px-2 py-2 text-center ${
                isDark
                    ? 'border-amber-400/25 bg-[#061A13]/90'
                    : 'border-amber-200/90 bg-gradient-to-b from-amber-50/80 to-white'
            }`}
        >
            <div className="relative h-7 overflow-hidden">
                <AnimatePresence mode="popLayout" initial={false}>
                    <motion.span
                        key={formatted}
                        initial={{ y: -14, opacity: 0 }}
                        animate={{ y: 0, opacity: 1 }}
                        exit={{ y: 14, opacity: 0 }}
                        transition={{ duration: 0.24, ease: [0.22, 1, 0.36, 1] }}
                        className={`block font-mono text-xl font-black leading-7 tabular-nums ${
                            isDark ? 'text-amber-300' : 'text-[#06281E]'
                        }`}
                    >
                        {formatted}
                    </motion.span>
                </AnimatePresence>
            </div>
            <span
                className={`mt-0.5 block text-[9px] font-bold uppercase tracking-[0.14em] ${
                    isDark ? 'text-emerald-300/80' : 'text-[#4B6358]'
                }`}
            >
                {label}
            </span>
        </div>
    );
}

/**
 * New Year Celebration Overlay (Dec 27 – Jan 7, or `?festive=newyear` / `?newyear=1`).
 * Dynamically loads the 4-in-1 DPR-scaled HTML5 Canvas engine (Fireworks, 3D Confetti,
 * Sparkler Cursor Trail, Rising Sky Lanterns & Bokeh) paired with a collapsible
 * glassmorphic countdown & animation studio dock.
 */
export default function NewYearCelebrationLayer({ isDark = false }) {
    const { copy } = useLanguage();
    const t = copy?.newYear || {};

    const canvasRef = useRef(null);
    const engineRef = useRef(null);
    const toastTimerRef = useRef(null);
    const hasAutoCelebratedRef = useRef(false);

    const [activeSeason, setActiveSeason] = useState(false);
    const [targetYear, setTargetYear] = useState(2027);
    const [enabled, setEnabled] = useState(false);
    const [dockOpen, setDockOpen] = useState(false);
    const [showFinaleToast, setShowFinaleToast] = useState(false);
    const [effects, setEffects] = useState({
        fireworks: true,
        confetti: true,
        sparkler: true,
        lanterns: true,
    });
    const [countdown, setCountdown] = useState(() => ({
        isCelebrationLive: false,
        days: 0,
        hours: 0,
        minutes: 0,
        seconds: 0,
    }));

    // Client-only seasonal gate & initial state
    useEffect(() => {
        if (!isNewYearSeason()) {
            setActiveSeason(false);
            return undefined;
        }
        const year = getCelebrationYear(new Date());
        setTargetYear(year);
        setCountdown(computeCountdown(year));
        setEnabled(readInitialEnabled());
        setActiveSeason(true);
        return undefined;
    }, []);

    // Live 1-second countdown ticker
    useEffect(() => {
        if (!activeSeason) return undefined;
        const tick = () => {
            const next = computeCountdown(targetYear);
            setCountdown(next);
            if (next.isCelebrationLive && !hasAutoCelebratedRef.current && enabled) {
                hasAutoCelebratedRef.current = true;
                engineRef.current?.launchGrandFinale?.();
                setShowFinaleToast(true);
            }
        };
        tick();
        const interval = window.setInterval(tick, 1000);
        return () => window.clearInterval(interval);
    }, [activeSeason, targetYear, enabled]);

    // Dynamically import & boot the 4-in-1 Canvas Engine only during New Year season
    useEffect(() => {
        if (!activeSeason || !canvasRef.current) return undefined;

        let cancelled = false;
        let welcomeTimer = null;

        import('./NewYearCanvasEngine')
            .then(({ createNewYearCanvasEngine }) => {
                if (cancelled || !canvasRef.current) return;
                const engine = createNewYearCanvasEngine(canvasRef.current, {
                    isDark,
                    enabled,
                    effects,
                });
                engineRef.current = engine;

                // Subtle opening celebration burst on first arrival when enabled
                if (enabled && !prefersReducedMotion()) {
                    welcomeTimer = window.setTimeout(() => {
                        if (cancelled) return;
                        engine?.launchFirework?.();
                        if (effects.confetti) {
                            engine?.launchConfettiCannon?.(0.65);
                        }
                    }, 650);
                }
            })
            .catch(() => {
                // Fail silently if optional festive module cannot load
            });

        return () => {
            cancelled = true;
            if (welcomeTimer !== null) window.clearTimeout(welcomeTimer);
            engineRef.current?.destroy?.();
            engineRef.current = null;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [activeSeason]);

    // Sync live theme, master enabled state, and individual effect toggles to the canvas engine
    useEffect(() => {
        engineRef.current?.updateConfig?.({ isDark, enabled, effects });
    }, [isDark, enabled, effects]);

    useEffect(() => {
        return () => {
            if (toastTimerRef.current) window.clearTimeout(toastTimerRef.current);
        };
    }, []);

    const persistMasterEnabled = useCallback((nextValue) => {
        try {
            window.sessionStorage.setItem(STORAGE_KEY, nextValue ? 'on' : 'off');
        } catch {
            // Ignore storage write errors
        }
    }, []);

    const handleToggleMaster = useCallback(() => {
        setEnabled((prev) => {
            const next = !prev;
            persistMasterEnabled(next);
            if (next) {
                window.setTimeout(() => {
                    engineRef.current?.launchFirework?.();
                }, 120);
            }
            return next;
        });
    }, [persistMasterEnabled]);

    const handleToggleEffect = useCallback(
        (key) => {
            if (!enabled) {
                setEnabled(true);
                persistMasterEnabled(true);
            }
            setEffects((prev) => {
                const nextVal = !prev[key];
                const updated = { ...prev, [key]: nextVal };
                if (nextVal && key === 'fireworks') {
                    window.setTimeout(() => engineRef.current?.launchFirework?.(), 80);
                } else if (nextVal && key === 'confetti') {
                    window.setTimeout(() => engineRef.current?.launchConfettiCannon?.(0.75), 80);
                }
                return updated;
            });
        },
        [enabled, persistMasterEnabled]
    );

    const handleLaunchFinale = useCallback(() => {
        if (!enabled) {
            setEnabled(true);
            persistMasterEnabled(true);
        }
        setEffects((prev) => ({
            ...prev,
            fireworks: true,
            confetti: true,
        }));
        window.setTimeout(() => {
            engineRef.current?.launchGrandFinale?.();
        }, 60);

        setShowFinaleToast(true);
        if (toastTimerRef.current) window.clearTimeout(toastTimerRef.current);
        toastTimerRef.current = window.setTimeout(() => {
            setShowFinaleToast(false);
        }, 5200);
    }, [enabled, persistMasterEnabled]);

    if (!activeSeason) return null;

    const prevYear = targetYear - 1;
    const effectButtons = [
        { id: 'fireworks', label: t.fireworks || 'Fireworks', icon: Sparkles },
        { id: 'confetti', label: t.confetti || '3D Confetti', icon: PartyPopper },
        { id: 'sparkler', label: t.sparkler || 'Sparkler Trail', icon: Wand2 },
        { id: 'lanterns', label: t.lanterns || 'Sky Lanterns', icon: Flame },
    ];

    const compactTimer = countdown.isCelebrationLive
        ? `${t.pillHappy || 'Happy New Year'} ${targetYear}`
        : `${String(countdown.days).padStart(2, '0')}d : ${String(countdown.hours).padStart(2, '0')}h : ${String(countdown.minutes).padStart(2, '0')}m : ${String(countdown.seconds).padStart(2, '0')}s`;

    return (
        <>
            {/* Unified Full-Screen DPR-Scaled 4-in-1 Celebration Canvas (layered subtly beneath widescreen survey rails) */}
            <canvas
                ref={canvasRef}
                aria-hidden="true"
                className="pointer-events-none fixed inset-0 z-20 h-full w-full opacity-65"
            />

            {/* Dismissible 2026 -> 2027 Finale Celebration Toast (Top-Center below navbar) */}
            <AnimatePresence>
                {showFinaleToast && (
                    <motion.div
                        initial={{ opacity: 0, y: -24, scale: 0.94 }}
                        animate={{ opacity: 1, y: 0, scale: 1 }}
                        exit={{ opacity: 0, y: -18, scale: 0.96 }}
                        transition={{ duration: 0.35, ease: [0.22, 1, 0.36, 1] }}
                        role="status"
                        aria-live="polite"
                        className="pointer-events-auto fixed left-1/2 top-[88px] z-50 w-[min(92vw,440px)] -translate-x-1/2"
                    >
                        <div
                            className={`relative overflow-hidden rounded-2xl border px-4 py-3.5 shadow-2xl backdrop-blur-xl ${
                                isDark
                                    ? 'border-amber-400/45 bg-[#071D15]/95 text-white shadow-black/60'
                                    : 'border-amber-300 bg-white/96 text-[#06281E] shadow-amber-950/15'
                            }`}
                        >
                            {/* Shimmer Top Accent */}
                            <span
                                aria-hidden="true"
                                className="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#50B000] via-amber-400 to-emerald-400"
                            />
                            <div className="flex items-start justify-between gap-3">
                                <div className="flex items-center gap-3">
                                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 via-yellow-400 to-[#50B000] text-[#06281E] shadow-md shadow-amber-500/25">
                                        <PartyPopper size={19} />
                                    </span>
                                    <div className="min-w-0">
                                        <p className="text-[10px] font-extrabold uppercase tracking-[0.18em] text-amber-600 dark:text-amber-300">
                                            {t.toastKicker || 'Season Celebration'}
                                        </p>
                                        <div className="mt-0.5 flex flex-wrap items-center gap-2">
                                            <span className="font-mono text-xs font-bold line-through opacity-45">
                                                {prevYear}
                                            </span>
                                            <motion.span
                                                initial={{ scale: 0.75, opacity: 0 }}
                                                animate={{ scale: 1, opacity: 1 }}
                                                transition={{ delay: 0.14, type: 'spring', stiffness: 360, damping: 18 }}
                                                className="bg-gradient-to-r from-[#50B000] via-amber-500 to-emerald-500 bg-clip-text text-base font-black tracking-tight text-transparent"
                                            >
                                                {t.titleHappy || 'Happy New Year'} {targetYear}!
                                            </motion.span>
                                        </div>
                                        <p
                                            className={`mt-0.5 text-[11px] leading-snug ${
                                                isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                            }`}
                                        >
                                            {countdown.isCelebrationLive
                                                ? t.subtitleHappy
                                                : t.subtitleCountdown}
                                        </p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setShowFinaleToast(false)}
                                    aria-label={t.toastDismiss || 'Dismiss celebration banner'}
                                    className={`rounded-lg p-1 transition-colors ${
                                        isDark
                                            ? 'text-slate-400 hover:bg-white/10 hover:text-white'
                                            : 'text-slate-400 hover:bg-slate-100 hover:text-slate-700'
                                    }`}
                                >
                                    <X size={15} />
                                </button>
                            </div>
                        </div>
                    </motion.div>
                )}
            </AnimatePresence>

            {/* Bottom-Left Floating New Year 2027 Celebration Dock */}
            <div className="fixed bottom-5 left-5 z-50 flex flex-col items-start gap-2.5 sm:bottom-6 sm:left-6">
                <AnimatePresence>
                    {dockOpen && (
                        <motion.div
                            initial={{ opacity: 0, y: 14, scale: 0.95 }}
                            animate={{ opacity: 1, y: 0, scale: 1 }}
                            exit={{ opacity: 0, y: 12, scale: 0.96 }}
                            transition={{ duration: 0.24, ease: [0.22, 1, 0.36, 1] }}
                            className={`w-[min(90vw,336px)] overflow-hidden rounded-2xl border p-4 shadow-2xl backdrop-blur-xl ${
                                isDark
                                    ? 'border-amber-400/30 bg-[#071A13]/95 text-white shadow-black/65'
                                    : 'border-amber-200/95 bg-white/96 text-[#06281E] shadow-emerald-950/15'
                            }`}
                        >
                            {/* Dock Header */}
                            <div className="flex items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-gradient-to-br from-amber-400 to-[#50B000] text-[#06281E] shadow-sm">
                                        <Sparkles size={14} />
                                    </span>
                                    <div>
                                        <p className="text-[10px] font-extrabold uppercase tracking-[0.16em] text-amber-600 dark:text-amber-300">
                                            {countdown.isCelebrationLive
                                                ? `${t.titleHappy || 'Happy New Year'} ${targetYear}`
                                                : `${t.titleCountdown || 'Countdown to'} ${targetYear}`}
                                        </p>
                                        <p
                                            className={`text-[11px] font-medium ${
                                                isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                            }`}
                                        >
                                            {prevYear} → {targetYear}
                                        </p>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    onClick={handleToggleMaster}
                                    aria-pressed={enabled}
                                    className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[10px] font-bold transition-colors ${
                                        enabled
                                            ? isDark
                                                ? 'border-emerald-400/45 bg-emerald-500/15 text-emerald-300'
                                                : 'border-[#50B000]/50 bg-emerald-50 text-[#2E6B00]'
                                            : isDark
                                                ? 'border-slate-700 bg-slate-800 text-slate-300'
                                                : 'border-slate-200 bg-slate-100 text-slate-600'
                                    }`}
                                >
                                    <Power size={10} />
                                    <span>
                                        {enabled
                                            ? t.masterOn || 'Effects On'
                                            : t.masterOff || 'Effects Off'}
                                    </span>
                                </button>
                            </div>

                            {/* Live Mechanical Flip Countdown OR Midnight Greeting */}
                            {countdown.isCelebrationLive ? (
                                <div
                                    className={`mt-3 rounded-xl border p-3 text-center ${
                                        isDark
                                            ? 'border-amber-400/30 bg-gradient-to-r from-amber-500/15 via-emerald-500/15 to-amber-500/15'
                                            : 'border-amber-200 bg-gradient-to-r from-amber-50 via-emerald-50 to-amber-50'
                                    }`}
                                >
                                    <p className="bg-gradient-to-r from-[#50B000] via-amber-500 to-emerald-500 bg-clip-text text-lg font-black text-transparent">
                                        {t.titleHappy || 'Happy New Year'} {targetYear}!
                                    </p>
                                    <p
                                        className={`mt-1 text-[11px] ${
                                            isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                        }`}
                                    >
                                        {t.subtitleHappy}
                                    </p>
                                </div>
                            ) : (
                                <div className="mt-3 grid grid-cols-4 gap-2">
                                    <FlipDigitTile
                                        value={countdown.days}
                                        label={t.days || 'Days'}
                                        isDark={isDark}
                                    />
                                    <FlipDigitTile
                                        value={countdown.hours}
                                        label={t.hours || 'Hrs'}
                                        isDark={isDark}
                                    />
                                    <FlipDigitTile
                                        value={countdown.minutes}
                                        label={t.minutes || 'Min'}
                                        isDark={isDark}
                                    />
                                    <FlipDigitTile
                                        value={countdown.seconds}
                                        label={t.seconds || 'Sec'}
                                        isDark={isDark}
                                    />
                                </div>
                            )}

                            {/* 4-Animation Individual Toggles */}
                            <div className="mt-3.5">
                                <p
                                    className={`text-[10px] font-bold uppercase tracking-[0.15em] ${
                                        isDark ? 'text-slate-400' : 'text-[#5D756A]'
                                    }`}
                                >
                                    {t.effectsTitle || 'Live New Year Animations'}
                                </p>
                                <div className="mt-2 grid grid-cols-2 gap-1.5">
                                    {effectButtons.map((item) => {
                                        const Icon = item.icon;
                                        const active = enabled && effects[item.id];
                                        return (
                                            <button
                                                key={item.id}
                                                type="button"
                                                onClick={() => handleToggleEffect(item.id)}
                                                aria-pressed={active}
                                                className={`flex items-center justify-between gap-1.5 rounded-xl border px-2.5 py-2 text-left text-[11px] font-bold transition-all ${
                                                    active
                                                        ? isDark
                                                            ? 'border-amber-400/50 bg-amber-400/12 text-amber-200'
                                                            : 'border-amber-300 bg-amber-50/90 text-[#1B4332]'
                                                        : isDark
                                                            ? 'border-emerald-500/15 bg-white/5 text-slate-400 hover:border-emerald-500/35'
                                                            : 'border-slate-200 bg-slate-50 text-slate-500 hover:border-emerald-300'
                                                }`}
                                            >
                                                <span className="flex min-w-0 items-center gap-1.5">
                                                    <Icon
                                                        size={13}
                                                        className={
                                                            active
                                                                ? 'shrink-0 text-amber-500 dark:text-amber-300'
                                                                : 'shrink-0 opacity-60'
                                                        }
                                                    />
                                                    <span className="truncate">{item.label}</span>
                                                </span>
                                                <span
                                                    aria-hidden="true"
                                                    className={`h-1.5 w-1.5 shrink-0 rounded-full ${
                                                        active ? 'bg-[#50B000]' : 'bg-slate-400/50'
                                                    }`}
                                                />
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {/* Finale & Quick Burst Trigger Row */}
                            <div className="mt-3.5 flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={handleLaunchFinale}
                                    className="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-[#50B000] via-emerald-600 to-amber-500 px-3 py-2 text-xs font-extrabold text-white shadow-md shadow-emerald-600/20 transition-transform hover:scale-[1.01] active:scale-[0.98]"
                                >
                                    <PartyPopper size={14} />
                                    <span>
                                        {targetYear === 2027
                                            ? t.celebrateBtn || 'Launch 2027 Finale'
                                            : `${t.celebrateBtnGeneric || 'Launch Finale'} ${targetYear}`}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (!enabled) {
                                            setEnabled(true);
                                            persistMasterEnabled(true);
                                        }
                                        engineRef.current?.launchFirework?.();
                                    }}
                                    title={t.launchBurst || 'Fire Burst'}
                                    aria-label={t.launchBurst || 'Fire Burst'}
                                    className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border transition-colors ${
                                        isDark
                                            ? 'border-amber-400/35 bg-amber-400/10 text-amber-300 hover:bg-amber-400/20'
                                            : 'border-amber-300 bg-amber-50 text-amber-700 hover:bg-amber-100'
                                    }`}
                                >
                                    <Sparkles size={15} />
                                </button>
                            </div>
                        </motion.div>
                    )}
                </AnimatePresence>

                {/* Compact Collapsed Launcher Pill */}
                <div className="flex items-center gap-1.5">
                    <button
                        type="button"
                        onClick={() => setDockOpen((prev) => !prev)}
                        aria-expanded={dockOpen}
                        aria-label={
                            dockOpen
                                ? t.closeDock || 'Collapse New Year controls'
                                : t.openDock || 'Open New Year animation controls'
                        }
                        className={`inline-flex items-center gap-2 rounded-full border px-3.5 py-2 text-xs font-bold shadow-lg backdrop-blur-md transition-all duration-200 hover:scale-[1.03] focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 ${
                            enabled
                                ? isDark
                                    ? 'border-amber-400/45 bg-[#081C15]/92 text-amber-200 shadow-black/50 hover:bg-[#0B261C]'
                                    : 'border-amber-300/95 bg-white/95 text-[#06281E] shadow-amber-950/10 hover:bg-amber-50/70'
                                : isDark
                                    ? 'border-slate-700 bg-slate-900/90 text-slate-300 shadow-black/40 hover:border-slate-500'
                                    : 'border-slate-200 bg-white/92 text-slate-600 shadow-slate-900/10 hover:bg-slate-50'
                        }`}
                    >
                        <span
                            className={`flex h-5 w-5 items-center justify-center rounded-full ${
                                enabled
                                    ? 'bg-gradient-to-br from-amber-400 to-[#50B000] text-[#06281E]'
                                    : 'bg-slate-200 text-slate-500 dark:bg-slate-700 dark:text-slate-300'
                            }`}
                        >
                            <Sparkles size={11} />
                        </span>
                        <span className="font-mono text-[11px] font-extrabold tracking-tight tabular-nums">
                            {targetYear}
                        </span>
                        <span className="hidden opacity-35 sm:inline">•</span>
                        <span className="hidden font-mono text-[11px] font-semibold tabular-nums sm:inline">
                            {compactTimer}
                        </span>
                        {dockOpen ? (
                            <ChevronDown size={13} className="opacity-70" />
                        ) : (
                            <ChevronUp size={13} className="opacity-70" />
                        )}
                    </button>

                    {/* Quick 1-Tap Celebration Burst Button beside Pill */}
                    <button
                        type="button"
                        onClick={handleLaunchFinale}
                        title={
                            targetYear === 2027
                                ? t.celebrateBtn || 'Launch 2027 Finale'
                                : `${t.celebrateBtnGeneric || 'Launch Finale'} ${targetYear}`
                        }
                        aria-label={t.launchBurst || 'Fire Burst'}
                        className={`flex h-9 w-9 items-center justify-center rounded-full border shadow-lg backdrop-blur-md transition-all duration-200 hover:scale-110 active:scale-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 ${
                            isDark
                                ? 'border-amber-400/45 bg-gradient-to-br from-amber-400/20 to-emerald-500/20 text-amber-300 shadow-black/40 hover:from-amber-400/35 hover:to-emerald-500/35'
                                : 'border-amber-300 bg-gradient-to-br from-amber-50 to-emerald-50 text-amber-700 shadow-amber-950/10 hover:from-amber-100 hover:to-emerald-100'
                        }`}
                    >
                        <PartyPopper size={15} />
                    </button>
                </div>
            </div>
        </>
    );
}
