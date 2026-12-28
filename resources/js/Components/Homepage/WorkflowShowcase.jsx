import { useEffect, useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    CalendarCheck,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    FolderKanban,
    Pause,
    Play,
    UserCheck,
} from 'lucide-react';
import {
    PixelBarPrimitive,
    RollButtonContent,
    SplitHeading,
    Tilt3DCard,
} from '@/Components/PublicMotion';
import { prefersReducedMotion } from '@/lib/motionConfig';

/**
 * Interactive 6-Step Survey Lifecycle Showcase for Homepage Section 5 (#workflow).
 * Preserves #workflow-grid, #workflow-route-path, #workflow-rover-pin, and plain outer
 * .workflow-step-card wrappers so Homepage.jsx's GSAP ScrollTrigger + MotionPath work cleanly.
 */
export default function WorkflowShowcase({
    isDark = false,
    steps = [],
    copy,
    onOpenDemo,
}) {
    const [activeIdx, setActiveIdx] = useState(0);
    const [isPlaying, setIsPlaying] = useState(false);

    const total = steps.length;
    const activeStep = steps[activeIdx] || steps[0];
    const progressPct = total > 1 ? (activeIdx / (total - 1)) * 100 : 0;

    useEffect(() => {
        if (!isPlaying || total <= 1 || prefersReducedMotion()) return undefined;

        const timer = window.setInterval(() => {
            setActiveIdx((prev) => (prev + 1) % total);
        }, 2800);

        return () => window.clearInterval(timer);
    }, [isPlaying, total]);

    const handleSelectStep = (idx) => {
        setIsPlaying(false);
        setActiveIdx(idx);
    };

    const handleMove = (delta) => {
        setIsPlaying(false);
        setActiveIdx((prev) => (prev + delta + total) % total);
    };

    const handleTogglePlay = () => {
        if (prefersReducedMotion()) return;
        setIsPlaying((prev) => !prev);
    };

    const ActiveIcon = activeStep?.icon || FolderKanban;

    return (
        <section
            id="workflow"
            className={`relative overflow-hidden border-t py-20 lg:py-24 ${
                isDark
                    ? 'border-emerald-500/15 bg-[#04120D]'
                    : 'border-emerald-100 bg-[#F8FAF9]'
            }`}
        >
            {/* Ambient Emerald Orbs */}
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden">
                <div className="absolute -top-24 right-1/3 h-80 w-80 translate-x-1/2 rounded-full bg-[#50B000]/10 blur-3xl dark:bg-emerald-500/12" />
                <div className="absolute -bottom-24 left-1/4 h-72 w-72 rounded-full bg-emerald-400/10 blur-3xl dark:bg-[#50B000]/10" />
            </div>

            <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                {/* Header */}
                <div className="mx-auto max-w-3xl text-center">
                    <span
                        className={`inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-bold uppercase tracking-[0.2em] ${
                            isDark
                                ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                : 'border-emerald-200 bg-white text-[#3A8400] shadow-sm'
                        }`}
                    >
                        <span
                            aria-hidden="true"
                            className="h-2 w-2 rounded-full bg-[#50B000] animate-pulse"
                        />
                        {copy.badge}
                    </span>
                    <SplitHeading
                        as="h2"
                        variant="lines"
                        className="mt-4 text-3xl font-extrabold tracking-tight sm:text-4xl lg:text-[2.65rem] lg:leading-[1.12]"
                    >
                        {copy.heading}
                    </SplitHeading>
                    <PixelBarPrimitive className="mt-4" widthClass="w-28" />
                    {copy.intro && (
                        <p
                            className={`mt-4 text-base leading-relaxed ${
                                isDark ? 'text-slate-300' : 'text-[#4B6358]'
                            }`}
                        >
                            {copy.intro}
                        </p>
                    )}
                </div>

                {/* Interactive 6-Node Timeline Progress Rail & Stage Summary */}
                <div
                    className={`mt-10 rounded-3xl border p-4 shadow-lg backdrop-blur-md sm:p-6 ${
                        isDark
                            ? 'border-emerald-500/25 bg-[#081C15]/90 shadow-black/35'
                            : 'border-emerald-200/90 bg-white/95 shadow-emerald-950/8'
                    }`}
                >
                    {/* Top Row: Connected 6-Node Track */}
                    <div className="relative px-2 py-2 sm:px-4">
                        {/* Background Track */}
                        <div
                            aria-hidden="true"
                            className={`absolute left-6 right-6 top-1/2 h-1 -translate-y-1/2 rounded-full sm:left-8 sm:right-8 ${
                                isDark ? 'bg-emerald-500/20' : 'bg-emerald-100'
                            }`}
                        />
                        {/* Animated Active Track Fill */}
                        <div
                            aria-hidden="true"
                            className="absolute left-6 right-6 top-1/2 h-1 -translate-y-1/2 overflow-hidden rounded-full sm:left-8 sm:right-8"
                        >
                            <div
                                style={{ width: `${progressPct}%` }}
                                className="admin-progress-sweep h-full rounded-full transition-all duration-500 ease-out"
                            />
                        </div>

                        <div className="relative z-10 flex items-center justify-between gap-2">
                            {steps.map((step, idx) => {
                                const isDone = idx < activeIdx;
                                const isCurrent = idx === activeIdx;
                                const nodeLabel = String(idx + 1).padStart(2, '0');
                                return (
                                    <button
                                        key={`node-${step.step}`}
                                        type="button"
                                        aria-pressed={isCurrent}
                                        aria-label={`${step.step}: ${step.title}`}
                                        onClick={() => handleSelectStep(idx)}
                                        className="group relative flex h-9 w-9 shrink-0 items-center justify-center rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] sm:h-10 sm:w-10"
                                    >
                                        {isCurrent && (
                                            <span
                                                aria-hidden="true"
                                                className="hero-radar-pulse absolute inset-0 rounded-full bg-[#50B000]/45"
                                            />
                                        )}
                                        <span
                                            className={`relative z-10 flex h-full w-full items-center justify-center rounded-full border-2 font-mono text-xs font-extrabold transition-all duration-300 ${
                                                isCurrent
                                                    ? 'scale-110 border-white bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-lg shadow-emerald-600/35'
                                                    : isDone
                                                        ? 'border-[#50B000] bg-[#50B000] text-white'
                                                        : isDark
                                                            ? 'border-emerald-500/30 bg-[#0A1F17] text-slate-300 group-hover:border-emerald-400/60 group-hover:text-white'
                                                            : 'border-emerald-200 bg-white text-[#314A3F] group-hover:border-[#50B000] group-hover:text-[#3A8400]'
                                            }`}
                                        >
                                            {isDone ? <CheckCircle2 size={15} /> : nodeLabel}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Bottom Stage Summary & Controls */}
                    {activeStep && (
                        <div
                            className={`mt-4 flex flex-col gap-4 border-t pt-4 md:flex-row md:items-center md:justify-between ${
                                isDark ? 'border-emerald-500/15' : 'border-emerald-100'
                            }`}
                        >
                            <div className="min-w-0 flex-1">
                                <AnimatePresence mode="wait">
                                    <motion.div
                                        key={activeStep.step}
                                        initial={{ opacity: 0, y: 6 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: -6 }}
                                        transition={{ duration: 0.22 }}
                                        className="flex flex-col gap-3 sm:flex-row sm:items-center"
                                    >
                                        <span className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/20">
                                            <ActiveIcon size={20} />
                                        </span>
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-mono text-[11px] font-extrabold uppercase tracking-wider text-[#50B000] dark:text-emerald-400">
                                                    {activeStep.step}
                                                </span>
                                                <span className="text-sm font-extrabold sm:text-base">
                                                    {activeStep.title}
                                                </span>
                                            </div>
                                            <p
                                                className={`mt-0.5 text-xs leading-relaxed sm:text-sm ${
                                                    isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                }`}
                                            >
                                                {activeStep.description}
                                            </p>
                                            <div className="mt-2 flex flex-wrap gap-2">
                                                {activeStep.owner && (
                                                    <span
                                                        className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${
                                                            isDark
                                                                ? 'border-emerald-500/25 bg-white/5 text-slate-200'
                                                                : 'border-emerald-200/80 bg-[#F4FAF6] text-[#314A3F]'
                                                        }`}
                                                    >
                                                        <UserCheck size={11} className="text-[#50B000]" />
                                                        <span className="opacity-70">{copy.ownerLabel}:</span>
                                                        <span>{activeStep.owner}</span>
                                                    </span>
                                                )}
                                                {activeStep.output && (
                                                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-bold text-[#3A8400] dark:text-emerald-300">
                                                        <CheckCircle2 size={11} className="text-[#50B000]" />
                                                        <span>{activeStep.output}</span>
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </motion.div>
                                </AnimatePresence>
                            </div>

                            <div className="flex shrink-0 items-center gap-2 self-start md:self-center">
                                <button
                                    type="button"
                                    onClick={() => handleMove(-1)}
                                    aria-label="Previous step"
                                    className={`flex h-9 w-9 items-center justify-center rounded-xl border transition ${
                                        isDark
                                            ? 'border-emerald-500/25 bg-white/5 text-slate-200 hover:border-emerald-400/50 hover:text-emerald-300'
                                            : 'border-emerald-200 bg-white text-[#314A3F] hover:border-[#50B000] hover:text-[#3A8400]'
                                    }`}
                                >
                                    <ChevronLeft size={16} />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleMove(1)}
                                    aria-label="Next step"
                                    className={`flex h-9 w-9 items-center justify-center rounded-xl border transition ${
                                        isDark
                                            ? 'border-emerald-500/25 bg-white/5 text-slate-200 hover:border-emerald-400/50 hover:text-emerald-300'
                                            : 'border-emerald-200 bg-white text-[#314A3F] hover:border-[#50B000] hover:text-[#3A8400]'
                                    }`}
                                >
                                    <ChevronRight size={16} />
                                </button>
                                <button
                                    type="button"
                                    aria-pressed={isPlaying}
                                    onClick={handleTogglePlay}
                                    className="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-3.5 text-xs font-bold text-white shadow-md shadow-emerald-600/20 transition hover:from-[#439600] hover:to-emerald-500"
                                >
                                    {isPlaying ? <Pause size={13} /> : <Play size={13} />}
                                    <span>{isPlaying ? copy.pauseTour : copy.playTour}</span>
                                </button>
                            </div>
                        </div>
                    )}
                </div>

                {/* 6-Step Grid with Corrected Reading-Order Route SVG (01→02→03 → gutter → 04→05→06) */}
                <div id="workflow-grid" className="relative mt-10">
                    {/* Desktop Animated Survey Expedition Route Overlay */}
                    <svg
                        viewBox="0 0 1200 480"
                        fill="none"
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-0 hidden h-full w-full lg:block"
                        preserveAspectRatio="none"
                    >
                        <path
                            id="workflow-route-path"
                            d="M 190 110 L 1010 110 C 1110 110, 1110 240, 1010 240 L 190 240 C 90 240, 90 370, 190 370 L 1010 370"
                            stroke="#50B000"
                            strokeOpacity="0.42"
                            strokeWidth="2.5"
                            strokeDasharray="8 8"
                        />
                        <g id="workflow-rover-pin">
                            <circle r="13" fill="#50B000" fillOpacity="0.22" />
                            <circle r="6" fill="#50B000" stroke="#ffffff" strokeWidth="2.2" />
                        </g>
                    </svg>

                    <div className="relative z-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3 lg:gap-y-12">
                        {steps.map((item, idx) => {
                            const isCurrent = idx === activeIdx;
                            const isDone = idx < activeIdx;
                            const StepIcon = item.icon;
                            const numLabel = String(idx + 1).padStart(2, '0');

                            return (
                                <div key={item.step} className="workflow-step-card h-full">
                                    <Tilt3DCard
                                        maxTilt={4}
                                        scaleOnHover={1.014}
                                        glowColor={
                                            isDark
                                                ? 'rgba(80, 176, 0, 0.2)'
                                                : 'rgba(80, 176, 0, 0.14)'
                                        }
                                        className={`group relative flex h-full flex-col overflow-hidden rounded-2xl border transition-all duration-300 ${
                                            isCurrent
                                                ? isDark
                                                    ? 'border-emerald-400/60 bg-gradient-to-br from-[#0C271D] to-[#081B14] shadow-lg shadow-emerald-950/50 ring-1 ring-emerald-400/25'
                                                    : 'border-[#50B000]/65 bg-white shadow-lg shadow-emerald-950/10 ring-1 ring-[#50B000]/20'
                                                : isDone
                                                    ? isDark
                                                        ? 'border-emerald-500/35 bg-[#0A2018]'
                                                        : 'border-emerald-200 bg-emerald-50/40 shadow-sm hover:border-[#50B000]/50 hover:bg-white'
                                                    : isDark
                                                        ? 'border-emerald-500/20 bg-[#0A1F17] hover:border-emerald-400/45'
                                                        : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/45 hover:shadow-md'
                                        }`}
                                    >
                                        {/* Animated Top Accent Bar */}
                                        <span
                                            aria-hidden="true"
                                            className={`absolute inset-x-0 top-0 h-[3px] origin-left transition-transform duration-500 ${
                                                isCurrent
                                                    ? 'admin-progress-sweep scale-x-100'
                                                    : isDone
                                                        ? 'scale-x-100 bg-[#50B000]'
                                                        : 'scale-x-0 bg-gradient-to-r from-[#50B000] to-emerald-400 group-hover:scale-x-100'
                                            }`}
                                        />

                                        <button
                                            type="button"
                                            aria-pressed={isCurrent}
                                            onClick={() => handleSelectStep(idx)}
                                            className="flex h-full w-full flex-col p-6 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] focus-visible:ring-inset rounded-2xl"
                                        >
                                            {/* Header Row */}
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center gap-2">
                                                    <span
                                                        className={`rounded-lg px-3 py-1 text-xs font-extrabold tracking-wider shadow-sm transition-colors ${
                                                            isCurrent || isDone
                                                                ? 'bg-gradient-to-r from-[#50B000] to-emerald-600 text-white'
                                                                : isDark
                                                                    ? 'bg-emerald-500/15 text-emerald-300'
                                                                    : 'bg-emerald-50 text-[#3A8400]'
                                                        }`}
                                                    >
                                                        {item.step}
                                                    </span>
                                                    {isDone && (
                                                        <CheckCircle2
                                                            size={15}
                                                            className="text-[#50B000]"
                                                            aria-hidden="true"
                                                        />
                                                    )}
                                                </div>

                                                <span
                                                    className={`inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition-all duration-300 group-hover:scale-110 group-hover:rotate-6 ${
                                                        isCurrent
                                                            ? 'bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/20'
                                                            : isDark
                                                                ? 'bg-emerald-500/15 text-emerald-300'
                                                                : 'bg-[#50B000]/12 text-[#50B000]'
                                                    }`}
                                                >
                                                    <StepIcon size={19} />
                                                </span>
                                            </div>

                                            <h3 className="mt-4 text-lg font-bold text-[#06281E] dark:text-white">
                                                {item.title}
                                            </h3>
                                            <p
                                                className={`mt-2 flex-1 text-sm leading-relaxed ${
                                                    isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                }`}
                                            >
                                                {item.description}
                                            </p>

                                            {/* Dedicated Non-Overlapping Footer Strip */}
                                            <div
                                                className={`mt-5 flex flex-wrap items-center justify-between gap-2 border-t pt-3 ${
                                                    isDark
                                                        ? 'border-emerald-500/15'
                                                        : 'border-emerald-100'
                                                }`}
                                            >
                                                {item.owner && (
                                                    <span
                                                        className={`inline-flex items-center gap-1 text-[11px] font-semibold ${
                                                            isDark
                                                                ? 'text-slate-300'
                                                                : 'text-[#314A3F]'
                                                        }`}
                                                    >
                                                        <UserCheck
                                                            size={12}
                                                            className="shrink-0 text-[#50B000]"
                                                        />
                                                        <span>{item.owner}</span>
                                                    </span>
                                                )}

                                                <div className="flex items-center gap-2 ml-auto">
                                                    {item.output && (
                                                        <span className="rounded-full bg-emerald-500/12 px-2 py-0.5 text-[10px] font-bold text-[#3A8400] dark:text-emerald-300">
                                                            {item.output}
                                                        </span>
                                                    )}
                                                    <span
                                                        aria-hidden="true"
                                                        className="font-mono text-xs font-black opacity-35"
                                                    >
                                                        {numLabel}
                                                    </span>
                                                </div>
                                            </div>
                                        </button>
                                    </Tilt3DCard>
                                </div>
                            );
                        })}
                    </div>
                </div>

                {/* Closing Workflow CTA Strip */}
                <div className="mt-12 flex justify-center">
                    <div
                        className={`flex w-full max-w-3xl flex-col items-center justify-between gap-4 rounded-2xl border px-6 py-4 shadow-sm sm:flex-row ${
                            isDark
                                ? 'border-emerald-500/20 bg-[#081C15]/90'
                                : 'border-emerald-200/80 bg-white'
                        }`}
                    >
                        <p className="text-center text-sm font-bold text-[#06281E] dark:text-white sm:text-left sm:text-base">
                            {copy.readyLine}
                        </p>
                        {onOpenDemo && (
                            <button
                                type="button"
                                onClick={onOpenDemo}
                                className="group sr-cta-sheen shrink-0 whitespace-nowrap inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-5 py-2.5 text-xs font-bold text-white shadow-md shadow-emerald-600/20 transition hover:from-[#439600] hover:to-emerald-500 sm:text-sm"
                            >
                                <RollButtonContent>
                                    <CalendarCheck size={15} />
                                    <span>{copy.demoCta}</span>
                                </RollButtonContent>
                            </button>
                        )}
                    </div>
                </div>
            </div>
        </section>
    );
}
