import { useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ArrowRight,
    CalendarCheck,
    CheckCircle2,
    Compass,
    Sparkles,
} from 'lucide-react';
import {
    PixelBarPrimitive,
    RollButtonContent,
    SplitHeading,
    Tilt3DCard,
} from '@/Components/PublicMotion';

/**
 * Interactive Industries & Why Track My Survey showcase for Homepage Section 6 (#industries).
 * Preserves #industries-grid, .industry-tile, .why-card-panel, and .why-reason-item
 * so Homepage.jsx's GSAP ScrollTrigger reveal animations run cleanly.
 */
export default function IndustriesWhyShowcase({
    isDark = false,
    industries = [],
    whyList = [],
    industriesCopy,
    whyCopy,
    onOpenDemo,
}) {
    const [selectedIdx, setSelectedIdx] = useState(0);

    const detailsList = industriesCopy.details || [];
    const activeIndustry = industries[selectedIdx] || industries[0];
    const activeDetail = detailsList[selectedIdx] || detailsList[0];
    const ActiveIcon = activeIndustry?.icon || Compass;

    return (
        <section
            id="industries"
            className={`relative overflow-hidden border-t py-20 lg:py-24 ${
                isDark
                    ? 'border-emerald-500/15 bg-[#061A13]'
                    : 'border-emerald-100 bg-white'
            }`}
        >
            {/* Subtle Ambient Emerald Backdrop */}
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden">
                <div className="absolute -top-20 left-1/4 h-72 w-72 rounded-full bg-[#50B000]/8 blur-3xl dark:bg-emerald-500/10" />
                <div className="absolute -bottom-24 right-1/4 h-80 w-80 rounded-full bg-emerald-400/10 blur-3xl dark:bg-[#50B000]/10" />
            </div>

            <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="grid gap-10 lg:grid-cols-12 lg:items-start lg:gap-12">
                    {/* Left Column: Interactive Surveying Teams Grid */}
                    <div className="lg:col-span-7">
                        <span
                            className={`inline-flex items-center gap-2 rounded-full border px-3.5 py-1 text-xs font-bold uppercase tracking-[0.2em] ${
                                isDark
                                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                    : 'border-emerald-200 bg-emerald-50/80 text-[#3A8400]'
                            }`}
                        >
                            <span
                                aria-hidden="true"
                                className="h-2 w-2 rounded-full bg-[#50B000] animate-pulse"
                            />
                            {industriesCopy.badge}
                        </span>

                        <SplitHeading
                            as="h2"
                            variant="lines"
                            className="mt-4 text-3xl font-extrabold tracking-tight sm:text-4xl lg:text-[2.35rem] lg:leading-[1.15]"
                        >
                            {industriesCopy.heading}
                        </SplitHeading>
                        <PixelBarPrimitive align="left" className="mt-4" widthClass="w-24" />

                        {industriesCopy.intro && (
                            <p
                                className={`mt-4 max-w-2xl text-sm leading-relaxed sm:text-base ${
                                    isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                }`}
                            >
                                {industriesCopy.intro}
                            </p>
                        )}

                        {/* Interactive 9-Tile Grid (plain .industry-tile divs for GSAP safety) */}
                        <div id="industries-grid" className="mt-7 grid gap-3.5 sm:grid-cols-2">
                            {industries.map((industry, idx) => {
                                const isSelected = idx === selectedIdx;
                                const isOddLast =
                                    industries.length % 2 === 1 && idx === industries.length - 1;
                                const IndustryIcon = industry.icon;

                                return (
                                    <div
                                        key={industry.name}
                                        className={`industry-tile ${isOddLast ? 'sm:col-span-2' : ''}`}
                                    >
                                        <button
                                            type="button"
                                            aria-pressed={isSelected}
                                            onClick={() => setSelectedIdx(idx)}
                                            className={`group relative flex h-full w-full items-center justify-between gap-3 overflow-hidden rounded-2xl border p-4 text-left transition-all duration-300 hover:-translate-y-0.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] ${
                                                isSelected
                                                    ? isDark
                                                        ? 'border-emerald-400/60 bg-gradient-to-r from-[#0D2B20] to-[#092018] shadow-lg shadow-emerald-950/40 ring-1 ring-emerald-400/20'
                                                        : 'border-[#50B000]/60 bg-gradient-to-r from-emerald-50/90 to-white shadow-md shadow-emerald-950/8 ring-1 ring-[#50B000]/15'
                                                    : isDark
                                                        ? 'border-emerald-500/20 bg-[#0A1F17] hover:border-emerald-400/45'
                                                        : 'border-emerald-100 bg-[#F8FAF9] hover:border-[#50B000]/45 hover:bg-white hover:shadow-sm'
                                            }`}
                                        >
                                            {/* Animated Top Accent Bar */}
                                            <span
                                                aria-hidden="true"
                                                className={`absolute inset-x-0 top-0 h-[2.5px] origin-left bg-gradient-to-r from-[#50B000] via-emerald-400 to-[#80D000] transition-transform duration-300 ${
                                                    isSelected
                                                        ? 'scale-x-100'
                                                        : 'scale-x-0 group-hover:scale-x-100'
                                                }`}
                                            />

                                            <div className="flex min-w-0 items-center gap-3">
                                                <span
                                                    className={`inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition-all duration-300 group-hover:scale-110 group-hover:rotate-6 ${
                                                        isSelected
                                                            ? 'bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/25'
                                                            : isDark
                                                                ? 'bg-emerald-500/15 text-emerald-400'
                                                                : 'bg-[#50B000]/15 text-[#50B000]'
                                                    }`}
                                                >
                                                    <IndustryIcon size={18} />
                                                </span>
                                                <span className="text-sm font-bold text-[#06281E] dark:text-white">
                                                    {industry.name}
                                                </span>
                                            </div>

                                            {isSelected ? (
                                                <span className="shrink-0 rounded-full bg-[#50B000] px-2.5 py-0.5 text-[10px] font-bold text-white">
                                                    {industriesCopy.selectedTag}
                                                </span>
                                            ) : (
                                                <ArrowRight
                                                    size={14}
                                                    className="shrink-0 text-[#50B000] opacity-40 transition-all duration-200 group-hover:translate-x-0.5 group-hover:opacity-100 dark:text-emerald-400"
                                                />
                                            )}
                                        </button>
                                    </div>
                                );
                            })}
                        </div>

                        {/* Animated Tailored Workflow-Fit Spotlight Strip */}
                        {activeIndustry && activeDetail && (
                            <div
                                className={`mt-5 rounded-2xl border p-5 backdrop-blur-md transition-colors ${
                                    isDark
                                        ? 'border-emerald-500/30 bg-[#0A2219]/90'
                                        : 'border-emerald-200 bg-gradient-to-r from-emerald-50/85 via-white to-emerald-50/50 shadow-sm'
                                }`}
                            >
                                <AnimatePresence mode="wait">
                                    <motion.div
                                        key={activeIndustry.name}
                                        initial={{ opacity: 0, y: 6 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: -6 }}
                                        transition={{ duration: 0.22 }}
                                        className="flex flex-col gap-3 sm:flex-row sm:items-start"
                                    >
                                        <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-sm">
                                            <ActiveIcon size={18} />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.16em] text-[#3A8400] dark:text-emerald-400">
                                                    <Sparkles size={11} />
                                                    {industriesCopy.fitLabel}
                                                </span>
                                                <span className="text-xs font-extrabold text-[#06281E] dark:text-white">
                                                    — {activeIndustry.name}
                                                </span>
                                            </div>
                                            <p
                                                className={`mt-1.5 text-sm leading-relaxed ${
                                                    isDark ? 'text-slate-200' : 'text-[#314A3F]'
                                                }`}
                                            >
                                                {activeDetail.focus}
                                            </p>
                                            {activeDetail.modules && (
                                                <div className="mt-3 flex flex-wrap gap-2">
                                                    {activeDetail.modules.map((mod) => (
                                                        <span
                                                            key={mod}
                                                            className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-bold ${
                                                                isDark
                                                                    ? 'border-emerald-400/30 bg-emerald-500/15 text-emerald-300'
                                                                    : 'border-emerald-200 bg-white text-[#3A8400]'
                                                            }`}
                                                        >
                                                            <CheckCircle2 size={11} className="text-[#50B000]" />
                                                            {mod}
                                                        </span>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    </motion.div>
                                </AnimatePresence>
                            </div>
                        )}
                    </div>

                    {/* Right Column: Flagship Dark-Emerald "Why Track My Survey" Panel */}
                    <div className="why-card-panel lg:col-span-5">
                        <div className="animated-funnel-border rounded-[26px] p-[1.5px] shadow-2xl shadow-emerald-950/20">
                            <Tilt3DCard
                                maxTilt={3.5}
                                scaleOnHover={1.006}
                                glowColor="rgba(128, 208, 0, 0.16)"
                                className="relative overflow-hidden rounded-[24.5px] bg-gradient-to-br from-[#04120D] via-[#08241C] to-[#0D3526] p-7 text-white"
                            >
                                {/* Fine Console Grid & Corner Ambient Glow */}
                                <div
                                    aria-hidden="true"
                                    className="admin-console-grid pointer-events-none absolute inset-0"
                                />
                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute -right-12 -top-12 h-44 w-44 rounded-full bg-[#50B000]/22 blur-3xl"
                                />

                                <div className="relative z-10">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/30 bg-emerald-500/15 px-3 py-1 text-[11px] font-bold uppercase tracking-[0.18em] text-[#80D000]">
                                            <span
                                                aria-hidden="true"
                                                className="h-1.5 w-1.5 rounded-full bg-[#80D000] animate-pulse"
                                            />
                                            {whyCopy.badge}
                                        </span>
                                        {whyCopy.subTag && (
                                            <span className="rounded-full bg-white/10 px-2.5 py-0.5 text-[10px] font-semibold text-emerald-100">
                                                {whyCopy.subTag}
                                            </span>
                                        )}
                                    </div>

                                    <h2 className="mt-4 text-2xl font-extrabold leading-snug text-white sm:text-[1.7rem]">
                                        {whyCopy.heading}
                                    </h2>
                                    <PixelBarPrimitive align="left" className="mt-3" widthClass="w-20" />

                                    <ul className="mt-6 space-y-2">
                                        {whyList.map((reason, idx) => (
                                            <li
                                                key={reason}
                                                className="why-reason-item sr-spec-row flex items-center justify-between gap-3 rounded-xl border border-white/10 bg-white/5 px-3 py-2.5 text-sm font-medium text-slate-100 transition-colors hover:border-emerald-400/35"
                                            >
                                                <span
                                                    aria-hidden="true"
                                                    className="sr-spec-wipe bg-gradient-to-t from-[#50B000]/25 to-emerald-400/5"
                                                />
                                                <span className="relative z-10 flex items-start gap-2.5 min-w-0">
                                                    <CheckCircle2
                                                        size={16}
                                                        className="mt-0.5 shrink-0 text-[#80D000]"
                                                    />
                                                    <span className="leading-snug">{reason}</span>
                                                </span>
                                                <span
                                                    aria-hidden="true"
                                                    className="relative z-10 shrink-0 font-mono text-[10px] font-bold text-emerald-300/60"
                                                >
                                                    {String(idx + 1).padStart(2, '0')}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>

                                    {onOpenDemo && (
                                        <div className="mt-6 pt-2">
                                            <button
                                                type="button"
                                                onClick={onOpenDemo}
                                                className="group sr-cta-sheen flex w-full items-center justify-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-bold text-[#08241C] shadow-lg transition hover:bg-emerald-50"
                                            >
                                                <RollButtonContent>
                                                    <CalendarCheck size={16} />
                                                    <span>{whyCopy.ctaLabel}</span>
                                                    <ArrowRight size={15} />
                                                </RollButtonContent>
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </Tilt3DCard>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}
