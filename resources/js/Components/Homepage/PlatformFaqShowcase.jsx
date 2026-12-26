import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { motion } from 'framer-motion';
import {
    ArrowRight,
    Briefcase,
    Building2,
    CalendarCheck,
    CheckCircle2,
    Compass,
    HelpCircle,
    Mail,
    Users,
    Workflow,
} from 'lucide-react';
import {
    PixelBarPrimitive,
    RollButtonContent,
    SplitHeading,
    Tilt3DCard,
} from '@/Components/PublicMotion';

const QUESTION_ICONS = [HelpCircle, Workflow, Users];
const LINK_ICONS = [Compass, Briefcase, Building2, Mail];

/**
 * Full-width, dense Knowledge & Explore Hub for Homepage Section 6B (#platform-faq).
 * Keeps all 3 GEO direct-answer <article> blocks visibly rendered in the DOM for SEO
 * while replacing bare text links with interactive explore cards.
 */
export default function PlatformFaqShowcase({
    isDark = false,
    copy,
    localizedPath,
    onOpenDemo,
}) {
    const [selectedIdx, setSelectedIdx] = useState(0);
    const items = copy.items || [];
    const links = copy.links || [];

    return (
        <section
            id="platform-faq"
            className={`relative overflow-hidden border-t py-16 lg:py-20 ${
                isDark
                    ? 'border-emerald-500/15 bg-[#04120D]'
                    : 'border-emerald-100 bg-[#F8FAF9]'
            }`}
        >
            {/* Subtle Ambient Emerald Backdrop */}
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden">
                <div className="absolute -top-16 right-1/4 h-72 w-72 rounded-full bg-[#50B000]/10 blur-3xl dark:bg-emerald-500/12" />
                <div className="absolute bottom-0 -left-16 h-64 w-64 rounded-full bg-emerald-400/10 blur-3xl dark:bg-[#50B000]/10" />
            </div>

            <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="grid gap-8 lg:grid-cols-12 lg:items-start">
                    {/* Left Column: Intro, Quick-Jump Rail & Walkthrough Card */}
                    <div className="lg:col-span-4">
                        <span
                            className={`inline-flex items-center gap-2 rounded-full border px-3.5 py-1 text-xs font-bold uppercase tracking-[0.2em] ${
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
                            className="mt-4 text-3xl font-extrabold tracking-tight sm:text-4xl lg:text-[2.2rem] lg:leading-[1.15]"
                        >
                            {copy.heading}
                        </SplitHeading>
                        <PixelBarPrimitive align="left" className="mt-4" widthClass="w-24" />
                        <p
                            className={`mt-3 text-sm leading-relaxed sm:text-base ${
                                isDark ? 'text-slate-300' : 'text-[#4B6358]'
                            }`}
                        >
                            {copy.intro}
                        </p>

                        {/* Interactive Question Jump Selector */}
                        <div className="mt-6 space-y-2">
                            {items.map((item, idx) => {
                                const isActive = idx === selectedIdx;
                                const num = String(idx + 1).padStart(2, '0');
                                return (
                                    <button
                                        key={`rail-${item.q}`}
                                        type="button"
                                        aria-pressed={isActive}
                                        onClick={() => setSelectedIdx(idx)}
                                        className={`relative flex w-full items-center gap-3 overflow-hidden rounded-xl border px-3.5 py-2.5 text-left text-xs font-bold transition-colors sm:text-[13px] ${
                                            isActive
                                                ? 'border-[#50B000]/50 text-white'
                                                : isDark
                                                    ? 'border-emerald-500/20 bg-[#081C15]/80 text-slate-300 hover:border-emerald-400/40 hover:text-white'
                                                    : 'border-emerald-200/80 bg-white text-[#314A3F] hover:border-[#50B000]/45 hover:text-[#06281E]'
                                        }`}
                                    >
                                        {isActive && (
                                            <motion.span
                                                layoutId="faqActiveRailPill"
                                                transition={{ type: 'spring', stiffness: 420, damping: 34 }}
                                                className="absolute inset-0 -z-0 bg-gradient-to-r from-[#50B000] to-emerald-600 shadow-md shadow-emerald-600/20"
                                            />
                                        )}
                                        <span
                                            className={`relative z-10 font-mono text-[11px] font-extrabold ${
                                                isActive
                                                    ? 'text-white/90'
                                                    : 'text-[#50B000] dark:text-emerald-400'
                                            }`}
                                        >
                                            {num}
                                        </span>
                                        <span className="relative z-10 line-clamp-1 flex-1">
                                            {item.topic || item.q}
                                        </span>
                                        <ArrowRight
                                            size={13}
                                            className={`relative z-10 shrink-0 transition-transform ${
                                                isActive ? 'translate-x-0.5 text-white' : 'opacity-45'
                                            }`}
                                        />
                                    </button>
                                );
                            })}
                        </div>

                        {/* Walkthrough Support Mini-Card */}
                        {copy.supportTitle && (
                            <div className="relative mt-6 overflow-hidden rounded-2xl bg-gradient-to-br from-[#04120D] via-[#08241C] to-[#0D3526] p-5 text-white shadow-xl shadow-emerald-950/15">
                                <div
                                    aria-hidden="true"
                                    className="admin-console-grid pointer-events-none absolute inset-0"
                                />
                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute -right-10 -top-10 h-32 w-32 rounded-full bg-[#50B000]/22 blur-2xl"
                                />
                                <div className="relative z-10">
                                    <span className="inline-flex items-center rounded-full border border-emerald-400/30 bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-[#80D000]">
                                        {copy.supportBadge}
                                    </span>
                                    <p className="mt-3 text-base font-extrabold leading-snug text-white">
                                        {copy.supportTitle}
                                    </p>
                                    <p className="mt-1.5 text-xs leading-relaxed text-slate-300">
                                        {copy.supportText}
                                    </p>
                                    {onOpenDemo && (
                                        <button
                                            type="button"
                                            onClick={onOpenDemo}
                                            className="group sr-cta-sheen mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 text-xs font-bold text-[#08241C] transition hover:bg-emerald-50"
                                        >
                                            <RollButtonContent>
                                                <CalendarCheck size={14} />
                                                <span>{copy.supportCta}</span>
                                                <ArrowRight size={13} />
                                            </RollButtonContent>
                                        </button>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Right Column: All 3 Full Direct-Answer <article> Cards (Always Visible for SEO/GEO) */}
                    <div className="space-y-4 lg:col-span-8">
                        {items.map((item, idx) => {
                            const isSelected = idx === selectedIdx;
                            const QuestionIcon = QUESTION_ICONS[idx] || HelpCircle;
                            const num = String(idx + 1).padStart(2, '0');

                            return (
                                <Tilt3DCard
                                    key={item.q}
                                    maxTilt={2.8}
                                    scaleOnHover={1.006}
                                    glowColor={
                                        isDark
                                            ? 'rgba(80, 176, 0, 0.18)'
                                            : 'rgba(80, 176, 0, 0.12)'
                                    }
                                    className={`group relative overflow-hidden rounded-2xl border transition-all duration-300 ${
                                        isSelected
                                            ? isDark
                                                ? 'border-emerald-400/55 bg-gradient-to-br from-[#0C271D] to-[#081C15] shadow-lg shadow-emerald-950/45 ring-1 ring-emerald-400/20'
                                                : 'border-[#50B000]/55 bg-white shadow-lg shadow-emerald-950/8 ring-1 ring-[#50B000]/15'
                                            : isDark
                                                ? 'border-emerald-500/20 bg-[#0A1F17]/90 hover:border-emerald-400/40'
                                                : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/40 hover:shadow-md'
                                    }`}
                                >
                                    {/* Animated Top Accent Bar */}
                                    <span
                                        aria-hidden="true"
                                        className={`absolute inset-x-0 top-0 h-[3px] origin-left transition-transform duration-500 ${
                                            isSelected
                                                ? 'admin-progress-sweep scale-x-100'
                                                : 'scale-x-0 bg-gradient-to-r from-[#50B000] to-emerald-400 group-hover:scale-x-100'
                                        }`}
                                    />

                                    <article
                                        onClick={() => setSelectedIdx(idx)}
                                        className="cursor-pointer p-5 sm:p-6"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div className="flex min-w-0 flex-1 items-center gap-3">
                                                <span
                                                    className={`inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition-transform duration-300 group-hover:scale-105 ${
                                                        isSelected
                                                            ? 'bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/20'
                                                            : isDark
                                                                ? 'bg-emerald-500/15 text-emerald-300'
                                                                : 'bg-[#50B000]/12 text-[#50B000]'
                                                    }`}
                                                >
                                                    <QuestionIcon size={19} />
                                                </span>
                                                <h3 className="text-base font-extrabold leading-snug text-[#06281E] dark:text-white sm:text-lg">
                                                    {item.q}
                                                </h3>
                                            </div>

                                            <div className="flex shrink-0 items-center gap-2">
                                                {item.topic && (
                                                    <span
                                                        className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold ${
                                                            isSelected
                                                                ? 'bg-emerald-500/15 text-[#3A8400] dark:text-emerald-300'
                                                                : isDark
                                                                    ? 'bg-white/5 text-slate-300'
                                                                    : 'bg-[#F2F8F4] text-[#314A3F]'
                                                        }`}
                                                    >
                                                        {item.topic}
                                                    </span>
                                                )}
                                                <span
                                                    aria-hidden="true"
                                                    className="font-mono text-xs font-extrabold opacity-40"
                                                >
                                                    {num}
                                                </span>
                                            </div>
                                        </div>

                                        <p
                                            className={`mt-3.5 text-sm leading-relaxed ${
                                                isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                            }`}
                                        >
                                            {item.a}
                                        </p>

                                        {item.highlights && item.highlights.length > 0 && (
                                            <div className="mt-4 flex flex-wrap gap-2 border-t border-emerald-500/15 pt-3.5">
                                                {item.highlights.map((chip) => (
                                                    <span
                                                        key={chip}
                                                        className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${
                                                            isDark
                                                                ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-200'
                                                                : 'border-emerald-200/80 bg-[#F4FAF6] text-[#3A8400]'
                                                        }`}
                                                    >
                                                        <CheckCircle2
                                                            size={11}
                                                            className="shrink-0 text-[#50B000]"
                                                        />
                                                        <span>{chip}</span>
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    </article>
                                </Tilt3DCard>
                            );
                        })}
                    </div>
                </div>

                {/* Upgraded Full-Width 4-Card Explore Directory */}
                {links.length > 0 && (
                    <div className="mt-10 border-t border-emerald-500/15 pt-8">
                        {copy.exploreLabel && (
                            <p className="mb-4 text-center text-[11px] font-bold uppercase tracking-[0.2em] text-[#3A8400] dark:text-emerald-400 sm:text-left">
                                {copy.exploreLabel}
                            </p>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {links.map((link, idx) => {
                                const LinkIcon = LINK_ICONS[idx] || Compass;
                                return (
                                    <Link
                                        key={link.path}
                                        href={localizedPath(link.path)}
                                        className={`group relative flex flex-col justify-between overflow-hidden rounded-2xl border p-4 transition-all duration-300 hover:-translate-y-0.5 ${
                                            isDark
                                                ? 'border-emerald-500/20 bg-[#0A1F17]/90 hover:border-emerald-400/45 hover:bg-[#0C271D]'
                                                : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/50 hover:shadow-md'
                                        }`}
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="absolute inset-x-0 top-0 h-[2.5px] origin-left scale-x-0 bg-gradient-to-r from-[#50B000] to-emerald-400 transition-transform duration-300 group-hover:scale-x-100"
                                        />
                                        <div className="flex items-start justify-between gap-2">
                                            <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-500/12 text-[#50B000] transition-transform duration-300 group-hover:scale-110 group-hover:rotate-3 dark:bg-emerald-500/15 dark:text-emerald-300">
                                                <LinkIcon size={17} />
                                            </span>
                                            <ArrowRight
                                                size={15}
                                                className="mt-1 shrink-0 text-[#50B000] opacity-55 transition-all duration-200 group-hover:translate-x-1 group-hover:opacity-100 dark:text-emerald-400"
                                            />
                                        </div>
                                        <div className="mt-3">
                                            <p className="text-sm font-extrabold text-[#06281E] dark:text-white">
                                                {link.label}
                                            </p>
                                            {link.desc && (
                                                <p
                                                    className={`mt-1 text-xs leading-relaxed ${
                                                        isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                    }`}
                                                >
                                                    {link.desc}
                                                </p>
                                            )}
                                        </div>
                                    </Link>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}
