import { useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ArrowRight,
    Camera,
    CheckCircle2,
    Compass,
    FileCheck2,
    MapPin,
    Navigation,
    Truck,
} from 'lucide-react';
import PublicBrandMark from '@/Components/PublicBrandMark';
import { ScrambleText, Tilt3DCard } from '@/Components/PublicMotion';

const PIN_POSITIONS = [
    { left: '26%', top: '54%', icon: Compass },
    { left: '62%', top: '34%', icon: MapPin },
    { left: '78%', top: '68%', icon: Truck },
];

const FIELD_ICONS = [MapPin, Camera, Truck];

/**
 * Interactive Field & Office Command Center preview rendered in the Homepage Hero.
 * Displays clearly labelled sample telemetry across Live Map, Field Ops, and CAD & Billing modes.
 */
export default function HeroCommandCenter({ isDark = false, isHindi = false, heroCopy }) {
    const cmd = heroCopy.commandCenter || {};
    const pins = cmd.mapPins || [];
    const fieldItems = cmd.fieldItems || [];
    const cadSteps = cmd.cadSteps || [];

    const [activeTab, setActiveTab] = useState('map');
    const [selectedPinId, setSelectedPinId] = useState(pins[0]?.id || 'corridor');

    const tabs = [
        { id: 'map', label: cmd.tabs?.map || 'Live Map', icon: MapPin },
        { id: 'field', label: cmd.tabs?.field || 'Field Ops', icon: Compass },
        { id: 'cad', label: cmd.tabs?.cad || 'CAD & Billing', icon: FileCheck2 },
    ];

    const activePin = pins.find((p) => p.id === selectedPinId) || pins[0];

    return (
        <div className="relative sm:px-2 lg:px-0">
            {/* Subtle Floating Micro-Badge: Top Right (Desktop only) */}
            {cmd.floatingCheckIn && (
                <div
                    className={`pointer-events-none absolute -right-3 -top-5 z-20 hidden items-center gap-2 rounded-2xl border px-3 py-2 shadow-lg backdrop-blur-md xl:flex ${
                        isDark
                            ? 'border-emerald-400/30 bg-[#0A2219]/90 text-white shadow-black/40'
                            : 'border-emerald-200/90 bg-white/95 text-[#06281E] shadow-emerald-950/10'
                    }`}
                >
                    <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-[#50B000] dark:text-emerald-300">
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

            {/* Subtle Floating Micro-Badge: Bottom Left (Desktop only) */}
            {cmd.floatingCad && (
                <div
                    className={`pointer-events-none absolute -bottom-4 -left-3 z-20 hidden items-center gap-2 rounded-2xl border px-3 py-2 shadow-lg backdrop-blur-md xl:flex ${
                        isDark
                            ? 'border-emerald-400/30 bg-[#0A2219]/90 text-white shadow-black/40'
                            : 'border-emerald-200/90 bg-white/95 text-[#06281E] shadow-emerald-950/10'
                    }`}
                >
                    <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-[#50B000] dark:text-emerald-300">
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
                maxTilt={3.5}
                scaleOnHover={1.006}
                glowColor={isDark ? 'rgba(128, 208, 0, 0.14)' : 'rgba(80, 176, 0, 0.12)'}
                className={`rounded-[28px] border p-4 shadow-2xl backdrop-blur-xl sm:p-5 ${
                    isDark
                        ? 'border-emerald-500/25 bg-[#081C15]/95 shadow-black/55'
                        : 'border-emerald-200/90 bg-white/95 shadow-emerald-950/12'
                }`}
            >
                {/* Window Header */}
                <div
                    className={`flex flex-wrap items-center justify-between gap-2 border-b pb-3.5 ${
                        isDark ? 'border-emerald-500/15' : 'border-emerald-100'
                    }`}
                >
                    <PublicBrandMark isDark={isDark} size="sm" subtitle={heroCopy.cardSubtitle} />
                    <div className="flex items-center gap-2">
                        <span className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-emerald-500/15 px-3 py-1 text-[11px] font-semibold text-[#3A8400] dark:text-emerald-300">
                            <span className="h-2 w-2 rounded-full bg-[#50B000] animate-pulse" />
                            {isHindi ? (
                                heroCopy.syncBadge
                            ) : (
                                <ScrambleText text={heroCopy.syncBadge} trigger="mount" duration={0.95} />
                            )}
                        </span>
                    </div>
                </div>

                {/* Segmented 3-Tab Switcher */}
                <div
                    role="tablist"
                    aria-label={cmd.sampleTag || 'Sample preview modes'}
                    className={`mt-3.5 grid grid-cols-3 gap-1 rounded-2xl border p-1 ${
                        isDark
                            ? 'border-emerald-500/20 bg-[#05140E]'
                            : 'border-emerald-100 bg-[#F2F8F4]'
                    }`}
                >
                    {tabs.map((tab) => {
                        const isActive = activeTab === tab.id;
                        const Icon = tab.icon;
                        return (
                            <button
                                key={tab.id}
                                type="button"
                                role="tab"
                                id={`hero-cmd-tab-${tab.id}`}
                                aria-selected={isActive}
                                aria-controls={`hero-cmd-panel-${tab.id}`}
                                onClick={() => setActiveTab(tab.id)}
                                className={`relative z-10 inline-flex items-center justify-center gap-1.5 rounded-xl px-2.5 py-2 text-[11px] font-bold transition-colors sm:text-xs ${
                                    isActive
                                        ? 'text-white'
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
                                <Icon size={13} className="shrink-0" />
                                <span className="truncate">{tab.label}</span>
                            </button>
                        );
                    })}
                </div>

                {/* Fixed Min-Height Animated Content Area (prevents CLS on tab switch) */}
                <div className="mt-3.5 min-h-[285px]">
                    <AnimatePresence mode="wait">
                        {activeTab === 'map' && (
                            <motion.div
                                key="map"
                                id="hero-cmd-panel-map"
                                role="tabpanel"
                                aria-labelledby="hero-cmd-tab-map"
                                initial={{ opacity: 0, y: 8 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -6 }}
                                transition={{ duration: 0.22, ease: [0.22, 1, 0.36, 1] }}
                                className="flex flex-col gap-3"
                            >
                                {/* Interactive SVG Topographic Map Canvas */}
                                <div
                                    className={`relative h-[182px] overflow-hidden rounded-2xl border ${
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
                                        <path
                                            className="hero-mini-route"
                                            d="M36 168 C 95 140, 108 118, 125 108 C 185 78, 242 92, 298 68 C 334 52, 355 98, 374 136"
                                            stroke="#50B000"
                                            strokeWidth="3"
                                            strokeLinecap="round"
                                        />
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
                                                className="group/pin absolute -translate-x-1/2 -translate-y-1/2 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] rounded-full"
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
                                                                ? 'border-white bg-[#50B000] text-white scale-110 shadow-emerald-600/40'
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

                        {activeTab === 'field' && (
                            <motion.div
                                key="field"
                                id="hero-cmd-panel-field"
                                role="tabpanel"
                                aria-labelledby="hero-cmd-tab-field"
                                initial={{ opacity: 0, y: 8 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -6 }}
                                transition={{ duration: 0.22, ease: [0.22, 1, 0.36, 1] }}
                                className="flex flex-col gap-2.5"
                            >
                                {fieldItems.map((item, idx) => {
                                    const Icon = FIELD_ICONS[idx] || MapPin;
                                    return (
                                        <div
                                            key={item.title}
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
                                                    <span className="shrink-0 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-[#3A8400] dark:text-emerald-300">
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
                                        </div>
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

                        {activeTab === 'cad' && (
                            <motion.div
                                key="cad"
                                id="hero-cmd-panel-cad"
                                role="tabpanel"
                                aria-labelledby="hero-cmd-tab-cad"
                                initial={{ opacity: 0, y: 8 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -6 }}
                                transition={{ duration: 0.22, ease: [0.22, 1, 0.36, 1] }}
                                className="flex flex-col justify-between gap-3"
                            >
                                <div className="space-y-2.5">
                                    {cadSteps.map((step, idx) => {
                                        const isDone = step.state === 'done';
                                        const isActive = step.state === 'active';
                                        return (
                                            <div
                                                key={step.title}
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
                                            </div>
                                        );
                                    })}
                                </div>

                                {/* Workflow Closure Progress Bar */}
                                <div
                                    className={`rounded-2xl border p-3 ${
                                        isDark
                                            ? 'border-emerald-500/20 bg-[#05150F]'
                                            : 'border-emerald-100 bg-[#F8FAF9]'
                                    }`}
                                >
                                    <div className="flex items-center justify-between gap-2 text-[10px] font-bold">
                                        <span
                                            className={isDark ? 'text-slate-300' : 'text-[#314A3F]'}
                                        >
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
                                        <div className="h-full w-2/3 rounded-full bg-gradient-to-r from-[#50B000] to-emerald-400" />
                                    </div>
                                </div>
                            </motion.div>
                        )}
                    </AnimatePresence>
                </div>

                {/* Integrated Footer Strip */}
                <div
                    className={`mt-3.5 rounded-2xl border p-3.5 ${
                        isDark
                            ? 'border-emerald-500/20 bg-emerald-950/40'
                            : 'border-emerald-200 bg-emerald-50/70'
                    }`}
                >
                    <div className="flex items-center justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-[#3A8400] dark:text-emerald-400">
                                {heroCopy.stripTitle}
                            </p>
                            <p
                                className={`mt-0.5 text-xs ${
                                    isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                }`}
                            >
                                {heroCopy.stripText}
                            </p>
                        </div>
                        <a
                            href="#admin-panel"
                            className="group shrink-0 whitespace-nowrap inline-flex items-center gap-1 rounded-xl bg-[#50B000] px-3 py-2 text-xs font-bold text-white transition-colors hover:bg-[#439600]"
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
