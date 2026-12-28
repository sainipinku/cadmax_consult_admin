import { AnimatePresence, motion } from 'framer-motion';
import {
    ArrowDown,
    ArrowRight,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    FolderKanban,
    Mouse,
    Pause,
    Play,
    UserCheck,
} from 'lucide-react';

/**
 * Interactive 4-Step Hero Flow Stepper & Live Workflow Explainer.
 * Renders the mode controls (Scroll Flow ON/OFF, Auto Play, Prev/Next, Skip),
 * a live plain-language explanation of the active step, and the 4 connected
 * operational step cards with continuous scroll/step progress bars.
 */
export default function HeroFlowStepper({
    isDark = false,
    tiles = [],
    flowCopy = {},
    activeStep = 0,
    scrollFlowEnabled = true,
    isAutoPlaying = false,
    isDesktop = false,
    onSelectStep,
    onMoveStep,
    onToggleScrollFlow,
    onToggleAutoPlay,
    onSkipHero,
}) {
    const steps = flowCopy.steps || [];
    const total = Math.max(steps.length, tiles.length, 4);
    const activeFlowStep = steps[activeStep] || steps[0];

    return (
        <div className="mt-8 lg:mt-7">
            {/* Compact Flow Control & Live Step Explanation Shell */}
            <div
                className={`overflow-hidden rounded-2xl border backdrop-blur-md transition-colors ${
                    isDark
                        ? 'border-emerald-500/25 bg-[#071A13]/88 shadow-lg shadow-black/30'
                        : 'border-emerald-200/90 bg-white/92 shadow-md shadow-emerald-950/5'
                }`}
            >
                {/* Controls Header Row */}
                <div
                    className={`flex flex-wrap items-center justify-between gap-2 border-b px-3.5 py-2 sm:px-4 ${
                        isDark ? 'border-emerald-500/15' : 'border-emerald-100'
                    }`}
                >
                    <div className="flex min-w-0 flex-wrap items-center gap-2">
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-[0.14em] text-[#3A8400] dark:bg-emerald-500/15 dark:text-emerald-300">
                            <span
                                aria-hidden="true"
                                className="h-1.5 w-1.5 rounded-full bg-[#50B000] animate-pulse"
                            />
                            {flowCopy.kicker || 'How the Flow Works'}
                        </span>
                        <span
                            className={`font-mono text-[10px] font-bold uppercase tracking-wider ${
                                isDark ? 'text-slate-300' : 'text-[#4B6358]'
                            }`}
                        >
                            {flowCopy.stepLabel || 'Step'} {String(activeStep + 1).padStart(2, '0')}{' '}
                            {flowCopy.ofLabel || 'of'} {String(total).padStart(2, '0')}
                        </span>
                        <span
                            className={`hidden text-[11px] xl:inline ${
                                isDark ? 'text-slate-400' : 'text-[#5D756A]'
                            }`}
                        >
                            •{' '}
                            {isDesktop && scrollFlowEnabled
                                ? flowCopy.scrollHint
                                : flowCopy.clickHint}
                        </span>
                    </div>

                    {/* Interactive Mode & Navigation Controls */}
                    <div className="flex flex-wrap items-center gap-1.5">
                        {/* Desktop Scroll-by-Step Mode Toggle */}
                        <button
                            type="button"
                            onClick={onToggleScrollFlow}
                            aria-pressed={scrollFlowEnabled}
                            className={`hidden items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10px] font-bold transition-all lg:inline-flex ${
                                scrollFlowEnabled
                                    ? isDark
                                        ? 'border-emerald-400/50 bg-emerald-500/15 text-emerald-200 hover:bg-emerald-500/25'
                                        : 'border-[#50B000]/55 bg-emerald-50 text-[#2E6B00] hover:bg-emerald-100/80'
                                    : isDark
                                        ? 'border-emerald-500/20 bg-white/5 text-slate-300 hover:border-emerald-400/40'
                                        : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-emerald-300'
                            }`}
                        >
                            <Mouse size={11} className="shrink-0" />
                            <span>
                                {scrollFlowEnabled
                                    ? flowCopy.scrollModeOn || 'Scroll Flow: On'
                                    : flowCopy.scrollModeOff || 'Scroll Flow: Off'}
                            </span>
                            <span
                                aria-hidden="true"
                                className={`h-1.5 w-1.5 rounded-full ${
                                    scrollFlowEnabled ? 'bg-[#50B000]' : 'bg-slate-400'
                                }`}
                            />
                        </button>

                        {/* Auto Play Toggle */}
                        <button
                            type="button"
                            onClick={onToggleAutoPlay}
                            aria-pressed={isAutoPlaying}
                            className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[10px] font-bold transition-all ${
                                isAutoPlaying
                                    ? 'border-[#50B000] bg-[#50B000] text-white'
                                    : isDark
                                        ? 'border-emerald-500/25 bg-white/5 text-slate-200 hover:border-emerald-400/50'
                                        : 'border-emerald-200 bg-white text-[#244236] hover:border-[#50B000]'
                            }`}
                        >
                            {isAutoPlaying ? <Pause size={10} /> : <Play size={10} />}
                            <span>
                                {isAutoPlaying
                                    ? flowCopy.pause || 'Pause'
                                    : flowCopy.play || 'Auto Play'}
                            </span>
                        </button>

                        {/* Prev / Next Stepper Buttons */}
                        <div className="inline-flex items-center gap-1">
                            <button
                                type="button"
                                onClick={() => onMoveStep?.(-1)}
                                aria-label={flowCopy.prevAria || 'Previous flow step'}
                                className={`flex h-6 w-6 items-center justify-center rounded-full border transition-colors ${
                                    isDark
                                        ? 'border-emerald-500/25 bg-white/5 text-slate-200 hover:border-emerald-400 hover:text-white'
                                        : 'border-emerald-200 bg-white text-[#244236] hover:border-[#50B000] hover:text-[#3A8400]'
                                }`}
                            >
                                <ChevronLeft size={13} />
                            </button>
                            <button
                                type="button"
                                onClick={() => onMoveStep?.(1)}
                                aria-label={flowCopy.nextAria || 'Next flow step'}
                                className={`flex h-6 w-6 items-center justify-center rounded-full border transition-colors ${
                                    isDark
                                        ? 'border-emerald-500/25 bg-white/5 text-slate-200 hover:border-emerald-400 hover:text-white'
                                        : 'border-emerald-200 bg-white text-[#244236] hover:border-[#50B000] hover:text-[#3A8400]'
                                }`}
                            >
                                <ChevronRight size={13} />
                            </button>
                        </div>

                        {/* Skip Hero Button (desktop scroll mode) */}
                        {scrollFlowEnabled && (
                            <button
                                type="button"
                                onClick={onSkipHero}
                                className={`hidden items-center gap-1 rounded-full px-2 py-1 text-[10px] font-bold transition-colors lg:inline-flex ${
                                    isDark
                                        ? 'text-slate-300 hover:bg-white/5 hover:text-emerald-300'
                                        : 'text-[#4B6358] hover:bg-emerald-50 hover:text-[#3A8400]'
                                }`}
                            >
                                <span>{flowCopy.skip || 'Skip Hero'}</span>
                                <ArrowDown size={11} />
                            </button>
                        )}
                    </div>
                </div>

                {/* Master Continuous Scroll / Step Progress Track */}
                <div
                    aria-hidden="true"
                    className={`h-[3px] w-full overflow-hidden ${
                        isDark ? 'bg-emerald-950/90' : 'bg-emerald-100'
                    }`}
                >
                    <div
                        className="hero-flow-master-bar h-full w-full origin-left bg-gradient-to-r from-[#50B000] via-emerald-500 to-[#80D000]"
                        style={{
                            transform: 'scaleX(var(--hero-flow-progress, 0.25))',
                        }}
                    />
                </div>

                {/* Live Active Step Plain-Language Explanation */}
                {activeFlowStep && (
                    <div className="min-h-[68px] px-3.5 py-2.5 sm:px-4">
                        <AnimatePresence mode="wait">
                            <motion.div
                                key={activeFlowStep.id || activeStep}
                                initial={{ opacity: 0, y: 6 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -6 }}
                                transition={{ duration: 0.2, ease: [0.22, 1, 0.36, 1] }}
                                className="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between lg:gap-4"
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="inline-flex h-5 items-center rounded-md bg-gradient-to-r from-[#50B000] to-emerald-600 px-1.5 font-mono text-[10px] font-extrabold text-white">
                                            {activeFlowStep.num}
                                        </span>
                                        <p className="text-xs font-extrabold sm:text-[13px]">
                                            {activeFlowStep.title}
                                        </p>
                                    </div>
                                    <p
                                        className={`mt-1 text-xs leading-relaxed ${
                                            isDark ? 'text-slate-300' : 'text-[#3F594E]'
                                        }`}
                                    >
                                        {activeFlowStep.explanation}
                                    </p>
                                </div>

                                {/* Role & Next-Step Handoff Pills */}
                                <div className="flex shrink-0 flex-wrap items-center gap-2">
                                    {activeFlowStep.owner && (
                                        <span
                                            className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[10px] font-semibold ${
                                                isDark
                                                    ? 'border-emerald-500/25 bg-white/5 text-slate-200'
                                                    : 'border-emerald-200/80 bg-[#F4FAF6] text-[#284539]'
                                            }`}
                                        >
                                            <UserCheck size={11} className="shrink-0 text-[#50B000]" />
                                            <span className="opacity-70">{flowCopy.whoActs || 'Active Team'}:</span>
                                            <span className="font-bold">{activeFlowStep.owner}</span>
                                        </span>
                                    )}
                                    {activeFlowStep.handoff && (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-1 text-[10px] font-bold text-[#3A8400] dark:text-emerald-300">
                                            <ArrowRight size={11} className="shrink-0 text-[#50B000]" />
                                            <span>{activeFlowStep.handoff}</span>
                                        </span>
                                    )}
                                </div>
                            </motion.div>
                        </AnimatePresence>
                    </div>
                )}
            </div>

            {/* 4 Connected Interactive Step Cards (Upgraded Operational Anchor Bar) */}
            <div className="relative mt-2.5 grid grid-cols-2 gap-2.5 lg:grid-cols-4 lg:gap-3">
                {tiles.map((stat, idx) => {
                    const StatIcon = stat.icon || FolderKanban;
                    const isActive = activeStep === idx;
                    const isCompleted = idx < activeStep;
                    const stepNum = String(idx + 1).padStart(2, '0');

                    return (
                        <div key={stat.label} className="relative flex items-stretch">
                            <button
                                type="button"
                                onClick={() => onSelectStep?.(idx)}
                                aria-pressed={isActive}
                                aria-label={`${flowCopy.stepLabel || 'Step'} ${stepNum}: ${stat.label} — ${stat.value}`}
                                className={`hero-tile group relative flex w-full items-center justify-between gap-2.5 overflow-hidden rounded-2xl border p-3 text-left backdrop-blur-md transition-all duration-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] sm:p-3.5 ${
                                    isActive
                                        ? isDark
                                            ? '-translate-y-0.5 border-emerald-400/70 bg-[#0A251B]/95 ring-1 ring-[#50B000]/35 shadow-lg shadow-emerald-950/50'
                                            : '-translate-y-0.5 border-[#50B000] bg-white ring-1 ring-[#50B000]/25 shadow-lg shadow-emerald-950/10'
                                        : isCompleted
                                            ? isDark
                                                ? 'border-emerald-500/35 bg-[#081F16]/85 hover:border-emerald-400/55'
                                                : 'border-emerald-300/90 bg-emerald-50/55 hover:border-[#50B000]/60'
                                            : isDark
                                                ? 'border-emerald-500/20 bg-[#081C15]/80 hover:-translate-y-0.5 hover:border-emerald-400/45 hover:bg-[#0A2219]'
                                                : 'border-emerald-200/80 bg-white/90 shadow-sm hover:-translate-y-0.5 hover:border-[#50B000]/50 hover:shadow-md'
                                }`}
                            >
                                <div className="flex min-w-0 items-center gap-2.5">
                                    <span
                                        className={`relative flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition-all duration-300 sm:h-10 sm:w-10 ${
                                            isActive
                                                ? 'bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/25'
                                                : isCompleted
                                                    ? 'bg-[#50B000]/20 text-[#3A8400] dark:text-emerald-300'
                                                    : 'bg-emerald-500/12 text-[#50B000] dark:bg-emerald-500/15 dark:text-emerald-300'
                                        }`}
                                    >
                                        <StatIcon size={17} />
                                        <span
                                            className={`absolute -right-1 -top-1 flex h-4 min-w-[16px] items-center justify-center rounded-full px-1 font-mono text-[8px] font-extrabold shadow-sm ${
                                                isCompleted
                                                    ? 'bg-[#50B000] text-white'
                                                    : isActive
                                                        ? 'bg-[#06281E] text-white dark:bg-emerald-300 dark:text-[#04120D]'
                                                        : isDark
                                                            ? 'bg-[#0E2B20] text-emerald-300'
                                                            : 'bg-emerald-100 text-[#2E6B00]'
                                            }`}
                                        >
                                            {isCompleted ? <CheckCircle2 size={9} /> : stepNum}
                                        </span>
                                    </span>
                                    <div className="min-w-0">
                                        <div className="truncate text-[10px] font-bold uppercase tracking-[0.14em] opacity-70">
                                            {stat.label}
                                        </div>
                                        <div className="mt-0.5 truncate text-xs font-extrabold sm:text-sm">
                                            {stat.value}
                                        </div>
                                    </div>
                                </div>

                                <ArrowRight
                                    size={14}
                                    className={`shrink-0 transition-all duration-200 ${
                                        isActive
                                            ? 'translate-x-0.5 text-[#50B000] opacity-100 dark:text-emerald-400'
                                            : 'text-[#50B000] opacity-55 group-hover:translate-x-0.5 group-hover:opacity-100 dark:text-emerald-400'
                                    }`}
                                />

                                {/* Per-Step Continuous Scroll / Progress Fill Bar */}
                                <span
                                    aria-hidden="true"
                                    className="pointer-events-none absolute inset-x-0 bottom-0 h-[3px] bg-emerald-500/10"
                                >
                                    <span
                                        className="hero-step-fill-bar block h-full w-full origin-left bg-gradient-to-r from-[#50B000] to-emerald-400"
                                        style={{
                                            transform: `scaleX(var(--hero-step-${idx}-fill, ${
                                                isCompleted || isActive ? 1 : 0
                                            }))`,
                                        }}
                                    />
                                </span>
                            </button>

                            {/* Desktop Flow Connector Arrow between Cards */}
                            {idx < tiles.length - 1 && (
                                <span
                                    aria-hidden="true"
                                    className={`pointer-events-none absolute -right-2.5 top-1/2 z-20 hidden h-5 w-5 -translate-y-1/2 items-center justify-center rounded-full border text-[10px] transition-colors duration-300 lg:flex ${
                                        idx < activeStep
                                            ? 'border-[#50B000] bg-[#50B000] text-white shadow-sm'
                                            : isDark
                                                ? 'border-emerald-500/30 bg-[#061812] text-emerald-400/70'
                                                : 'border-emerald-200 bg-white text-[#50B000]'
                                    }`}
                                >
                                    <ChevronRight size={11} />
                                </span>
                            )}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
