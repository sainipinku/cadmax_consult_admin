import { useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ArrowRight,
    Camera,
    CheckCircle2,
    Compass,
    FileCheck2,
    FolderKanban,
    MapPin,
    Navigation,
    Truck,
    Users,
    Wrench,
} from 'lucide-react';
import PublicBrandMark from '@/Components/PublicBrandMark';
import { ScrambleText, Tilt3DCard } from '@/Components/PublicMotion';
import { prefersReducedMotion } from '@/lib/motionConfig';

const STEP_IDS = ['project', 'map', 'field', 'cad'];

const PIN_POSITIONS = [
    { left: '26%', top: '54%', icon: Compass },
    { left: '62%', top: '34%', icon: MapPin },
    { left: '78%', top: '68%', icon: Truck },
];

const PROJECT_ICONS = [Users, Truck, Wrench];
const FIELD_ICONS = [MapPin, Camera, Truck];

/**
 * Interactive 4-Step Field & Office Command Center preview rendered in the Homepage Hero.
 * Syncs with scroll-driven or click-driven hero flow steps:
 *   0: Project Setup  ->  1: Live Map  ->  2: Field Ops & Fleet  ->  3: CAD & Billing
 */
export default function HeroCommandCenter({
    isDark = false,
    isHindi = false,
    heroCopy,
    activeStepIndex,
    onSelectStep,
    isScrollFlowActive = false,
}) {
    const cmd = heroCopy.commandCenter || {};
    const projectSetup = cmd.projectSetup || {};
    const projectAssignments = projectSetup.assignments || [];
    const pins = cmd.mapPins || [];
    const fieldItems = cmd.fieldItems || [];
    const cadSteps = cmd.cadSteps || [];
    const flowMeta = heroCopy.flow || {};
    const flowSteps = flowMeta.steps || [];

    const [internalStepIndex, setInternalStepIndex] = useState(0);
    const [selectedPinId, setSelectedPinId] = useState(pins[0]?.id || 'corridor');

    const isControlled = typeof activeStepIndex === 'number';
    const currentStepIdx = Math.max(
        0,
        Math.min(STEP_IDS.length - 1, isControlled ? activeStepIndex : internalStepIndex)
    );
    const activeTab = STEP_IDS[currentStepIdx] || 'project';
    const currentFlowStep = flowSteps[currentStepIdx];

    const handleTabSelect = (idx) => {
        if (onSelectStep) {
            onSelectStep(idx);
        } else {
            setInternalStepIndex(idx);
        }
    };

    const tabs = [
        { id: 'project', num: '01', label: cmd.tabs?.project || 'Project', icon: FolderKanban },
        { id: 'map', num: '02', label: cmd.tabs?.map || 'Live Map', icon: MapPin },
        { id: 'field', num: '03', label: cmd.tabs?.field || 'Field Ops', icon: Compass },
        { id: 'cad', num: '04', label: cmd.tabs?.cad || 'CAD & Billing', icon: FileCheck2 },
    ];

    const activePin = pins.find((p) => p.id === selectedPinId) || pins[0];
    const isGpsStageActive = currentStepIdx === 1 || currentStepIdx === 2;
    const isCadStageActive = currentStepIdx === 3;

    return (
        <div className="relative sm:px-2 lg:px-0">
            {/* Floating Micro-Badge: Top Right (Desktop only, illuminates on Live Map & Field steps) */}
            {cmd.floatingCheckIn && (
                <div
                    className={`pointer-events-none absolute -right-3 -top-5 z-20 hidden items-center gap-2 rounded-2xl border px-3 py-2 shadow-lg backdrop-blur-md transition-all duration-300 xl:flex ${
                        isGpsStageActive
                            ? isDark
                                ? 'scale-[1.03] border-emerald-400/70 bg-[#0A271D]/95 text-white ring-2 ring-[#50B000]/35 shadow-emerald-950/60'
                                : 'scale-[1.03] border-[#50B000]/70 bg-white text-[#06281E] ring-2 ring-[#50B000]/25 shadow-emerald-900/15'
                            : isDark
                                ? 'border-emerald-400/25 bg-[#0A2219]/90 text-white shadow-black/40'
                                : 'border-emerald-200/90 bg-white/95 text-[#06281E] shadow-emerald-950/10'
                    }`}
                >
                    <span
                        className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-xl transition-colors duration-300 ${
                            isGpsStageActive
                                ? 'bg-[#50B000] text-white'
                                : 'bg-emerald-500/15 text-[#50B000] dark:text-emerald-300'
                        }`}
                    >
                        <CheckCircle2 size={15} />
                    </span>
                    <div className="leading-tight">
                        <p className="text-[9px] font-bold uppercase tracking-[0.16em] text-[#50B000] dark:text-emerald-400">
                            {cmd.floatingCheckIn.label}
                        </p>
                        <p className="whitespace-nowrap text-[11px] font-bold">
                            {cmd.floatingCheckIn.value}
                        </p>
                    </div>
                </div>
            )}

            {/* Floating Micro-Badge: Bottom Left (Desktop only, illuminates on CAD & Closure step) */}
            {cmd.floatingCad && (
                <div
                    className={`pointer-events-none absolute -bottom-4 -left-3 z-20 hidden items-center gap-2 rounded-2xl border px-3 py-2 shadow-lg backdrop-blur-md transition-all duration-300 xl:flex ${
                        isCadStageActive
                            ? isDark
                                ? 'scale-[1.03] border-emerald-400/70 bg-[#0A271D]/95 text-white ring-2 ring-[#50B000]/35 shadow-emerald-950/60'
                                : 'scale-[1.03] border-[#50B000]/70 bg-white text-[#06281E] ring-2 ring-[#50B000]/25 shadow-emerald-900/15'
                            : isDark
                                ? 'border-emerald-400/25 bg-[#0A2219]/90 text-white shadow-black/40'
                                : 'border-emerald-200/90 bg-white/95 text-[#06281E] shadow-emerald-950/10'
                    }`}
                >
                    <span
                        className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-xl transition-colors duration-300 ${
                            isCadStageActive
                                ? 'bg-[#50B000] text-white'
                                : 'bg-emerald-500/15 text-[#50B000] dark:text-emerald-300'
                        }`}
                    >
                        <FileCheck2 size={15} />
                    </span>
                    <div className="leading-tight">
                        <p className="text-[9px] font-bold uppercase tracking-[0.16em] text-[#50B000] dark:text-emerald-400">
                            {cmd.floatingCad.label}
                        </p>
                        <p className="whitespace-nowrap text-[11px] font-bold">
                            {cmd.floatingCad.value}
                        </p>
                    </div>
                </div>
            )}

            <Tilt3DCard
                maxTilt={3.2}
                scaleOnHover={1.005}
                glowColor={isDark ? 'rgba(128, 208, 0, 0.14)' : 'rgba(80, 176, 0, 0.12)'}
                className={`rounded-[28px] border p-4 shadow-2xl backdrop-blur-xl sm:p-5 ${
                    isDark
                        ? 'border-emerald-500/25 bg-[#081C15]/95 shadow-black/55'
                        : 'border-emerald-200/90 bg-white/95 shadow-emerald-950/12'
                }`}
            >
                {/* Window Header */}
                <div
                    className={`flex flex-wrap items-center justify-between gap-2 border-b pb-3 ${
                        isDark ? 'border-emerald-500/15' : 'border-emerald-100'
                    }`}
                >
                    <PublicBrandMark isDark={isDark} size="sm" subtitle={heroCopy.cardSubtitle} />
                    <div className="flex items-center gap-2">
                        <span
                            className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 font-mono text-[10px] font-extrabold uppercase tracking-wider ${
                                isDark
                                    ? 'bg-emerald-500/15 text-emerald-300'
                                    : 'bg-emerald-100/80 text-[#3A8400]'
                            }`}
                        >
                            <span>
                                {flowMeta.stepLabel || 'Step'} {String(currentStepIdx + 1).padStart(2, '0')}/04
                            </span>
                        </span>
                        <span className="hidden items-center gap-1.5 whitespace-nowrap rounded-full bg-emerald-500/15 px-3 py-1 text-[11px] font-semibold text-[#3A8400] dark:text-emerald-300 sm:inline-flex">
                            <span className="h-2 w-2 rounded-full bg-[#50B000] animate-pulse" />
                            {isHindi ? (
                                heroCopy.syncBadge
                            ) : (
                                <ScrambleText text={heroCopy.syncBadge} trigger="mount" duration={0.95} />
                            )}
                        </span>
                    </div>
                </div>

                {/* Segmented 4-Step Flow Switcher */}
                <div
                    role="tablist"
                    aria-label={flowMeta.kicker || cmd.sampleTag || 'Workflow preview stages'}
                    className={`mt-3 grid grid-cols-2 gap-1 rounded-2xl border p-1 sm:grid-cols-4 ${
                        isDark
                            ? 'border-emerald-500/20 bg-[#05140E]'
                            : 'border-emerald-100 bg-[#F2F8F4]'
                    }`}
                >
                    {tabs.map((tab, idx) => {
                        const isActive = currentStepIdx === idx;
                        const isCompleted = idx < currentStepIdx;
                        const Icon = tab.icon;
                        return (
                            <button
                                key={tab.id}
                                type="button"
                                role="tab"
                                id={`hero-cmd-tab-${tab.id}`}
                                aria-selected={isActive}
                                aria-controls={`hero-cmd-panel-${tab.id}`}
                                onClick={() => handleTabSelect(idx)}
                                className={`relative z-10 inline-flex items-center justify-center gap-1.5 rounded-xl px-2 py-2 text-[11px] font-bold transition-colors ${
                                    isActive
                                        ? 'text-white'
                                        : isCompleted
                                            ? isDark
                                                ? 'text-emerald-300 hover:text-emerald-200'
                                                : 'text-[#3A8400] hover:text-[#2F6E00]'
                                            : isDark
                                                ? 'text-slate-300 hover:text-emerald-200'
                                                : 'text-[#314A3F] hover:text-[#3A8400]'
                                }`}
                            >
                                {isActive && (
                                    <motion.span
                                        layoutId="heroCmdActiveTab"
                                        transition={{ type: 'spring', stiffness: 420, damping: 32 }}
                                        className="absolute inset-0 -z-10 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 shadow-md shadow-emerald-600/25"
                                    />
                                )}
                                <span
                                    className={`inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full font-mono text-[9px] font-extrabold ${
                                        isActive
                                            ? 'bg-white/20 text-white'
                                            : isCompleted
                                                ? 'bg-[#50B000] text-white'
                                                : isDark
                                                    ? 'bg-emerald-500/15 text-emerald-300'
                                                    : 'bg-emerald-100 text-[#3A8400]'
                                    }`}
                                >
                                    {isCompleted ? <CheckCircle2 size={10} /> : idx + 1}
                                </span>
                                <Icon size={12} className="hidden shrink-0 xl:inline-block" />
                                <span className="truncate">{tab.label}</span>
                            </button>
                        );
                    })}
                </div>

                {/* Fixed Min-Height Animated Content Area (prevents CLS on step switch) */}
                <div className="mt-3 min-h-[296px]">
                    <AnimatePresence mode="wait">
                        {/* STEP 01: PROJECT SETUP & TEAM ASSIGNMENT */}
                        {activeTab === 'project' && (
                            <motion.div
                                key="project"
                                id="hero-cmd-panel-project"
                                role="tabpanel"
                                aria-labelledby="hero-cmd-tab-project"
                                initial={{ opacity: 0, y: 10 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -8 }}
                                transition={{ duration: 0.24, ease: [0.22, 1, 0.36, 1] }}
                                className="flex flex-col gap-2.5"
                            >
                                {/* Mini Site Blueprint & Budget Banner */}
                                <div
                                    className={`relative overflow-hidden rounded-2xl border p-3.5 ${
                                        isDark
                                            ? 'border-emerald-500/25 bg-[#04130D]'
                                            : 'border-emerald-200/80 bg-[#F2F9F4]'
                                    }`}
                                >
                                    {/* Subtle parcel grid SVG backdrop */}
                                    <svg
                                        viewBox="0 0 420 110"
                                        fill="none"
                                        aria-hidden="true"
                                        preserveAspectRatio="xMidYMid slice"
                                        className="pointer-events-none absolute inset-0 h-full w-full opacity-55"
                                    >
                                        <g
                                            stroke={isDark ? 'rgba(16,185,129,0.14)' : 'rgba(80,176,0,0.14)'}
                                            strokeWidth="1"
                                        >
                                            <path d="M0 30 H420 M0 60 H420 M0 90 H420" />
                                            <path d="M70 0 V110 M140 0 V110 M210 0 V110 M280 0 V110 M350 0 V110" />
                                        </g>
                                        <motion.path
                                            d="M272 20 L372 16 L396 72 L308 94 L264 62 Z"
                                            fill={isDark ? 'rgba(80,176,0,0.12)' : 'rgba(80,176,0,0.10)'}
                                            stroke="#50B000"
                                            strokeWidth="1.6"
                                            strokeDasharray="4 3"
                                            initial={{ pathLength: 0, opacity: 0.3 }}
                                            animate={{ pathLength: 1, opacity: 1 }}
                                            transition={{ duration: 0.9, ease: 'easeOut' }}
                                        />
                                        <motion.circle
                                            cx="326"
                                            cy="54"
                                            r="5"
                                            fill="#50B000"
                                            initial={{ scale: 0 }}
                                            animate={{ scale: 1 }}
                                            transition={{ delay: 0.3, type: 'spring', stiffness: 320, damping: 18 }}
                                        />
                                    </svg>

                                    <div className="relative z-10 flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <span
                                                className={`inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[9px] font-bold uppercase tracking-[0.14em] ${
                                                    isDark
                                                        ? 'border-emerald-400/30 bg-[#061A13]/90 text-emerald-300'
                                                        : 'border-emerald-200 bg-white/95 text-[#3A8400]'
                                                }`}
                                            >
                                                <FolderKanban size={10} />
                                                <span>{projectSetup.dispatchBadge || 'Step 01 • Dispatched'}</span>
                                            </span>
                                            <p className="mt-2 text-sm font-extrabold tracking-tight">
                                                {projectSetup.projectName || 'Highway Corridor — Phase II'}
                                            </p>
                                            <p
                                                className={`mt-0.5 font-mono text-[10px] font-semibold ${
                                                    isDark ? 'text-emerald-300/90' : 'text-[#3A8400]'
                                                }`}
                                            >
                                                {projectSetup.locationTag || 'Sector 14 • Khasra 118–124'}
                                            </p>
                                        </div>

                                        <div
                                            className={`rounded-xl border px-2.5 py-1.5 text-right backdrop-blur-sm ${
                                                isDark
                                                    ? 'border-emerald-400/25 bg-[#071D15]/90'
                                                    : 'border-emerald-200 bg-white/95'
                                            }`}
                                        >
                                            <p className="text-[9px] font-bold uppercase tracking-wider opacity-70">
                                                {projectSetup.budgetLabel || 'Site Scope & Budget'}
                                            </p>
                                            <p className="mt-0.5 text-[11px] font-extrabold text-[#50B000] dark:text-emerald-300">
                                                {projectSetup.budgetValue || 'Approved & Ready'}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                {/* Staggered Dispatch Assignments */}
                                <div className="space-y-2">
                                    {projectAssignments.map((item, idx) => {
                                        const Icon = PROJECT_ICONS[idx] || Users;
                                        return (
                                            <motion.div
                                                key={item.title}
                                                initial={{ opacity: 0, x: -10 }}
                                                animate={{ opacity: 1, x: 0 }}
                                                transition={{
                                                    duration: 0.28,
                                                    delay: 0.08 * idx,
                                                    ease: [0.22, 1, 0.36, 1],
                                                }}
                                                className={`flex items-center gap-3 rounded-2xl border px-3 py-2.5 ${
                                                    isDark
                                                        ? 'border-emerald-500/20 bg-[#05150F]'
                                                        : 'border-emerald-100 bg-[#F8FAF9]'
                                                }`}
                                            >
                                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-[#50B000] dark:text-emerald-300">
                                                    <Icon size={15} />
                                                </span>
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-xs font-bold">{item.title}</p>
                                                    <p
                                                        className={`truncate text-[11px] ${
                                                            isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                        }`}
                                                    >
                                                        {item.meta}
                                                    </p>
                                                </div>
                                                <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-[#3A8400] dark:text-emerald-300">
                                                    <CheckCircle2 size={10} />
                                                    <span>{item.badge}</span>
                                                </span>
                                            </motion.div>
                                        );
                                    })}
                                </div>
                            </motion.div>
                        )}

                        {/* STEP 02: LIVE MAP & GPS ROUTE TRACKING */}
                        {activeTab === 'map' && (
                            <motion.div
                                key="map"
                                id="hero-cmd-panel-map"
                                role="tabpanel"
                                aria-labelledby="hero-cmd-tab-map"
                                initial={{ opacity: 0, y: 10 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -8 }}
                                transition={{ duration: 0.24, ease: [0.22, 1, 0.36, 1] }}
                                className="flex flex-col gap-3"
                            >
                                {/* Interactive SVG Topographic Map Canvas */}
                                <div
                                    className={`relative h-[184px] overflow-hidden rounded-2xl border ${
                                        isDark
                                            ? 'border-emerald-500/25 bg-[#04130D]'
                                            : 'border-emerald-200/80 bg-[#F2F9F4]'
                                    }`}
                                >
                                    <svg
                                        viewBox="0 0 480 200"
                                        fill="none"
                                        aria-hidden="true"
                                        preserveAspectRatio="xMidYMid slice"
                                        className="h-full w-full"
                                    >
                                        {/* Parcel Grid */}
                                        <g
                                            stroke={isDark ? 'rgba(16,185,129,0.12)' : 'rgba(80,176,0,0.13)'}
                                            strokeWidth="1"
                                        >
                                            <path d="M0 40 H480 M0 85 H480 M0 130 H480 M0 175 H480" />
                                            <path d="M60 0 V200 M140 0 V200 M220 0 V200 M300 0 V200 M380 0 V200" />
                                        </g>

                                        {/* Terrain Elevation Contours */}
                                        <path
                                            d="M-10 155 C 70 110, 150 175, 240 120 C 330 65, 400 135, 495 82"
                                            stroke={isDark ? 'rgba(16,185,129,0.22)' : 'rgba(80,176,0,0.20)'}
                                            strokeWidth="1.2"
                                        />
                                        <path
                                            d="M-10 92 C 85 45, 175 110, 270 58 C 350 14, 415 62, 495 30"
                                            stroke={isDark ? 'rgba(52,211,153,0.18)' : 'rgba(16,185,129,0.18)'}
                                            strokeWidth="1"
                                            strokeDasharray="4 4"
                                        />

                                        {/* Highway Corridor Shaded Band */}
                                        <path
                                            d="M36 168 C 110 122, 130 114, 210 98 C 285 82, 300 66, 392 138"
                                            stroke={isDark ? 'rgba(80,176,0,0.16)' : 'rgba(80,176,0,0.14)'}
                                            strokeWidth="18"
                                            strokeLinecap="round"
                                        />

                                        {/* Animated Live Survey Route */}
                                        <motion.path
                                            id="hero-live-corridor-path"
                                            className="hero-mini-route"
                                            d="M36 168 C 95 140, 108 118, 125 108 C 185 78, 242 92, 298 68 C 334 52, 355 98, 374 136"
                                            stroke="#50B000"
                                            strokeWidth="3"
                                            strokeLinecap="round"
                                            initial={{ pathLength: 0 }}
                                            animate={{ pathLength: 1 }}
                                            transition={{ duration: 1.15, ease: [0.22, 1, 0.36, 1] }}
                                        />

                                        {/* Moving GPS Pulse Packet along the Survey Corridor */}
                                        {!prefersReducedMotion() && (
                                            <circle r="4.5" fill="#80D000" stroke="#ffffff" strokeWidth="1.5">
                                                <animateMotion
                                                    dur="3.6s"
                                                    repeatCount="indefinite"
                                                    path="M36 168 C 95 140, 108 118, 125 108 C 185 78, 242 92, 298 68 C 334 52, 355 98, 374 136"
                                                />
                                            </circle>
                                        )}
                                    </svg>

                                    {/* Sample Label Badge */}
                                    <div
                                        className={`pointer-events-none absolute left-2.5 top-2.5 inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[9px] font-bold uppercase tracking-[0.16em] backdrop-blur-md ${
                                            isDark
                                                ? 'border-emerald-400/25 bg-[#061A13]/85 text-emerald-300'
                                                : 'border-emerald-200 bg-white/90 text-[#3A8400]'
                                        }`}
                                    >
                                        <Navigation size={10} className="shrink-0" />
                                        <span>{heroCopy.coordLabel}</span>
                                    </div>

                                    {/* Interactive Map Pins */}
                                    {pins.map((pin, idx) => {
                                        const pos = PIN_POSITIONS[idx] || PIN_POSITIONS[0];
                                        const PinIcon = pos.icon;
                                        const isSelected = activePin?.id === pin.id;
                                        return (
                                            <button
                                                key={pin.id}
                                                type="button"
                                                onClick={() => setSelectedPinId(pin.id)}
                                                style={{ left: pos.left, top: pos.top }}
                                                aria-pressed={isSelected}
                                                aria-label={`${pin.title} — ${pin.status}`}
                                                className="group/pin absolute -translate-x-1/2 -translate-y-1/2 rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000]"
                                            >
                                                <span className="relative flex flex-col items-center">
                                                    {isSelected && (
                                                        <span
                                                            aria-hidden="true"
                                                            className="hero-radar-pulse absolute top-0 h-8 w-8 rounded-full bg-[#50B000]/45"
                                                        />
                                                    )}
                                                    <span
                                                        className={`relative z-10 flex h-8 w-8 items-center justify-center rounded-full border-2 shadow-md transition-transform duration-200 group-hover/pin:scale-110 ${
                                                            isSelected
                                                                ? 'scale-110 border-white bg-[#50B000] text-white shadow-emerald-600/40'
                                                                : isDark
                                                                    ? 'border-emerald-400/50 bg-[#0A2219] text-emerald-300'
                                                                    : 'border-emerald-300 bg-white text-[#3A8400]'
                                                        }`}
                                                    >
                                                        <PinIcon size={14} />
                                                    </span>
                                                    <span
                                                        className={`mt-1 whitespace-nowrap rounded-full px-2 py-0.5 text-[9px] font-bold shadow-sm transition-colors ${
                                                            isSelected
                                                                ? 'bg-[#06281E] text-white dark:bg-emerald-400 dark:text-[#04120D]'
                                                                : isDark
                                                                    ? 'bg-[#0A2219]/90 text-slate-200 ring-1 ring-emerald-500/25'
                                                                    : 'bg-white/95 text-[#06281E] ring-1 ring-emerald-200'
                                                        }`}
                                                    >
                                                        {pin.shortLabel}
                                                    </span>
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>

                                {/* Active Pin Telemetry Dock */}
                                {activePin && (
                                    <div
                                        className={`rounded-2xl border p-3 ${
                                            isDark
                                                ? 'border-emerald-500/20 bg-[#05150F]'
                                                : 'border-emerald-100 bg-[#F8FAF9]'
                                        }`}
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-xs font-extrabold sm:text-[13px]">
                                                    {activePin.title}
                                                </p>
                                                <p
                                                    className={`mt-0.5 text-[11px] font-medium ${
                                                        isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                    }`}
                                                >
                                                    {activePin.role} • {activePin.detail}
                                                </p>
                                            </div>
                                            <span className="shrink-0 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-[#3A8400] dark:text-emerald-300">
                                                {activePin.status}
                                            </span>
                                        </div>
                                        <div className="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-emerald-500/15 pt-2">
                                            <span
                                                className={`font-mono text-[10px] font-semibold ${
                                                    isDark ? 'text-emerald-300' : 'text-[#3A8400]'
                                                }`}
                                            >
                                                {activePin.coords}
                                            </span>
                                            <span
                                                className={`text-[10px] font-medium ${
                                                    isDark ? 'text-slate-400' : 'text-slate-500'
                                                }`}
                                            >
                                                {cmd.mapHint}
                                            </span>
                                        </div>
                                    </div>
                                )}
                            </motion.div>
                        )}

                        {/* STEP 03: FIELD OPS, SITE PHOTOS & FLEET/FUEL LOGS */}
                        {activeTab === 'field' && (
                            <motion.div
                                key="field"
                                id="hero-cmd-panel-field"
                                role="tabpanel"
                                aria-labelledby="hero-cmd-tab-field"
                                initial={{ opacity: 0, y: 10 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -8 }}
                                transition={{ duration: 0.24, ease: [0.22, 1, 0.36, 1] }}
                                className="flex flex-col gap-2.5"
                            >
                                {fieldItems.map((item, idx) => {
                                    const Icon = FIELD_ICONS[idx] || MapPin;
                                    return (
                                        <motion.div
                                            key={item.title}
                                            initial={{ opacity: 0, x: -10 }}
                                            animate={{ opacity: 1, x: 0 }}
                                            transition={{
                                                duration: 0.28,
                                                delay: 0.08 * idx,
                                                ease: [0.22, 1, 0.36, 1],
                                            }}
                                            className={`flex items-start gap-3 rounded-2xl border p-3.5 transition-colors ${
                                                isDark
                                                    ? 'border-emerald-500/20 bg-[#05150F] hover:border-emerald-400/35'
                                                    : 'border-emerald-100 bg-[#F8FAF9] hover:border-[#50B000]/35'
                                            }`}
                                        >
                                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-[#50B000] dark:text-emerald-300">
                                                <Icon size={17} />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <div className="flex items-center justify-between gap-2">
                                                    <p className="truncate text-xs font-bold sm:text-[13px]">
                                                        {item.title}
                                                    </p>
                                                    <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-[#3A8400] dark:text-emerald-300">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-[#50B000] animate-pulse" />
                                                        {item.badge}
                                                    </span>
                                                </div>
                                                <p
                                                    className={`mt-1 text-[11px] leading-relaxed ${
                                                        isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                    }`}
                                                >
                                                    {item.meta}
                                                </p>
                                            </div>
                                        </motion.div>
                                    );
                                })}

                                <div
                                    className={`mt-0.5 flex items-center justify-between rounded-xl px-3 py-2 text-[10px] font-semibold ${
                                        isDark
                                            ? 'bg-emerald-500/10 text-emerald-300'
                                            : 'bg-emerald-50 text-[#3A8400]'
                                    }`}
                                >
                                    <span>{heroCopy.coordLabel}</span>
                                    <span className="uppercase tracking-wider">{cmd.sampleTag}</span>
                                </div>
                            </motion.div>
                        )}

                        {/* STEP 04: CAD REVIEW, ADMIN APPROVAL & PROJECT CLOSURE */}
                        {activeTab === 'cad' && (
                            <motion.div
                                key="cad"
                                id="hero-cmd-panel-cad"
                                role="tabpanel"
                                aria-labelledby="hero-cmd-tab-cad"
                                initial={{ opacity: 0, y: 10 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -8 }}
                                transition={{ duration: 0.24, ease: [0.22, 1, 0.36, 1] }}
                                className="flex flex-col justify-between gap-3"
                            >
                                <div className="space-y-2.5">
                                    {cadSteps.map((step, idx) => {
                                        const isDone = step.state === 'done';
                                        const isActive = step.state === 'active';
                                        return (
                                            <motion.div
                                                key={step.title}
                                                initial={{ opacity: 0, x: -10 }}
                                                animate={{ opacity: 1, x: 0 }}
                                                transition={{
                                                    duration: 0.28,
                                                    delay: 0.09 * idx,
                                                    ease: [0.22, 1, 0.36, 1],
                                                }}
                                                className={`relative flex items-start gap-3 rounded-2xl border p-3 ${
                                                    isActive
                                                        ? isDark
                                                            ? 'border-emerald-400/40 bg-emerald-500/10'
                                                            : 'border-[#50B000]/45 bg-emerald-50/75'
                                                        : isDark
                                                            ? 'border-emerald-500/15 bg-[#05150F]'
                                                            : 'border-emerald-100 bg-[#F8FAF9]'
                                                }`}
                                            >
                                                <span
                                                    className={`mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-extrabold ${
                                                        isDone
                                                            ? 'bg-[#50B000] text-white'
                                                            : isActive
                                                                ? 'border-2 border-[#50B000] bg-emerald-500/15 text-[#3A8400] dark:text-emerald-300'
                                                                : isDark
                                                                    ? 'border border-slate-600 text-slate-400'
                                                                    : 'border border-slate-300 text-slate-500'
                                                    }`}
                                                >
                                                    {isDone ? <CheckCircle2 size={14} /> : idx + 1}
                                                </span>
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <p className="truncate text-xs font-bold sm:text-[13px]">
                                                            {step.title}
                                                        </p>
                                                        {isActive && (
                                                            <span className="h-2 w-2 shrink-0 rounded-full bg-[#50B000] animate-pulse" />
                                                        )}
                                                    </div>
                                                    <p
                                                        className={`mt-0.5 text-[11px] leading-relaxed ${
                                                            isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                        }`}
                                                    >
                                                        {step.meta}
                                                    </p>
                                                </div>
                                            </motion.div>
                                        );
                                    })}
                                </div>

                                {/* Animated Workflow Closure Progress Bar */}
                                <div
                                    className={`rounded-2xl border p-3 ${
                                        isDark
                                            ? 'border-emerald-500/20 bg-[#05150F]'
                                            : 'border-emerald-100 bg-[#F8FAF9]'
                                    }`}
                                >
                                    <div className="flex items-center justify-between gap-2 text-[10px] font-bold">
                                        <span className={isDark ? 'text-slate-300' : 'text-[#314A3F]'}>
                                            {cmd.cadSummary}
                                        </span>
                                        <span className="shrink-0 uppercase tracking-wider text-[#50B000] dark:text-emerald-400">
                                            {cmd.sampleTag}
                                        </span>
                                    </div>
                                    <div
                                        aria-hidden="true"
                                        className="mt-2 h-2 w-full overflow-hidden rounded-full bg-emerald-500/15"
                                    >
                                        <motion.div
                                            initial={{ scaleX: 0 }}
                                            animate={{ scaleX: 0.78 }}
                                            transition={{ duration: 0.85, ease: [0.22, 1, 0.36, 1] }}
                                            className="h-full w-full origin-left rounded-full bg-gradient-to-r from-[#50B000] to-emerald-400"
                                        />
                                    </div>
                                </div>
                            </motion.div>
                        )}
                    </AnimatePresence>
                </div>

                {/* Integrated Footer Strip: Live Active Flow Handoff + Admin Panel Quick View */}
                <div
                    className={`mt-3 rounded-2xl border p-3 ${
                        isDark
                            ? 'border-emerald-500/20 bg-emerald-950/40'
                            : 'border-emerald-200 bg-emerald-50/70'
                    }`}
                >
                    <div className="flex items-center justify-between gap-3">
                        <div className="min-w-0">
                            <p className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-[#3A8400] dark:text-emerald-400">
                                <span>
                                    {currentFlowStep
                                        ? `${flowMeta.stepLabel || 'Step'} ${currentFlowStep.num} • ${currentFlowStep.badge}`
                                        : heroCopy.stripTitle}
                                </span>
                                {isScrollFlowActive && (
                                    <span className="hidden rounded-full bg-[#50B000]/15 px-1.5 py-0.5 text-[9px] font-extrabold lg:inline-block">
                                        SCROLL
                                    </span>
                                )}
                            </p>
                            <p
                                className={`mt-0.5 truncate text-xs font-medium ${
                                    isDark ? 'text-slate-200' : 'text-[#314A3F]'
                                }`}
                            >
                                {currentFlowStep ? currentFlowStep.title : heroCopy.stripText}
                            </p>
                        </div>
                        <a
                            href="#admin-panel"
                            className="group inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-xl bg-[#50B000] px-3 py-2 text-xs font-bold text-white transition-colors hover:bg-[#439600]"
                        >
                            <span>{heroCopy.inspectBtn}</span>
                            <ArrowRight
                                size={13}
                                className="transition-transform duration-200 group-hover:translate-x-0.5"
                            />
                        </a>
                    </div>
                </div>
            </Tilt3DCard>
        </div>
    );
}
