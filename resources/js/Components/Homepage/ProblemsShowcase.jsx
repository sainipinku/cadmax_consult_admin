import { useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    AlertTriangle,
    ArrowRight,
    Camera,
    CheckCircle2,
    FileSpreadsheet,
    PhoneCall,
    Sparkles,
} from 'lucide-react';
import {
    PixelBarPrimitive,
    SplitHeading,
    Tilt3DCard,
} from '@/Components/PublicMotion';

const CHAOS_ICONS = [PhoneCall, Camera, FileSpreadsheet];

/**
 * Interactive "Chaos → Clarity" showcase for Homepage Section 2 (#problem).
 * Preserves #problem-grid, .problem-card, and .problem-summary-pill selectors
 * so Homepage.jsx's GSAP ScrollTrigger entrance animations run cleanly.
 */
export default function ProblemsShowcase({ isDark = false, problems = [], copy }) {
    const [mode, setMode] = useState('before');
    const [activeCategory, setActiveCategory] = useState('all');
    const [solvedIds, setSolvedIds] = useState(() => new Set());

    const isAfterGlobal = mode === 'after';
    const chaosChips = copy.chaosChips || [];
    const categories = [
        { id: 'all', label: copy.categories?.all || 'All 9 Challenges' },
        { id: 'field', label: copy.categories?.field || 'Field & GPS' },
        { id: 'fleet', label: copy.categories?.fleet || 'Fleet & Media' },
        { id: 'office', label: copy.categories?.office || 'Office & Reports' },
    ];

    const filteredProblems =
        activeCategory === 'all'
            ? problems
            : problems.filter((item) => item.category === activeCategory);

    const handleModeChange = (nextMode) => {
        setMode(nextMode);
        if (nextMode === 'before') {
            setSolvedIds(new Set());
        }
    };

    const toggleCardSolved = (idx) => {
        if (isAfterGlobal) return;
        setSolvedIds((prev) => {
            const next = new Set(prev);
            if (next.has(idx)) {
                next.delete(idx);
            } else {
                next.add(idx);
            }
            return next;
        });
    };

    return (
        <section
            id="problem"
            className={`relative overflow-hidden border-t py-20 lg:py-24 transition-colors duration-700 ${
                isDark
                    ? 'border-emerald-500/15 bg-[#061A13]'
                    : 'border-emerald-100 bg-white'
            }`}
        >
            {/* Ambient Radial Glow Orbs (shift smoothly from warm amber to emerald) */}
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden">
                <div
                    className={`absolute -top-24 left-1/4 h-80 w-80 -translate-x-1/2 rounded-full blur-3xl transition-colors duration-700 ${
                        isAfterGlobal
                            ? 'bg-[#50B000]/14 dark:bg-emerald-500/15'
                            : 'bg-amber-400/14 dark:bg-amber-500/10'
                    }`}
                />
                <div
                    className={`absolute -bottom-24 right-1/4 h-80 w-80 translate-x-1/2 rounded-full blur-3xl transition-colors duration-700 ${
                        isAfterGlobal
                            ? 'bg-emerald-400/16 dark:bg-[#50B000]/14'
                            : 'bg-emerald-400/10 dark:bg-emerald-500/8'
                    }`}
                />
            </div>

            <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                {/* Header */}
                <div className="mx-auto max-w-3xl text-center">
                    <span
                        className={`inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-bold uppercase tracking-[0.2em] transition-colors duration-500 ${
                            isAfterGlobal
                                ? isDark
                                    ? 'border-emerald-400/35 bg-emerald-500/15 text-emerald-300'
                                    : 'border-emerald-200 bg-emerald-50 text-[#3A8400]'
                                : isDark
                                    ? 'border-amber-400/30 bg-amber-500/10 text-amber-300'
                                    : 'border-amber-200 bg-amber-50 text-amber-700'
                        }`}
                    >
                        <span
                            aria-hidden="true"
                            className={`h-2 w-2 rounded-full animate-pulse ${
                                isAfterGlobal ? 'bg-[#50B000]' : 'bg-amber-500'
                            }`}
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
                    <p
                        className={`mt-4 text-base leading-relaxed ${
                            isDark ? 'text-slate-300' : 'text-[#4B6358]'
                        }`}
                    >
                        {copy.intro}
                    </p>
                    <p className="mt-4 text-sm font-bold uppercase tracking-wider text-[#50B000] dark:text-emerald-400">
                        {copy.subIntro}
                    </p>
                </div>

                {/* Kinetic "Chaos → Clarity" Visual Bridge Ribbon */}
                <div
                    className={`mt-9 rounded-3xl border p-4 shadow-sm backdrop-blur-md transition-colors duration-500 sm:p-5 ${
                        isDark
                            ? 'border-emerald-500/20 bg-[#0A1F17]/80'
                            : 'border-emerald-200/80 bg-[#F8FAF9]/90'
                    }`}
                >
                    <div className="flex flex-col items-center gap-4 lg:flex-row lg:justify-between">
                        {/* Left: 3 Floating Friction Chips */}
                        <div className="flex flex-wrap items-center justify-center gap-2.5 lg:justify-start">
                            {chaosChips.map((chip, idx) => {
                                const ChipIcon = CHAOS_ICONS[idx] || PhoneCall;
                                return (
                                    <span
                                        key={chip}
                                        style={{ animationDelay: `${idx * 0.45}s` }}
                                        className={`problem-chip-drift inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold transition-all duration-500 ${
                                            isAfterGlobal
                                                ? isDark
                                                    ? 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300/85 line-through decoration-[#50B000]/80'
                                                    : 'border-emerald-200 bg-emerald-50/80 text-emerald-800/75 line-through decoration-[#50B000]'
                                                : isDark
                                                    ? 'border-amber-400/30 bg-amber-500/10 text-amber-200'
                                                    : 'border-amber-200 bg-white text-amber-800 shadow-sm'
                                        }`}
                                    >
                                        {isAfterGlobal ? (
                                            <CheckCircle2 size={14} className="shrink-0 text-[#50B000]" />
                                        ) : (
                                            <ChipIcon size={14} className="shrink-0 text-amber-500" />
                                        )}
                                        <span>{chip}</span>
                                    </span>
                                );
                            })}
                        </div>

                        {/* Center: Animated Gradient Flow Beam */}
                        <div
                            aria-hidden="true"
                            className="flex w-full max-w-[160px] items-center justify-center gap-2 lg:mx-2"
                        >
                            <span className="problem-flow-beam h-[3px] flex-1 rounded-full" />
                            <span
                                className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full border shadow-sm transition-all duration-500 ${
                                    isAfterGlobal
                                        ? 'border-[#50B000] bg-[#50B000] text-white scale-110 shadow-emerald-600/30'
                                        : isDark
                                            ? 'border-emerald-500/35 bg-[#061A13] text-emerald-300'
                                            : 'border-emerald-200 bg-white text-[#50B000]'
                                }`}
                            >
                                {isAfterGlobal ? (
                                    <Sparkles size={15} />
                                ) : (
                                    <ArrowRight size={15} className="rotate-90 lg:rotate-0" />
                                )}
                            </span>
                            <span className="problem-flow-beam h-[3px] flex-1 rounded-full" />
                        </div>

                        {/* Right: Unified Clarity Hub */}
                        <div
                            className={`flex w-full items-center gap-3 rounded-2xl border px-4 py-2.5 transition-all duration-500 lg:w-auto lg:min-w-[270px] ${
                                isAfterGlobal
                                    ? 'border-[#50B000]/60 bg-gradient-to-r from-[#50B000]/15 to-emerald-500/15 shadow-md shadow-emerald-600/10'
                                    : isDark
                                        ? 'border-emerald-500/30 bg-emerald-500/10'
                                        : 'border-emerald-200 bg-white shadow-sm'
                            }`}
                        >
                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-sm">
                                <CheckCircle2 size={17} />
                            </span>
                            <div className="min-w-0 leading-tight">
                                <p className="text-xs font-extrabold text-[#06281E] dark:text-white">
                                    {copy.clarityLabel}
                                </p>
                                <p
                                    className={`mt-0.5 text-[11px] font-medium ${
                                        isDark ? 'text-emerald-300' : 'text-[#3A8400]'
                                    }`}
                                >
                                    {copy.claritySub}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Interactive Controls: Before/After Toggle + Category Filters */}
                <div className="mt-8 flex flex-col items-center justify-between gap-4 lg:flex-row">
                    {/* Segmented Mode Switch */}
                    <div
                        role="tablist"
                        aria-label={copy.toggleHint}
                        className={`inline-flex flex-wrap justify-center gap-1 rounded-2xl border p-1 ${
                            isDark
                                ? 'border-emerald-500/20 bg-[#04120D]'
                                : 'border-emerald-200/80 bg-[#F2F8F4]'
                        }`}
                    >
                        <button
                            type="button"
                            role="tab"
                            aria-selected={mode === 'before'}
                            onClick={() => handleModeChange('before')}
                            className={`relative z-10 inline-flex items-center gap-2 whitespace-nowrap rounded-xl px-4 py-2 text-xs font-bold transition-colors sm:text-sm ${
                                mode === 'before'
                                    ? 'text-white'
                                    : isDark
                                        ? 'text-slate-300 hover:text-amber-200'
                                        : 'text-[#314A3F] hover:text-amber-700'
                            }`}
                        >
                            {mode === 'before' && (
                                <motion.span
                                    layoutId="problemModePill"
                                    transition={{ type: 'spring', stiffness: 420, damping: 32 }}
                                    className="absolute inset-0 -z-10 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 shadow-md shadow-amber-500/25"
                                />
                            )}
                            <AlertTriangle size={14} className="shrink-0" />
                            <span>{copy.modeBefore}</span>
                        </button>

                        <button
                            type="button"
                            role="tab"
                            aria-selected={mode === 'after'}
                            onClick={() => handleModeChange('after')}
                            className={`relative z-10 inline-flex items-center gap-2 whitespace-nowrap rounded-xl px-4 py-2 text-xs font-bold transition-colors sm:text-sm ${
                                mode === 'after'
                                    ? 'text-white'
                                    : isDark
                                        ? 'text-slate-300 hover:text-emerald-200'
                                        : 'text-[#314A3F] hover:text-[#3A8400]'
                            }`}
                        >
                            {mode === 'after' && (
                                <motion.span
                                    layoutId="problemModePill"
                                    transition={{ type: 'spring', stiffness: 420, damping: 32 }}
                                    className="absolute inset-0 -z-10 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 shadow-md shadow-emerald-600/25"
                                />
                            )}
                            <CheckCircle2 size={14} className="shrink-0" />
                            <span>{copy.modeAfter}</span>
                        </button>
                    </div>

                    {/* Category Filter Chips */}
                    <div className="flex flex-wrap items-center justify-center gap-2">
                        {categories.map((cat) => {
                            const isCatActive = activeCategory === cat.id;
                            return (
                                <button
                                    key={cat.id}
                                    type="button"
                                    aria-pressed={isCatActive}
                                    onClick={() => setActiveCategory(cat.id)}
                                    className={`rounded-full border px-3.5 py-1.5 text-xs font-bold transition-all duration-200 ${
                                        isCatActive
                                            ? 'border-[#50B000] bg-[#50B000] text-white shadow-sm shadow-emerald-600/20'
                                            : isDark
                                                ? 'border-emerald-500/20 bg-white/5 text-slate-300 hover:border-emerald-400/40 hover:text-white'
                                                : 'border-emerald-200/80 bg-white text-[#314A3F] hover:border-[#50B000]/50 hover:text-[#3A8400]'
                                    }`}
                                >
                                    {cat.label}
                                </button>
                            );
                        })}
                    </div>
                </div>

                <p
                    className={`mt-3 text-center text-xs font-medium lg:text-left ${
                        isDark ? 'text-slate-400' : 'text-slate-500'
                    }`}
                >
                    {copy.toggleHint}
                </p>

                {/* 9 Interactive Animated Problem Cards */}
                <div
                    id="problem-grid"
                    className="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3"
                >
                    {filteredProblems.map((problem) => {
                        const isCardSolved = isAfterGlobal || solvedIds.has(problem.origIdx);
                        const ProblemIcon = problem.icon;
                        const numLabel = String(problem.origIdx + 1).padStart(2, '0');

                        return (
                            <div key={problem.title} className="problem-card h-full">
                                <Tilt3DCard
                                    maxTilt={4.5}
                                    scaleOnHover={1.015}
                                    glowColor={
                                        isCardSolved
                                            ? isDark
                                                ? 'rgba(80, 176, 0, 0.22)'
                                                : 'rgba(80, 176, 0, 0.16)'
                                            : isDark
                                                ? 'rgba(245, 158, 11, 0.16)'
                                                : 'rgba(245, 158, 11, 0.13)'
                                    }
                                    className={`group relative flex h-full flex-col overflow-hidden rounded-2xl border transition-all duration-300 ${
                                        isCardSolved
                                            ? isDark
                                                ? 'border-emerald-400/45 bg-gradient-to-br from-[#0B261C] to-[#071A13] shadow-lg shadow-emerald-950/40'
                                                : 'border-[#50B000]/45 bg-gradient-to-br from-white to-emerald-50/75 shadow-md shadow-emerald-950/5'
                                            : isDark
                                                ? 'border-emerald-500/20 bg-[#0A1F17] hover:border-[#50B000]/50'
                                                : 'border-emerald-100 bg-[#F8FAF9] hover:border-[#50B000]/45 hover:bg-white hover:shadow-lg hover:shadow-emerald-950/5'
                                    }`}
                                >
                                    {/* Animated Top Accent Bar */}
                                    <span
                                        aria-hidden="true"
                                        className={`absolute inset-x-0 top-0 h-[3px] origin-left transition-transform duration-500 ${
                                            isCardSolved
                                                ? 'scale-x-100 bg-gradient-to-r from-[#50B000] via-emerald-400 to-[#80D000]'
                                                : 'scale-x-0 bg-gradient-to-r from-amber-500 via-[#50B000] to-emerald-400 group-hover:scale-x-100'
                                        }`}
                                    />

                                    <button
                                        type="button"
                                        onClick={() => toggleCardSolved(problem.origIdx)}
                                        aria-pressed={isCardSolved}
                                        className="flex h-full w-full flex-col p-6 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] focus-visible:ring-inset rounded-2xl"
                                    >
                                        {/* Header Row: Icon + Index & Status Pill */}
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="relative">
                                                <div
                                                    className={`inline-flex h-11 w-11 items-center justify-center rounded-xl transition-all duration-300 group-hover:scale-110 group-hover:-rotate-3 ${
                                                        isCardSolved
                                                            ? 'bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/25'
                                                            : isDark
                                                                ? 'bg-amber-500/15 text-amber-300 group-hover:bg-[#50B000]/20 group-hover:text-emerald-300'
                                                                : 'bg-amber-100/90 text-amber-600 group-hover:bg-[#50B000]/15 group-hover:text-[#50B000]'
                                                    }`}
                                                >
                                                    <ProblemIcon size={21} />
                                                </div>
                                                {isCardSolved && (
                                                    <span
                                                        aria-hidden="true"
                                                        className="absolute -bottom-1 -right-1 flex h-5 w-5 items-center justify-center rounded-full bg-white text-[#50B000] shadow-sm dark:bg-[#061A13]"
                                                    >
                                                        <CheckCircle2 size={14} />
                                                    </span>
                                                )}
                                            </div>

                                            <div className="flex items-center gap-2">
                                                <span
                                                    className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold transition-colors duration-300 ${
                                                        isCardSolved
                                                            ? 'bg-emerald-500/15 text-[#3A8400] dark:text-emerald-300'
                                                            : isDark
                                                                ? 'bg-amber-500/15 text-amber-300'
                                                                : 'bg-amber-100/80 text-amber-700'
                                                    }`}
                                                >
                                                    {isCardSolved ? copy.solvedTag : copy.painTag}
                                                </span>
                                                <span
                                                    className={`font-mono text-xs font-bold opacity-45 ${
                                                        isDark ? 'text-slate-300' : 'text-[#06281E]'
                                                    }`}
                                                >
                                                    {numLabel}
                                                </span>
                                            </div>
                                        </div>

                                        {/* Animated Before / After Card Body */}
                                        <div className="mt-4 flex flex-1 flex-col">
                                            <AnimatePresence mode="wait" initial={false}>
                                                {isCardSolved ? (
                                                    <motion.div
                                                        key="solved"
                                                        initial={{ opacity: 0, y: 6 }}
                                                        animate={{ opacity: 1, y: 0 }}
                                                        exit={{ opacity: 0, y: -6 }}
                                                        transition={{ duration: 0.2 }}
                                                        className="flex flex-1 flex-col"
                                                    >
                                                        <span
                                                            className={`text-[11px] font-semibold line-through opacity-65 ${
                                                                isDark ? 'text-slate-400' : 'text-slate-500'
                                                            }`}
                                                        >
                                                            {problem.title}
                                                        </span>
                                                        <h3 className="mt-1.5 text-base font-extrabold text-[#06281E] dark:text-white">
                                                            {copy.fixLabel}
                                                        </h3>
                                                        <p
                                                            className={`mt-2 text-sm font-medium leading-relaxed ${
                                                                isDark ? 'text-emerald-100/90' : 'text-[#1E4435]'
                                                            }`}
                                                        >
                                                            {problem.fix}
                                                        </p>
                                                    </motion.div>
                                                ) : (
                                                    <motion.div
                                                        key="pain"
                                                        initial={{ opacity: 0, y: 6 }}
                                                        animate={{ opacity: 1, y: 0 }}
                                                        exit={{ opacity: 0, y: -6 }}
                                                        transition={{ duration: 0.2 }}
                                                        className="flex flex-1 flex-col"
                                                    >
                                                        <h3 className="text-base font-bold text-[#06281E] dark:text-white">
                                                            {problem.title}
                                                        </h3>
                                                        <p
                                                            className={`mt-2 text-sm leading-relaxed ${
                                                                isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                            }`}
                                                        >
                                                            {problem.description}
                                                        </p>
                                                    </motion.div>
                                                )}
                                            </AnimatePresence>
                                        </div>

                                        {/* Always-readable Solution Reveal Footer Strip */}
                                        <div
                                            className={`mt-5 border-t pt-3 transition-colors duration-300 ${
                                                isCardSolved
                                                    ? 'border-emerald-500/25'
                                                    : isDark
                                                        ? 'border-emerald-500/15 group-hover:border-emerald-400/35'
                                                        : 'border-emerald-100 group-hover:border-[#50B000]/35'
                                            }`}
                                        >
                                            {isCardSolved ? (
                                                <div className="flex items-center justify-between gap-2 text-xs font-bold text-[#3A8400] dark:text-emerald-300">
                                                    <span className="inline-flex items-center gap-1.5">
                                                        <CheckCircle2 size={14} className="text-[#50B000]" />
                                                        <span>{copy.solvedTag}</span>
                                                    </span>
                                                    <span className="font-mono text-[10px] uppercase tracking-wider opacity-75">
                                                        #{numLabel}
                                                    </span>
                                                </div>
                                            ) : (
                                                <div className="flex items-start justify-between gap-2">
                                                    <div className="min-w-0">
                                                        <p className="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.14em] text-[#3A8400] dark:text-emerald-400">
                                                            <Sparkles size={11} className="shrink-0" />
                                                            <span>{copy.fixLabel}</span>
                                                        </p>
                                                        <p
                                                            className={`mt-1 line-clamp-2 text-[11px] font-medium leading-relaxed transition-colors ${
                                                                isDark
                                                                    ? 'text-slate-300 group-hover:text-emerald-200'
                                                                    : 'text-[#3A5A4B] group-hover:text-[#06281E]'
                                                            }`}
                                                        >
                                                            {problem.fix}
                                                        </p>
                                                    </div>
                                                    <ArrowRight
                                                        size={14}
                                                        className="mt-0.5 shrink-0 text-[#50B000] transition-transform duration-300 group-hover:translate-x-1 dark:text-emerald-400"
                                                    />
                                                </div>
                                            )}
                                        </div>
                                    </button>
                                </Tilt3DCard>
                            </div>
                        );
                    })}
                </div>

                {/* Upgraded Resolution Callout Banner */}
                <div className="mt-12 flex justify-center">
                    <div className="problem-summary-pill animated-funnel-border w-full max-w-3xl rounded-2xl p-[1.5px] shadow-xl shadow-emerald-600/12">
                        <div
                            className={`flex flex-col items-center justify-between gap-4 rounded-[14px] px-6 py-4 sm:flex-row ${
                                isDark ? 'bg-[#081C15]' : 'bg-white'
                            }`}
                        >
                            <div className="flex items-center gap-3 text-center sm:text-left">
                                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-[#50B000] dark:text-emerald-300">
                                    <CheckCircle2 size={20} />
                                </span>
                                <p className="text-sm font-extrabold text-[#06281E] dark:text-white sm:text-base">
                                    {copy.pill}
                                </p>
                            </div>

                            <a
                                href="#features"
                                className="group sr-cta-sheen shrink-0 whitespace-nowrap inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-5 py-2.5 text-xs font-bold text-white shadow-md shadow-emerald-600/20 transition-all hover:from-[#439600] hover:to-emerald-500 sm:text-sm"
                            >
                                <span>{copy.ctaFeatures}</span>
                                <ArrowRight
                                    size={15}
                                    className="transition-transform duration-300 group-hover:translate-x-1"
                                />
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}
