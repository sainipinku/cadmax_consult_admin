import { useState } from "react";
import { Link } from "@inertiajs/react";
import { AnimatePresence, motion } from "framer-motion";
import {
    Activity,
    ArrowRight,
    CalendarCheck,
    CheckCircle2,
    ClipboardCheck,
    Compass,
    FileCheck2,
    FolderKanban,
    Fuel,
    Handshake,
    History,
    LayoutDashboard,
    MapPin,
    Navigation,
    PenTool,
    Receipt,
    Shield,
    Truck,
    UserCheck,
    Users,
    Wrench,
} from "lucide-react";
import {
    CountUpMetric,
    PixelBarPrimitive,
    RollButtonContent,
    ScrambleText,
    SplitHeading,
    Tilt3DCard,
} from "@/Components/PublicMotion";
import { useLanguage } from "@/Contexts/LanguageContext";

const PILLAR_ICONS = {
    overview: [LayoutDashboard, Shield, Users, UserCheck, History],
    projects: [FolderKanban, Compass, PenTool, ClipboardCheck],
    field: [MapPin, CalendarCheck, Truck, Fuel, Wrench],
    finance: [Receipt, Handshake, FileCheck2],
    portals: [Shield, Compass, PenTool, Navigation],
};

/**
 * Interactive Admin Control Tower showcase explaining the purpose of the Admin Panel and its live capabilities.
 */
export default function AdminControlShowcase({ onOpenDemo }) {
    const { copy, isHindi } = useLanguage();
    const t = copy.adminShowcase;
    const pillars = t.pillars.map((pillar) => {
        const iconSet = PILLAR_ICONS[pillar.id] || [LayoutDashboard];
        return {
            ...pillar,
            modules: pillar.modules.map((mod, idx) => ({
                ...mod,
                icon: iconSet[idx] || iconSet[0],
            })),
        };
    });
    const [activeTab, setActiveTab] = useState(pillars[0].id);
    const activePillar = pillars.find((p) => p.id === activeTab) || pillars[0];

    return (
        <section
            id="admin-panel"
            className="relative overflow-hidden bg-slate-50 py-20 transition-colors dark:bg-[#061610]"
        >
            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-3xl text-center">
                    <span className="inline-flex items-center gap-2 rounded-full border border-[#50B000]/30 bg-[#50B000]/10 px-4 py-1 text-xs font-bold uppercase tracking-[0.22em] text-[#3D8B00] dark:text-[#80D000]">
                        <Activity size={13} />
                        {t.badge}
                    </span>
                    <SplitHeading
                        as="h2"
                        variant="lines"
                        className="mt-4 text-3xl font-extrabold tracking-tight text-[#08241C] dark:text-white sm:text-4xl"
                    >
                        {t.heading}
                    </SplitHeading>
                    <PixelBarPrimitive className="mt-4" widthClass="w-32" />
                    <p className="mt-4 text-sm leading-6 text-slate-600 dark:text-slate-300 sm:text-base">
                        {t.intro}
                    </p>
                </div>

                {/* Interactive Category Switcher with Framer Motion shared layout pill */}
                <div className="mt-10 flex flex-wrap justify-center gap-2">
                    {pillars.map((pillar) => {
                        const isActive = pillar.id === activePillar.id;
                        return (
                            <motion.button
                                key={pillar.id}
                                type="button"
                                whileTap={{ scale: 0.97 }}
                                onClick={() => setActiveTab(pillar.id)}
                                className={`relative rounded-xl px-4 py-2.5 text-xs font-bold transition-colors sm:text-sm ${
                                    isActive
                                        ? "text-white"
                                        : "border border-slate-200 bg-white text-slate-700 hover:border-[#50B000]/40 hover:text-[#3D8B00] dark:border-emerald-500/20 dark:bg-[#0A1F17] dark:text-slate-300 dark:hover:border-emerald-400/40 dark:hover:text-white"
                                }`}
                            >
                                {isActive && (
                                    <motion.span
                                        layoutId="adminActivePillarPill"
                                        transition={{ type: "spring", stiffness: 380, damping: 30 }}
                                        className="absolute inset-0 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 shadow-lg shadow-[#50B000]/25"
                                    />
                                )}
                                <span className="relative z-10">{pillar.label}</span>
                            </motion.button>
                        );
                    })}
                </div>

                {/* Active Admin Pillar Panel */}
                <div className="mt-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-xl shadow-slate-200/60 dark:border-emerald-500/20 dark:bg-[#0A1F17] dark:shadow-none sm:p-8">
                    <AnimatePresence mode="wait">
                        <motion.div
                            key={activePillar.id}
                            initial={{ opacity: 0, y: 12 }}
                            animate={{ opacity: 1, y: 0 }}
                            exit={{ opacity: 0, y: -10 }}
                            transition={{ duration: 0.26, ease: [0.22, 1, 0.36, 1] }}
                            className="grid gap-8 lg:grid-cols-12 lg:items-start"
                        >
                            {/* Left Purpose & Telemetry Summary Card */}
                            <Tilt3DCard
                                maxTilt={4}
                                scaleOnHover={1.006}
                                glowColor="rgba(128, 208, 0, 0.14)"
                                className="rounded-2xl bg-gradient-to-br from-[#04120D] via-[#08241C] to-[#0D3526] p-6 text-white lg:col-span-5"
                            >
                                <span className="inline-flex items-center rounded-full border border-emerald-400/30 bg-emerald-500/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-[#80D000]">
                                    {activePillar.badge}
                                </span>
                                <h3 className="mt-4 text-xl font-extrabold leading-snug text-white sm:text-2xl">
                                    {activePillar.title}
                                </h3>
                                <p className="mt-3 text-sm leading-6 text-slate-300">
                                    {activePillar.purpose}
                                </p>

                                <div className="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-3 lg:grid-cols-1">
                                    {activePillar.previewStats.map((stat) => (
                                        <div
                                            key={stat.label}
                                            className="sr-spec-row flex items-center justify-between rounded-xl border border-white/10 bg-white/5 px-4 py-3"
                                        >
                                            <span
                                                aria-hidden="true"
                                                className="sr-spec-wipe bg-gradient-to-t from-[#50B000]/20 to-emerald-400/5"
                                            />
                                            <span className="relative z-10 text-xs font-medium text-slate-300">
                                                {stat.label}
                                            </span>
                                            <span aria-hidden="true" className="sr-dotted-leader hidden lg:block text-emerald-300" />
                                            <span className="relative z-10 text-xs font-bold text-[#80D000]">
                                                {isHindi ? (
                                                    stat.value
                                                ) : /^\d/.test(stat.value) ? (
                                                    <CountUpMetric value={stat.value} trigger="mount" duration={0.75} />
                                                ) : (
                                                    <ScrambleText text={stat.value} trigger="mount" duration={0.65} />
                                                )}
                                            </span>
                                        </div>
                                    ))}
                                </div>

                                <div className="mt-6 flex flex-wrap gap-3">
                                    <Link
                                        href={route("login")}
                                        className="group sr-cta-sheen inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-xs font-bold text-[#08241C] transition hover:bg-emerald-50"
                                    >
                                        <RollButtonContent>
                                            <span>{t.signInBtn}</span>
                                            <ArrowRight size={14} />
                                        </RollButtonContent>
                                    </Link>
                                    {onOpenDemo && (
                                        <button
                                            type="button"
                                            onClick={onOpenDemo}
                                            className="inline-flex items-center gap-2 rounded-xl border border-emerald-400/40 bg-emerald-500/15 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-emerald-500/25"
                                        >
                                            {t.demoBtn}
                                        </button>
                                    )}
                                </div>
                            </Tilt3DCard>

                            {/* Right Live Working Modules Grid */}
                            <div className="grid gap-4 sm:grid-cols-2 lg:col-span-7">
                                {activePillar.modules.map((mod, idx) => {
                                    const Icon = mod.icon;
                                    return (
                                        <motion.div
                                            key={mod.name}
                                            initial={{ opacity: 0, y: 14 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            transition={{
                                                duration: 0.28,
                                                delay: idx * 0.05,
                                                ease: [0.22, 1, 0.36, 1],
                                            }}
                                        >
                                            <Tilt3DCard
                                                maxTilt={4.5}
                                                scaleOnHover={1.014}
                                                className="group h-full rounded-2xl border border-slate-200/90 bg-slate-50/70 p-4 transition-colors hover:border-[#50B000]/45 hover:bg-white dark:border-emerald-500/15 dark:bg-[#05150F] dark:hover:border-emerald-400/35"
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <div className="flex items-center gap-2.5">
                                                        <div className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-sm transition-transform duration-300 group-hover:scale-110 group-hover:rotate-3">
                                                            <Icon size={17} />
                                                        </div>
                                                        <h4 className="text-sm font-bold text-[#08241C] dark:text-white">
                                                            {mod.name}
                                                        </h4>
                                                    </div>
                                                    <CheckCircle2
                                                        size={15}
                                                        className="shrink-0 text-[#50B000] dark:text-[#80D000]"
                                                        aria-hidden="true"
                                                    />
                                                </div>
                                                <p className="mt-2.5 text-xs leading-5 text-slate-600 dark:text-slate-300">
                                                    {mod.summary}
                                                </p>
                                            </Tilt3DCard>
                                        </motion.div>
                                    );
                                })}
                            </div>
                        </motion.div>
                    </AnimatePresence>
                </div>

                {/* Crawlable Summary Matrix of All 5 Admin Pillars */}
                <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    {pillars.map((pillar) => (
                        <div
                            key={`summary-${pillar.id}`}
                            className="rounded-2xl border border-slate-200/80 bg-white/80 p-4 dark:border-emerald-500/15 dark:bg-[#0A1F17]/75"
                        >
                            <h3 className="text-xs font-bold uppercase tracking-wider text-[#3D8B00] dark:text-[#80D000]">
                                {pillar.label}
                            </h3>
                            <p className="mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                {pillar.modules.map((m) => m.name).join(' · ')}
                            </p>
                        </div>
                    ))}
                </div>
            </div>
        </section>
    );
}
