import { useRef, useState } from "react";
import { Link } from "@inertiajs/react";
import { AnimatePresence, motion } from "framer-motion";
import {
    Activity,
    ArrowRight,
    CalendarCheck,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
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

const PILLAR_TAB_ICONS = {
    overview: LayoutDashboard,
    projects: FolderKanban,
    field: MapPin,
    finance: Receipt,
    portals: Shield,
};

/**
 * Compact qualitative micro-telemetry strip tailored to each Admin Pillar.
 * Avoids invented statistics while adding visual depth inside the Control Desk.
 */
function PillarTelemetryStrip({ pillarId }) {
    if (pillarId === "field") {
        return (
            <div className="mt-5 rounded-xl border border-white/10 bg-black/20 p-3">
                <svg viewBox="0 0 280 42" fill="none" aria-hidden="true" className="h-9 w-full">
                    <path
                        d="M8 31 C 62 8, 108 38, 162 16 C 204 2, 236 28, 272 12"
                        stroke="rgba(128,208,0,0.22)"
                        strokeWidth="5"
                        strokeLinecap="round"
                    />
                    <path
                        className="feature-route-dash"
                        d="M8 31 C 62 8, 108 38, 162 16 C 204 2, 236 28, 272 12"
                        stroke="#80D000"
                        strokeWidth="2.2"
                        strokeLinecap="round"
                    />
                    <circle cx="8" cy="31" r="4" fill="#50B000" />
                    <circle cx="162" cy="16" r="4" fill="#34D399" />
                    <circle cx="272" cy="12" r="4.5" fill="#80D000" />
                </svg>
            </div>
        );
    }

    if (pillarId === "portals") {
        return (
            <div
                aria-hidden="true"
                className="mt-5 flex items-center justify-between gap-1.5 rounded-xl border border-white/10 bg-black/20 px-3.5 py-2.5"
            >
                {Array.from({ length: 7 }).map((_, i) => (
                    <span
                        key={i}
                        className="flex h-6 flex-1 items-center justify-center rounded-md border border-emerald-400/30 bg-emerald-500/15"
                    >
                        <span className="h-1.5 w-1.5 rounded-full bg-[#80D000]" />
                    </span>
                ))}
            </div>
        );
    }

    const barCount = pillarId === "finance" ? 3 : pillarId === "projects" ? 4 : 5;
    return (
        <div
            aria-hidden="true"
            className="mt-5 flex items-center gap-1.5 rounded-xl border border-white/10 bg-black/20 p-2.5"
        >
            {Array.from({ length: barCount }).map((_, idx) => (
                <span key={idx} className="h-2 flex-1 overflow-hidden rounded-full bg-white/10">
                    <span
                        className={`block h-full rounded-full ${
                            idx <= Math.floor(barCount / 2)
                                ? "admin-progress-sweep"
                                : "bg-emerald-400/35"
                        }`}
                    />
                </span>
            ))}
        </div>
    );
}

/**
 * Interactive SaaS Admin Control Console showcase explaining the Admin Panel and its live modules.
 */
export default function AdminControlShowcase({ onOpenDemo }) {
    const { copy, isHindi } = useLanguage();
    const t = copy.adminShowcase;
    const consoleRef = useRef(null);

    const pillars = t.pillars.map((pillar) => {
        const iconSet = PILLAR_ICONS[pillar.id] || [LayoutDashboard];
        return {
            ...pillar,
            tabIcon: PILLAR_TAB_ICONS[pillar.id] || LayoutDashboard,
            modules: pillar.modules.map((mod, idx) => ({
                ...mod,
                icon: iconSet[idx] || iconSet[0],
            })),
        };
    });

    const [activeTab, setActiveTab] = useState(pillars[0].id);
    const [selectedModuleName, setSelectedModuleName] = useState(null);

    const activeIdx = Math.max(0, pillars.findIndex((p) => p.id === activeTab));
    const activePillar = pillars[activeIdx] || pillars[0];

    const switchPillar = (nextId, scrollToConsole = false) => {
        setActiveTab(nextId);
        setSelectedModuleName(null);
        if (scrollToConsole && consoleRef.current) {
            consoleRef.current.scrollIntoView({ behavior: "smooth", block: "center" });
        }
    };

    const handleStep = (delta) => {
        const nextIndex = (activeIdx + delta + pillars.length) % pillars.length;
        switchPillar(pillars[nextIndex].id, false);
    };

    return (
        <section
            id="admin-panel"
            className="relative overflow-hidden border-t border-emerald-100 bg-slate-50 py-20 transition-colors dark:border-emerald-500/15 dark:bg-[#061610] lg:py-24"
        >
            {/* Subtle Ambient Emerald Orbs */}
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden">
                <div className="absolute -top-24 left-1/3 h-80 w-80 -translate-x-1/2 rounded-full bg-[#50B000]/10 blur-3xl dark:bg-emerald-500/12" />
                <div className="absolute -bottom-24 right-1/4 h-72 w-72 rounded-full bg-emerald-400/10 blur-3xl dark:bg-[#50B000]/10" />
            </div>

            <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                {/* Header */}
                <div className="mx-auto max-w-3xl text-center">
                    <span className="inline-flex items-center gap-2 rounded-full border border-[#50B000]/30 bg-[#50B000]/10 px-4 py-1.5 text-xs font-bold uppercase tracking-[0.22em] text-[#3D8B00] dark:text-[#80D000]">
                        <Activity size={13} />
                        {t.badge}
                    </span>
                    <SplitHeading
                        as="h2"
                        variant="lines"
                        className="mt-4 text-3xl font-extrabold tracking-tight text-[#08241C] dark:text-white sm:text-4xl lg:text-[2.65rem] lg:leading-[1.12]"
                    >
                        {t.heading}
                    </SplitHeading>
                    <PixelBarPrimitive className="mt-4" widthClass="w-32" />
                    <p className="mt-4 text-sm leading-relaxed text-slate-600 dark:text-slate-300 sm:text-base">
                        {t.intro}
                    </p>
                </div>

                {/* Unified Segmented Pillar Tab Bar */}
                <div className="mt-9 flex justify-center">
                    <div
                        role="tablist"
                        aria-label={t.badge}
                        className="inline-flex flex-wrap justify-center gap-1 rounded-2xl border border-slate-200/90 bg-white/90 p-1.5 shadow-sm backdrop-blur-md dark:border-emerald-500/20 dark:bg-[#0A1F17]/90"
                    >
                        {pillars.map((pillar) => {
                            const isActive = pillar.id === activePillar.id;
                            const TabIcon = pillar.tabIcon;
                            return (
                                <motion.button
                                    key={pillar.id}
                                    type="button"
                                    role="tab"
                                    aria-selected={isActive}
                                    whileTap={{ scale: 0.97 }}
                                    onClick={() => switchPillar(pillar.id, false)}
                                    className={`relative z-10 inline-flex items-center gap-1.5 whitespace-nowrap rounded-xl px-3.5 py-2 text-xs font-bold transition-colors sm:px-4 sm:py-2.5 sm:text-sm ${
                                        isActive
                                            ? "text-white"
                                            : "text-slate-700 hover:text-[#3D8B00] dark:text-slate-300 dark:hover:text-white"
                                    }`}
                                >
                                    {isActive && (
                                        <motion.span
                                            layoutId="adminActivePillarPill"
                                            transition={{ type: "spring", stiffness: 400, damping: 32 }}
                                            className="absolute inset-0 -z-10 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 shadow-lg shadow-[#50B000]/25"
                                        />
                                    )}
                                    <TabIcon size={14} className="shrink-0" />
                                    <span>{pillar.label}</span>
                                    <span
                                        className={`ml-0.5 rounded-full px-1.5 py-0.5 text-[10px] font-bold ${
                                            isActive
                                                ? "bg-white/20 text-white"
                                                : "bg-emerald-500/10 text-[#3D8B00] dark:text-emerald-300"
                                        }`}
                                    >
                                        {pillar.modules.length}
                                    </span>
                                </motion.button>
                            );
                        })}
                    </div>
                </div>

                {/* Authentic Admin Console Window Shell */}
                <div
                    ref={consoleRef}
                    className="mt-8 overflow-hidden rounded-[28px] border border-slate-200/90 bg-white shadow-2xl shadow-slate-300/45 dark:border-emerald-500/25 dark:bg-[#0A1F17] dark:shadow-black/50"
                >
                    {/* Window Chrome Top Bar */}
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 bg-slate-50/90 px-4 py-3 dark:border-emerald-500/15 dark:bg-[#061812] sm:px-6">
                        <div className="flex items-center gap-3 min-w-0">
                            <span aria-hidden="true" className="hidden items-center gap-1.5 sm:flex">
                                <span className="h-2.5 w-2.5 rounded-full bg-rose-400/80" />
                                <span className="h-2.5 w-2.5 rounded-full bg-amber-400/80" />
                                <span className="h-2.5 w-2.5 rounded-full bg-[#50B000]" />
                            </span>
                            <span className="inline-flex items-center gap-1.5 truncate rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-mono text-[11px] font-semibold text-slate-600 dark:border-emerald-500/20 dark:bg-[#0A2018] dark:text-emerald-200">
                                <span className="opacity-55">admin /</span>
                                <span className="text-[#3D8B00] dark:text-[#80D000]">{activePillar.id}</span>
                            </span>
                        </div>

                        <div className="flex items-center gap-2 sm:gap-3">
                            <span className="hidden items-center gap-1.5 rounded-full bg-emerald-500/12 px-3 py-1 text-[11px] font-bold text-[#3D8B00] dark:text-emerald-300 md:inline-flex">
                                <span className="h-1.5 w-1.5 rounded-full bg-[#50B000] animate-pulse" />
                                {t.consoleStatus}
                            </span>

                            <span className="rounded-full border border-emerald-200/80 bg-emerald-50 px-2.5 py-1 font-mono text-[10px] font-bold text-[#3D8B00] dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300">
                                {activePillar.modules.length} {t.modulesSuffix}
                            </span>

                            <div className="flex items-center gap-1">
                                <button
                                    type="button"
                                    onClick={() => handleStep(-1)}
                                    aria-label="Previous admin section"
                                    className="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-[#50B000]/50 hover:text-[#3D8B00] dark:border-emerald-500/20 dark:bg-[#0A2018] dark:text-slate-300 dark:hover:text-emerald-300"
                                >
                                    <ChevronLeft size={16} />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleStep(1)}
                                    aria-label="Next admin section"
                                    className="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-[#50B000]/50 hover:text-[#3D8B00] dark:border-emerald-500/20 dark:bg-[#0A2018] dark:text-slate-300 dark:hover:text-emerald-300"
                                >
                                    <ChevronRight size={16} />
                                </button>
                            </div>
                        </div>
                    </div>

                    {/* Console Body */}
                    <div className="p-5 sm:p-7 lg:p-8">
                        <AnimatePresence mode="wait">
                            <motion.div
                                key={activePillar.id}
                                initial={{ opacity: 0, y: 12 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -10 }}
                                transition={{ duration: 0.26, ease: [0.22, 1, 0.36, 1] }}
                                className="grid gap-6 lg:grid-cols-12 lg:items-stretch lg:gap-7"
                            >
                                {/* Left Purpose & Telemetry Summary Card */}
                                <Tilt3DCard
                                    maxTilt={3.5}
                                    scaleOnHover={1.006}
                                    glowColor="rgba(128, 208, 0, 0.16)"
                                    className="relative flex flex-col justify-between overflow-hidden rounded-2xl bg-gradient-to-br from-[#04120D] via-[#08241C] to-[#0D3526] p-6 text-white lg:col-span-5"
                                >
                                    {/* Subtle Fine Grid & Glow Backdrop */}
                                    <div
                                        aria-hidden="true"
                                        className="admin-console-grid pointer-events-none absolute inset-0"
                                    />
                                    <div
                                        aria-hidden="true"
                                        className="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-[#50B000]/20 blur-2xl"
                                    />

                                    <div className="relative z-10">
                                        <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/30 bg-emerald-500/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-[#80D000]">
                                            <span className="h-1.5 w-1.5 rounded-full bg-[#80D000] animate-pulse" />
                                            {activePillar.badge}
                                        </span>
                                        <h3 className="mt-4 text-xl font-extrabold leading-snug text-white sm:text-2xl">
                                            {activePillar.title}
                                        </h3>
                                        <p className="mt-3 text-sm leading-6 text-slate-300">
                                            {activePillar.purpose}
                                        </p>

                                        <PillarTelemetryStrip pillarId={activePillar.id} />

                                        <div className="mt-5 grid grid-cols-1 gap-2.5 sm:grid-cols-3 lg:grid-cols-1">
                                            {activePillar.previewStats.map((stat) => (
                                                <div
                                                    key={stat.label}
                                                    className="sr-spec-row flex items-center justify-between rounded-xl border border-white/10 bg-white/5 px-4 py-2.5"
                                                >
                                                    <span
                                                        aria-hidden="true"
                                                        className="sr-spec-wipe bg-gradient-to-t from-[#50B000]/20 to-emerald-400/5"
                                                    />
                                                    <span className="relative z-10 text-xs font-medium text-slate-300">
                                                        {stat.label}
                                                    </span>
                                                    <span
                                                        aria-hidden="true"
                                                        className="sr-dotted-leader hidden text-emerald-300 lg:block"
                                                    />
                                                    <span className="relative z-10 text-xs font-bold text-[#80D000]">
                                                        {isHindi ? (
                                                            stat.value
                                                        ) : /^\d/.test(stat.value) ? (
                                                            <CountUpMetric
                                                                value={stat.value}
                                                                trigger="mount"
                                                                duration={0.75}
                                                            />
                                                        ) : (
                                                            <ScrambleText
                                                                text={stat.value}
                                                                trigger="mount"
                                                                duration={0.65}
                                                            />
                                                        )}
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="relative z-10 mt-6 flex flex-wrap gap-3">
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

                                {/* Right Balanced Live Working Modules Grid */}
                                <div className="grid gap-4 sm:grid-cols-2 lg:col-span-7">
                                    {activePillar.modules.map((mod, idx) => {
                                        const Icon = mod.icon;
                                        const isOddLast =
                                            activePillar.modules.length % 2 === 1 &&
                                            idx === activePillar.modules.length - 1;
                                        const isHighlighted = selectedModuleName === mod.name;
                                        const modNum = String(idx + 1).padStart(2, "0");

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
                                                className={isOddLast ? "sm:col-span-2" : ""}
                                            >
                                                <Tilt3DCard
                                                    maxTilt={4}
                                                    scaleOnHover={1.012}
                                                    glowColor="rgba(80, 176, 0, 0.14)"
                                                    className={`group relative h-full overflow-hidden rounded-2xl border transition-all duration-300 ${
                                                        isHighlighted
                                                            ? "border-[#50B000]/65 bg-emerald-50/70 shadow-md shadow-emerald-950/8 dark:border-emerald-400/60 dark:bg-[#0D291E]"
                                                            : "border-slate-200/90 bg-slate-50/75 hover:border-[#50B000]/45 hover:bg-white hover:shadow-md dark:border-emerald-500/15 dark:bg-[#05150F] dark:hover:border-emerald-400/35"
                                                    }`}
                                                >
                                                    {/* Animated Top Accent Bar */}
                                                    <span
                                                        aria-hidden="true"
                                                        className={`absolute inset-x-0 top-0 h-[3px] origin-left bg-gradient-to-r from-[#50B000] via-emerald-400 to-[#80D000] transition-transform duration-500 ${
                                                            isHighlighted
                                                                ? "scale-x-100"
                                                                : "scale-x-0 group-hover:scale-x-100"
                                                        }`}
                                                    />

                                                    <button
                                                        type="button"
                                                        aria-pressed={isHighlighted}
                                                        onClick={() =>
                                                            setSelectedModuleName((prev) =>
                                                                prev === mod.name ? null : mod.name
                                                            )
                                                        }
                                                        className={`flex h-full w-full text-left p-5 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] focus-visible:ring-inset rounded-2xl ${
                                                            isOddLast
                                                                ? "flex-col sm:flex-row sm:items-center sm:gap-5"
                                                                : "flex-col"
                                                        }`}
                                                    >
                                                        <div
                                                            className={`flex items-center justify-between gap-2 ${
                                                                isOddLast ? "sm:shrink-0" : ""
                                                            }`}
                                                        >
                                                            <div className="flex items-center gap-3">
                                                                <div className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-sm shadow-emerald-600/20 transition-transform duration-300 group-hover:scale-110 group-hover:rotate-3">
                                                                    <Icon size={18} />
                                                                </div>
                                                                {!isOddLast && (
                                                                    <h4 className="text-sm font-bold text-[#08241C] dark:text-white">
                                                                        {mod.name}
                                                                    </h4>
                                                                )}
                                                            </div>

                                                            {!isOddLast && (
                                                                <div className="flex items-center gap-1.5 shrink-0">
                                                                    <span className="font-mono text-[10px] font-bold opacity-45">
                                                                        {modNum}
                                                                    </span>
                                                                    <CheckCircle2
                                                                        size={15}
                                                                        className="text-[#50B000] dark:text-[#80D000]"
                                                                        aria-hidden="true"
                                                                    />
                                                                </div>
                                                            )}
                                                        </div>

                                                        <div className={isOddLast ? "mt-3 flex-1 sm:mt-0" : "mt-2.5 flex-1"}>
                                                            {isOddLast && (
                                                                <div className="flex items-center justify-between gap-2">
                                                                    <h4 className="text-sm font-bold text-[#08241C] dark:text-white">
                                                                        {mod.name}
                                                                    </h4>
                                                                    <div className="flex items-center gap-1.5 shrink-0">
                                                                        <span className="font-mono text-[10px] font-bold opacity-45">
                                                                            {modNum}
                                                                        </span>
                                                                        <CheckCircle2
                                                                            size={15}
                                                                            className="text-[#50B000] dark:text-[#80D000]"
                                                                            aria-hidden="true"
                                                                        />
                                                                    </div>
                                                                </div>
                                                            )}
                                                            <p
                                                                className={`text-xs leading-relaxed text-slate-600 dark:text-slate-300 ${
                                                                    isOddLast ? "mt-1" : ""
                                                                }`}
                                                            >
                                                                {mod.summary}
                                                            </p>
                                                        </div>
                                                    </button>
                                                </Tilt3DCard>
                                            </motion.div>
                                        );
                                    })}
                                </div>
                            </motion.div>
                        </AnimatePresence>
                    </div>
                </div>

                {/* Interactive Synchronized 5-Pillar Summary Matrix (SEO-crawlable) */}
                <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    {pillars.map((pillar) => {
                        const isActive = pillar.id === activePillar.id;
                        const TabIcon = pillar.tabIcon;
                        return (
                            <button
                                key={`summary-${pillar.id}`}
                                type="button"
                                aria-pressed={isActive}
                                onClick={() => switchPillar(pillar.id, true)}
                                className={`group relative flex h-full flex-col overflow-hidden rounded-2xl border p-4 text-left transition-all duration-300 hover:-translate-y-0.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] ${
                                    isActive
                                        ? "border-[#50B000]/60 bg-white shadow-lg shadow-emerald-950/8 ring-1 ring-[#50B000]/20 dark:border-emerald-400/55 dark:bg-[#0B261C]"
                                        : "border-slate-200/80 bg-white/80 hover:border-[#50B000]/45 hover:bg-white hover:shadow-md dark:border-emerald-500/15 dark:bg-[#0A1F17]/75 dark:hover:border-emerald-400/40"
                                }`}
                            >
                                {isActive && (
                                    <span
                                        aria-hidden="true"
                                        className="admin-progress-sweep absolute inset-x-0 top-0 h-[3px]"
                                    />
                                )}
                                <div className="flex items-center justify-between gap-2">
                                    <span
                                        className={`inline-flex h-8 w-8 items-center justify-center rounded-lg transition-colors ${
                                            isActive
                                                ? "bg-[#50B000] text-white"
                                                : "bg-emerald-500/12 text-[#3D8B00] group-hover:bg-[#50B000]/20 dark:text-emerald-300"
                                        }`}
                                    >
                                        <TabIcon size={15} />
                                    </span>
                                    {isActive ? (
                                        <span className="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-bold text-[#3D8B00] dark:text-emerald-300">
                                            {t.activeTag}
                                        </span>
                                    ) : (
                                        <ArrowRight
                                            size={13}
                                            className="text-[#50B000] opacity-40 transition-all duration-200 group-hover:translate-x-0.5 group-hover:opacity-100"
                                        />
                                    )}
                                </div>

                                <h3 className="mt-3 text-xs font-bold uppercase tracking-wider text-[#3D8B00] dark:text-[#80D000]">
                                    {pillar.label}
                                </h3>
                                <p className="mt-1.5 flex-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                    {pillar.modules.map((m) => m.name).join(" · ")}
                                </p>
                            </button>
                        );
                    })}
                </div>
            </div>
        </section>
    );
}
