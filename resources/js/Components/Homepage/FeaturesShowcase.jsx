import { useRef, useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ArrowRight,
    CalendarCheck,
    Camera,
    CheckCircle2,
    Compass,
    FileCheck2,
    FolderKanban,
    Fuel,
    Globe,
    Info,
    MapPin,
    Navigation,
    ShieldCheck,
    Sparkles,
    Truck,
    Users,
} from 'lucide-react';
import {
    LivingPhotoStage,
    OpticalDepthFrame,
    PixelBarPrimitive,
    RollButtonContent,
    SplitHeading,
    Tilt3DCard,
} from '@/Components/PublicMotion';

/**
 * Lightweight, strictly qualitative sample UI previews for each of the 9 modules.
 */
function ModuleSpotlightVisual({ number, isDark }) {
    const surface = isDark
        ? 'border-emerald-500/20 bg-[#061812]'
        : 'border-emerald-200/80 bg-white';
    const subtleRow = isDark
        ? 'border-emerald-500/15 bg-[#0A2018]'
        : 'border-emerald-100 bg-[#F4FAF6]';
    const mutedText = isDark ? 'text-slate-300' : 'text-[#4B6358]';

    if (number === '1') {
        const rows = [
            { code: 'PRJ-A', label: 'Highway Corridor', tag: 'Khasra' },
            { code: 'PRJ-B', label: 'Industrial Layout', tag: 'Budget' },
            { code: 'PRJ-C', label: 'Boundary Survey', tag: 'Team' },
        ];
        return (
            <div className="space-y-2.5">
                {rows.map((row) => (
                    <div
                        key={row.code}
                        className={`flex items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5 ${surface}`}
                    >
                        <div className="flex items-center gap-2.5 min-w-0">
                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-500/15 text-[#50B000] dark:text-emerald-300">
                                <FolderKanban size={15} />
                            </span>
                            <div className="min-w-0">
                                <p className="truncate text-xs font-bold">{row.label}</p>
                                <p className={`font-mono text-[10px] ${mutedText}`}>{row.code}</p>
                            </div>
                        </div>
                        <span className="shrink-0 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-[#3A8400] dark:text-emerald-300">
                            {row.tag}
                        </span>
                    </div>
                ))}
            </div>
        );
    }

    if (number === '2') {
        return (
            <div className={`relative h-[168px] overflow-hidden rounded-2xl border ${surface}`}>
                <div
                    aria-hidden="true"
                    className="feature-scan-line pointer-events-none absolute inset-x-0 top-0 h-12 bg-gradient-to-b from-transparent via-[#50B000]/15 to-transparent"
                />
                <svg viewBox="0 0 360 170" fill="none" aria-hidden="true" className="h-full w-full">
                    <g stroke={isDark ? 'rgba(16,185,129,0.14)' : 'rgba(80,176,0,0.14)'} strokeWidth="1">
                        <path d="M0 42 H360 M0 85 H360 M0 128 H360" />
                        <path d="M60 0 V170 M140 0 V170 M220 0 V170 M300 0 V170" />
                    </g>
                    <path
                        d="M-10 132 C 80 86, 170 142, 260 88 C 310 60, 340 76, 370 50"
                        stroke="#50B000"
                        strokeWidth="2"
                        strokeOpacity="0.45"
                    />
                    <path
                        d="M15 44 C 100 18, 195 72, 290 28 C 325 14, 345 26, 370 18"
                        stroke="#10B981"
                        strokeWidth="1.5"
                        strokeDasharray="5 5"
                        strokeOpacity="0.38"
                    />
                </svg>
                {[
                    { left: '24%', top: '58%', label: 'Team A' },
                    { left: '56%', top: '38%', label: 'Team B' },
                    { left: '78%', top: '66%', label: 'Team C' },
                ].map((pin, idx) => (
                    <div
                        key={pin.label}
                        style={{ left: pin.left, top: pin.top }}
                        className="absolute -translate-x-1/2 -translate-y-1/2 flex flex-col items-center"
                    >
                        <span className="relative flex h-7 w-7 items-center justify-center rounded-full bg-[#50B000] text-white shadow-md">
                            {idx === 0 && (
                                <span
                                    aria-hidden="true"
                                    className="hero-radar-pulse absolute inset-0 rounded-full bg-[#50B000]/45"
                                />
                            )}
                            <MapPin size={13} className="relative z-10" />
                        </span>
                        <span className="mt-1 rounded-full bg-[#06281E] px-2 py-0.5 text-[9px] font-bold text-white dark:bg-emerald-400 dark:text-[#04120D]">
                            {pin.label}
                        </span>
                    </div>
                ))}
            </div>
        );
    }

    if (number === '3') {
        return (
            <div className={`rounded-2xl border p-4 ${surface}`}>
                <div className="mb-3 flex flex-wrap gap-1.5">
                    {['Today', 'Yesterday', 'Custom'].map((chip, idx) => (
                        <span
                            key={chip}
                            className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold ${idx === 0
                                ? 'bg-[#50B000] text-white'
                                : isDark
                                    ? 'bg-white/5 text-slate-300'
                                    : 'bg-emerald-50 text-[#3A8400]'
                                }`}
                        >
                            {chip}
                        </span>
                    ))}
                </div>
                <svg viewBox="0 0 320 82" fill="none" aria-hidden="true" className="h-[82px] w-full">
                    <path
                        d="M18 62 C 80 18, 125 70, 178 32 C 228 -2, 260 56, 302 22"
                        stroke={isDark ? 'rgba(16,185,129,0.22)' : 'rgba(80,176,0,0.2)'}
                        strokeWidth="6"
                        strokeLinecap="round"
                    />
                    <path
                        className="feature-route-dash"
                        d="M18 62 C 80 18, 125 70, 178 32 C 228 -2, 260 56, 302 22"
                        stroke="#50B000"
                        strokeWidth="2.5"
                        strokeLinecap="round"
                    />
                    <circle cx="18" cy="62" r="5" fill="#50B000" />
                    <circle cx="178" cy="32" r="5" fill="#10B981" />
                    <circle cx="302" cy="22" r="5.5" fill="#80D000" />
                </svg>
                <div className={`mt-2 flex items-center justify-between text-[10px] font-bold ${mutedText}`}>
                    <span>Start Point</span>
                    <span>Active Site</span>
                    <span>Return Log</span>
                </div>
            </div>
        );
    }

    if (number === '4') {
        const roles = [
            { name: 'Surveyor', scope: 'Field Tasks', icon: Compass },
            { name: 'Driver', scope: 'Trips & Fuel', icon: Truck },
            { name: 'Draftsman', scope: 'CAD Files', icon: FileCheck2 },
            { name: 'Admin', scope: 'Full Control', icon: ShieldCheck },
        ];
        return (
            <div className="grid grid-cols-2 gap-2.5">
                {roles.map((r) => {
                    const Icon = r.icon;
                    return (
                        <div key={r.name} className={`rounded-xl border p-3 ${surface}`}>
                            <div className="flex items-center justify-between">
                                <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/15 text-[#50B000] dark:text-emerald-300">
                                    <Icon size={14} />
                                </span>
                                <span className="h-2 w-2 rounded-full bg-[#50B000]" />
                            </div>
                            <p className="mt-2 text-xs font-extrabold">{r.name}</p>
                            <p className={`text-[10px] ${mutedText}`}>{r.scope}</p>
                        </div>
                    );
                })}
            </div>
        );
    }

    if (number === '5') {
        return (
            <div className="space-y-2.5">
                <div className={`flex items-center justify-between rounded-xl border p-3.5 ${surface}`}>
                    <div className="flex items-center gap-2.5">
                        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-500/15 text-[#50B000] dark:text-emerald-300">
                            <Truck size={17} />
                        </span>
                        <div>
                            <p className="text-xs font-bold">Assigned Survey Vehicle</p>
                            <p className={`text-[10px] ${mutedText}`}>Linked to active driver & site</p>
                        </div>
                    </div>
                    <Navigation size={15} className="text-[#50B000]" />
                </div>
                <div className={`flex items-center justify-between rounded-xl border p-3.5 ${subtleRow}`}>
                    <div className="flex items-center gap-2.5">
                        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-[#50B000] text-white">
                            <Fuel size={16} />
                        </span>
                        <div>
                            <p className="text-xs font-bold">Fuel & Trip Expense Log</p>
                            <p className={`text-[10px] ${mutedText}`}>Quantity, cost & receipt synced</p>
                        </div>
                    </div>
                    <CheckCircle2 size={16} className="text-[#50B000]" />
                </div>
            </div>
        );
    }

    if (number === '6') {
        const days = [
            { day: 'Day 01', text: 'Control points & base setup', pct: 'w-full' },
            { day: 'Day 02', text: 'Field traverse & measurements', pct: 'w-3/4' },
            { day: 'Day 03', text: 'Verification & checklist wrap', pct: 'w-1/2' },
        ];
        return (
            <div className="space-y-2.5">
                {days.map((item) => (
                    <div key={item.day} className={`rounded-xl border p-3 ${surface}`}>
                        <div className="flex items-center justify-between text-xs font-bold">
                            <span className="text-[#3A8400] dark:text-emerald-300">{item.day}</span>
                            <span className={`text-[10px] font-medium ${mutedText}`}>{item.text}</span>
                        </div>
                        <div
                            aria-hidden="true"
                            className="mt-2 h-2 w-full overflow-hidden rounded-full bg-emerald-500/15"
                        >
                            <div
                                className={`h-full rounded-full bg-gradient-to-r from-[#50B000] to-emerald-400 ${item.pct}`}
                            />
                        </div>
                    </div>
                ))}
            </div>
        );
    }

    if (number === '7') {
        return (
            <div className={`rounded-2xl border p-3.5 ${surface}`}>
                <div className="mb-3 flex items-center justify-between text-xs font-bold">
                    <span className="inline-flex items-center gap-1.5">
                        <FolderKanban size={14} className="text-[#50B000]" />
                        Project Site Proof Folder
                    </span>
                    <span className="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] text-[#3A8400] dark:text-emerald-300">
                        Geotagged
                    </span>
                </div>
                <div className="grid grid-cols-3 gap-2">
                    {['North Pin', 'Boundary', 'Station'].map((label) => (
                        <div
                            key={label}
                            className={`flex flex-col items-center justify-center rounded-xl border p-3 text-center ${subtleRow}`}
                        >
                            <Camera size={18} className="text-[#50B000] dark:text-emerald-300" />
                            <span className="mt-1.5 text-[10px] font-bold">{label}</span>
                        </div>
                    ))}
                </div>
            </div>
        );
    }

    if (number === '8') {
        const steps = ['Site Logs Submitted', 'CAD Drawing Reviewed', 'Approved & Billing Ready'];
        return (
            <div className="space-y-2.5">
                {steps.map((label, idx) => (
                    <div
                        key={label}
                        className={`flex items-center gap-3 rounded-xl border px-3.5 py-2.5 ${idx === 1 ? subtleRow : surface
                            }`}
                    >
                        <span
                            className={`flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-extrabold ${idx < 2
                                ? 'bg-[#50B000] text-white'
                                : 'border border-[#50B000] text-[#3A8400] dark:text-emerald-300'
                                }`}
                        >
                            {idx < 2 ? <CheckCircle2 size={13} /> : idx + 1}
                        </span>
                        <span className="text-xs font-bold">{label}</span>
                    </div>
                ))}
            </div>
        );
    }

    // #9 Multi-City Site Control
    return (
        <div className={`relative h-[168px] overflow-hidden rounded-2xl border p-3 ${surface}`}>
            <svg viewBox="0 0 360 150" fill="none" aria-hidden="true" className="h-full w-full">
                <g stroke="#50B000" strokeOpacity="0.45" strokeWidth="1.8" className="feature-route-dash">
                    <path d="M180 76 L72 40" />
                    <path d="M180 76 L288 38" />
                    <path d="M180 76 L86 118" />
                    <path d="M180 76 L282 114" />
                </g>
                <circle cx="180" cy="76" r="18" fill="#50B000" fillOpacity="0.16" />
                <circle cx="180" cy="76" r="9" fill="#50B000" />
                {[
                    { cx: 72, cy: 40 },
                    { cx: 288, cy: 38 },
                    { cx: 86, cy: 118 },
                    { cx: 282, cy: 114 },
                ].map((pt, idx) => (
                    <g key={idx}>
                        <circle cx={pt.cx} cy={pt.cy} r="6" fill="#10B981" />
                        <circle cx={pt.cx} cy={pt.cy} r="11" stroke="#10B981" strokeOpacity="0.35" />
                    </g>
                ))}
            </svg>
            <div className="pointer-events-none absolute inset-x-0 bottom-2.5 flex justify-center">
                <span className="inline-flex items-center gap-1.5 rounded-full bg-[#06281E] px-3 py-1 text-[10px] font-bold text-white dark:bg-emerald-400 dark:text-[#04120D]">
                    <Globe size={11} />
                    One Central Dashboard
                </span>
            </div>
        </div>
    );
}

/**
 * Interactive Module Suite showcase for Homepage Section 3 (#features).
 * Preserves #features-grid and plain outer .feature-card-item wrappers so
 * Homepage.jsx's GSAP ScrollTrigger entrance animations run cleanly.
 */
export default function FeaturesShowcase({
    isDark = false,
    features = [],
    copy,
    onOpenDemo,
}) {
    const spotlightRef = useRef(null);
    const [activeSuite, setActiveSuite] = useState('all');
    const [selectedNumber, setSelectedNumber] = useState(features[0]?.number || '1');

    const suites = [
        { id: 'all', label: copy.suites?.all || 'All 9 Modules' },
        { id: 'projects', label: copy.suites?.projects || 'Projects & Control' },
        { id: 'maps', label: copy.suites?.maps || 'Maps & Site Proof' },
        { id: 'ops', label: copy.suites?.ops || 'Teams, Fleet & Logs' },
    ];

    const filteredFeatures =
        activeSuite === 'all'
            ? features
            : features.filter((item) => item.category === activeSuite);

    const activeFeature =
        filteredFeatures.find((item) => item.number === selectedNumber) ||
        filteredFeatures[0] ||
        features[0];

    const handleSuiteChange = (suiteId) => {
        setActiveSuite(suiteId);
        const nextList =
            suiteId === 'all'
                ? features
                : features.filter((item) => item.category === suiteId);
        if (nextList.length > 0 && !nextList.some((item) => item.number === selectedNumber)) {
            setSelectedNumber(nextList[0].number);
        }
    };

    const handleSelectModule = (num, scrollToSpotlight = false) => {
        setSelectedNumber(num);
        if (scrollToSpotlight && spotlightRef.current) {
            spotlightRef.current.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    };

    const ActiveIcon = activeFeature?.icon || FolderKanban;

    return (
        <section
            id="features"
            className={`relative overflow-hidden border-t py-20 lg:py-24 ${isDark
                ? 'border-emerald-500/15 bg-[#04120D]'
                : 'border-emerald-100 bg-[#F8FAF9]'
                }`}
        >
            {/* Subtle Ambient Emerald Backdrop */}
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden">
                <div className="absolute -top-20 right-1/4 h-80 w-80 rounded-full bg-[#50B000]/10 blur-3xl dark:bg-emerald-500/12" />
                <div className="absolute bottom-10 -left-20 h-72 w-72 rounded-full bg-emerald-400/10 blur-3xl dark:bg-[#50B000]/10" />
            </div>

            <div className="relative mx-auto max-w-[1400px] px-4 sm:px-6 lg:px-8">
                {/* Header */}
                <div className="mx-auto max-w-3xl text-center">
                    <span
                        className={`inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-bold uppercase tracking-[0.2em] ${isDark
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
                    <PixelBarPrimitive className="mt-4" widthClass="w-32" />
                    {copy.intro && (
                        <p
                            className={`mt-4 text-base leading-relaxed ${isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                }`}
                        >
                            {copy.intro}
                        </p>
                    )}
                </div>

                {/* Suite Filter Pills */}
                <div className="mt-8 flex flex-wrap justify-center gap-1.5">
                    <div
                        role="group"
                        aria-label={copy.badge}
                        className={`inline-flex flex-wrap justify-center gap-1 rounded-2xl border p-1 ${isDark
                            ? 'border-emerald-500/20 bg-[#081C15]'
                            : 'border-emerald-200/80 bg-white shadow-sm'
                            }`}
                    >
                        {suites.map((suite) => {
                            const isActive = activeSuite === suite.id;
                            return (
                                <button
                                    key={suite.id}
                                    type="button"
                                    aria-pressed={isActive}
                                    onClick={() => handleSuiteChange(suite.id)}
                                    className={`relative z-10 whitespace-nowrap rounded-xl px-4 py-2 text-xs font-bold transition-colors sm:text-sm ${isActive
                                        ? 'text-white'
                                        : isDark
                                            ? 'text-slate-300 hover:text-emerald-200'
                                            : 'text-[#314A3F] hover:text-[#3A8400]'
                                        }`}
                                >
                                    {isActive && (
                                        <motion.span
                                            layoutId="featureSuitePill"
                                            transition={{ type: 'spring', stiffness: 420, damping: 32 }}
                                            className="absolute inset-0 -z-10 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 shadow-md shadow-emerald-600/25"
                                        />
                                    )}
                                    {suite.label}
                                </button>
                            );
                        })}
                    </div>
                </div>

                {/* Low-Key Living Field Equipment Cinemagraph Band (Breaks Card Repetition) */}
                {activeFeature && (
                    <div className="mt-8">
                        <OpticalDepthFrame
                            tone="lowkey"
                            badge={`FIELD TELEMETRY CINEMAGRAPH · MODULE 0${activeFeature.number}`}
                            coordinates="GNSS RTK · TOPOGRAPHIC SYNC"
                            caption={activeFeature.title}
                            scaleLabel={activeFeature.tag || 'LIVE FIELD LINK'}
                        >
                            <div className="grid items-stretch lg:grid-cols-12">
                                <div className="relative min-h-[260px] lg:col-span-7 lg:min-h-[330px]">
                                    <LivingPhotoStage
                                        src="/images/cinematic/field-team-living.jpg"
                                        depthSrc="/images/cinematic/field-team-living-depth.jpg"
                                        alt="Low-key twilight survey field scene showing a GNSS RTK rover pole beside a rugged topographic contour tablet"
                                        preset="field-rover"
                                        intensity={0.78}
                                        className="h-full w-full"
                                    >
                                        <div className="flex h-full flex-col justify-between bg-gradient-to-r from-[#030B08]/25 via-transparent to-[#030B08]/65 p-5">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/35 bg-[#04120D]/80 px-3 py-1 font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-300 backdrop-blur-md">
                                                    <span className="h-1.5 w-1.5 rounded-full bg-[#80D000] animate-pulse" />
                                                    RTK LOCK · PLOTAGRAPH DEPTH
                                                </span>
                                                <span className="rounded-full border border-white/15 bg-[#04120D]/75 px-3 py-1 font-mono text-[10px] font-semibold text-slate-200 backdrop-blur-md tabular-nums">
                                                    0{activeFeature.number} / 09
                                                </span>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="rounded-lg border border-emerald-400/30 bg-[#04120D]/80 px-2.5 py-1 font-mono text-[10px] font-semibold text-emerald-200 backdrop-blur-md">
                                                    GPS ATTENDANCE VERIFIED
                                                </span>
                                                <span className="rounded-lg border border-white/15 bg-[#04120D]/75 px-2.5 py-1 font-mono text-[10px] font-semibold text-slate-200 backdrop-blur-md">
                                                    CONTOUR TABLET SYNC
                                                </span>
                                            </div>
                                        </div>
                                    </LivingPhotoStage>
                                </div>

                                <div className="flex flex-col justify-between border-t border-emerald-500/15 bg-[#04110C]/95 p-6 lg:col-span-5 lg:border-l lg:border-t-0 sm:p-7">
                                    <div>
                                        <span className="font-mono text-[11px] font-bold uppercase tracking-[0.16em] text-[#80D000]">
                                            {copy.spotlightLabel} · 0{activeFeature.number}
                                        </span>
                                        <h3 className="mt-2.5 text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                                            {activeFeature.title}
                                        </h3>
                                        <ul className="mt-4 space-y-2.5 text-sm text-slate-300">
                                            {activeFeature.bullets.slice(0, 3).map((bullet) => (
                                                <li key={bullet} className="flex items-start gap-2.5">
                                                    <CheckCircle2
                                                        size={15}
                                                        className="mt-0.5 shrink-0 text-[#80D000]"
                                                    />
                                                    <span>{bullet}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>

                                    <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-4">
                                        {onOpenDemo && (
                                            <button
                                                type="button"
                                                onClick={onOpenDemo}
                                                className="group sr-cta-sheen inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-4 py-2.5 text-xs font-bold text-white shadow-lg shadow-emerald-900/40 transition hover:from-[#439600] hover:to-emerald-500"
                                            >
                                                <RollButtonContent>
                                                    <CalendarCheck size={14} />
                                                    <span>{copy.demoCta || 'Book a Free Demo'}</span>
                                                </RollButtonContent>
                                            </button>
                                        )}
                                        <span className="font-mono text-[10px] uppercase tracking-[0.14em] text-emerald-300/75">
                                            {activeFeature.tag}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </OpticalDepthFrame>
                    </div>
                )}

                {/* Interactive Animated Module Spotlight Stage */}
                {activeFeature && (
                    <div
                        ref={spotlightRef}
                        className={`mt-8 rounded-3xl border p-5 shadow-xl backdrop-blur-md sm:p-6 ${isDark
                            ? 'border-emerald-500/25 bg-[#081C15]/90 shadow-black/40'
                            : 'border-emerald-200/90 bg-white/95 shadow-emerald-950/8'
                            }`}
                    >
                        {/* Top Selector Bar: Quick Module Pills */}
                        <div
                            className={`flex flex-wrap items-center justify-between gap-3 border-b pb-4 ${isDark ? 'border-emerald-500/15' : 'border-emerald-100'
                                }`}
                        >
                            <span className="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-[0.16em] text-[#3A8400] dark:text-emerald-400">
                                <Sparkles size={13} />
                                {copy.spotlightLabel}
                            </span>

                            <div className="flex flex-wrap items-center gap-1.5">
                                {filteredFeatures.map((item) => {
                                    const isSelected = activeFeature.number === item.number;
                                    return (
                                        <button
                                            key={item.number}
                                            type="button"
                                            aria-pressed={isSelected}
                                            onClick={() => handleSelectModule(item.number, false)}
                                            className={`h-7 min-w-[2rem] rounded-lg px-2 font-mono text-[11px] font-bold transition-all ${isSelected
                                                ? 'bg-[#50B000] text-white shadow-sm'
                                                : isDark
                                                    ? 'bg-white/5 text-slate-300 hover:bg-emerald-500/20 hover:text-emerald-200'
                                                    : 'bg-emerald-50 text-[#3A8400] hover:bg-emerald-100'
                                                }`}
                                        >
                                            0{item.number}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <AnimatePresence mode="wait">
                            <motion.div
                                key={activeFeature.number}
                                initial={{ opacity: 0, y: 10 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -8 }}
                                transition={{ duration: 0.24, ease: [0.22, 1, 0.36, 1] }}
                                className="mt-5 grid items-center gap-6 lg:grid-cols-12"
                            >
                                {/* Left Details */}
                                <div className="lg:col-span-6">
                                    <div className="flex flex-wrap items-center gap-2.5">
                                        <span className="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/20">
                                            <ActiveIcon size={19} />
                                        </span>
                                        <span
                                            className={`rounded-full px-3 py-1 text-xs font-bold ${isDark
                                                ? 'bg-emerald-500/15 text-emerald-300'
                                                : 'bg-emerald-50 text-[#3A8400]'
                                                }`}
                                        >
                                            {copy.modulePrefix} 0{activeFeature.number}
                                        </span>
                                        {activeFeature.tag && (
                                            <span
                                                className={`rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${isDark
                                                    ? 'border-emerald-500/25 text-slate-300'
                                                    : 'border-emerald-200 text-[#314A3F]'
                                                    }`}
                                            >
                                                {activeFeature.tag}
                                            </span>
                                        )}
                                    </div>

                                    <h3 className="mt-4 text-xl font-extrabold tracking-tight sm:text-2xl">
                                        {activeFeature.number}. {activeFeature.title}
                                    </h3>
                                    <p
                                        className={`mt-1.5 text-sm font-medium ${isDark ? 'text-emerald-300' : 'text-[#3A8400]'
                                            }`}
                                    >
                                        {activeFeature.subtitle}
                                    </p>

                                    <ul className="mt-4 space-y-2 text-sm">
                                        {activeFeature.bullets.slice(0, 3).map((bullet) => (
                                            <li
                                                key={bullet}
                                                className={`flex items-start gap-2.5 ${isDark ? 'text-slate-200' : 'text-[#314A3F]'
                                                    }`}
                                            >
                                                <CheckCircle2
                                                    size={15}
                                                    className="mt-0.5 shrink-0 text-[#50B000] dark:text-emerald-400"
                                                />
                                                <span>{bullet}</span>
                                            </li>
                                        ))}
                                    </ul>

                                    <div className="mt-5">
                                        <button
                                            type="button"
                                            onClick={onOpenDemo}
                                            className="group sr-cta-sheen inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-5 py-2.5 text-xs font-bold text-white shadow-md shadow-emerald-600/20 transition-all hover:from-[#439600] hover:to-emerald-500 sm:text-sm"
                                        >
                                            <RollButtonContent>
                                                <CalendarCheck size={15} />
                                                <span>{copy.demoCta}</span>
                                            </RollButtonContent>
                                        </button>
                                    </div>
                                </div>

                                {/* Right Animated Visual Preview */}
                                <div className="lg:col-span-6">
                                    <ModuleSpotlightVisual
                                        number={activeFeature.number}
                                        isDark={isDark}
                                    />
                                </div>
                            </motion.div>
                        </AnimatePresence>
                    </div>
                )}

                {/* 9-Module Interactive Grid (plain .feature-card-item outer divs for GSAP safety) */}
                <div
                    id="features-grid"
                    className="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3"
                >
                    {filteredFeatures.map((feature) => {
                        const isSelected = activeFeature?.number === feature.number;
                        const isLiveGps = feature.number === '2' || feature.number === '3';
                        const FeatureIcon = feature.icon;

                        return (
                            <div key={feature.number} className="feature-card-item h-full">
                                <Tilt3DCard
                                    maxTilt={4}
                                    scaleOnHover={1.014}
                                    glowColor={
                                        isDark
                                            ? 'rgba(80, 176, 0, 0.2)'
                                            : 'rgba(80, 176, 0, 0.14)'
                                    }
                                    className={`group relative flex h-full flex-col overflow-hidden rounded-2xl border transition-all duration-300 ${isSelected
                                        ? isDark
                                            ? 'border-emerald-400/55 bg-gradient-to-br from-[#0C271D] to-[#081A13] shadow-lg shadow-emerald-950/50'
                                            : 'border-[#50B000]/60 bg-white shadow-lg shadow-emerald-950/10 ring-1 ring-[#50B000]/20'
                                        : isDark
                                            ? 'border-emerald-500/20 bg-[#0A1F17]/90 hover:border-emerald-400/45'
                                            : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/45 hover:shadow-md'
                                        }`}
                                >
                                    {/* Animated Top Accent Bar */}
                                    <span
                                        aria-hidden="true"
                                        className={`absolute inset-x-0 top-0 h-[3px] origin-left bg-gradient-to-r from-[#50B000] via-emerald-400 to-[#80D000] transition-transform duration-500 ${isSelected
                                            ? 'scale-x-100'
                                            : 'scale-x-0 group-hover:scale-x-100'
                                            }`}
                                    />

                                    {/* Fixed Non-Overlapping Bottom-Right Watermark */}
                                    <span
                                        aria-hidden="true"
                                        className="sr-outline-num pointer-events-none select-none absolute bottom-1 right-4 text-6xl font-black leading-none tracking-tighter opacity-45"
                                    >
                                        0{feature.number}
                                    </span>

                                    <article className="relative z-10 flex h-full flex-col p-6">
                                        {/* Header Row */}
                                        <div className="flex items-center justify-between gap-3">
                                            <div className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/20 transition-transform duration-300 group-hover:scale-110 group-hover:rotate-3">
                                                <FeatureIcon size={21} />
                                            </div>
                                            <div className="flex items-center gap-1.5">
                                                {isLiveGps && (
                                                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-bold text-[#3A8400] dark:text-emerald-300">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-[#50B000] animate-ping" />
                                                        {copy.liveTag}
                                                    </span>
                                                )}
                                                <span
                                                    className={`whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold ${isSelected
                                                        ? 'bg-[#50B000] text-white'
                                                        : isDark
                                                            ? 'bg-emerald-500/15 text-emerald-300'
                                                            : 'bg-emerald-50 text-[#3A8400]'
                                                        }`}
                                                >
                                                    {copy.modulePrefix} 0{feature.number}
                                                </span>
                                            </div>
                                        </div>

                                        <h3 className="mt-5 text-lg font-bold leading-snug">
                                            {feature.number}. {feature.title}
                                        </h3>
                                        <p
                                            className={`mt-1.5 text-sm font-medium ${isDark ? 'text-emerald-300' : 'text-[#3A8400]'
                                                }`}
                                        >
                                            {feature.subtitle}
                                        </p>

                                        <ul className="mt-4 flex-1 space-y-2 text-sm">
                                            {feature.bullets.map((bullet) => (
                                                <li
                                                    key={bullet}
                                                    className={`flex items-start gap-2.5 ${isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                        }`}
                                                >
                                                    <CheckCircle2
                                                        size={15}
                                                        className="mt-0.5 shrink-0 text-[#50B000] transition-transform duration-200 group-hover:scale-110 dark:text-emerald-400"
                                                    />
                                                    <span>{bullet}</span>
                                                </li>
                                            ))}
                                        </ul>

                                        {feature.note && (
                                            <div
                                                className={`mt-4 flex items-start gap-2 rounded-xl border p-3 text-xs leading-relaxed ${isDark
                                                    ? 'border-amber-500/25 bg-amber-500/10 text-amber-200'
                                                    : 'border-amber-200/80 bg-amber-50/90 text-amber-900'
                                                    }`}
                                            >
                                                <Info size={14} className="mt-0.5 shrink-0 text-amber-500" />
                                                <span>{feature.note}</span>
                                            </div>
                                        )}

                                        {/* Card Interactive Footer */}
                                        <div
                                            className={`mt-5 flex items-center justify-between gap-2 border-t pt-3.5 ${isDark ? 'border-emerald-500/15' : 'border-emerald-100'
                                                }`}
                                        >
                                            {feature.tag && (
                                                <span
                                                    className={`rounded-full border px-2.5 py-0.5 text-[10px] font-bold ${isDark
                                                        ? 'border-emerald-500/25 bg-white/5 text-slate-300'
                                                        : 'border-emerald-200/80 bg-[#F4FAF6] text-[#314A3F]'
                                                        }`}
                                                >
                                                    {feature.tag}
                                                </span>
                                            )}

                                            <button
                                                type="button"
                                                aria-pressed={isSelected}
                                                onClick={() => handleSelectModule(feature.number, true)}
                                                className="inline-flex items-center gap-1 whitespace-nowrap text-xs font-bold text-[#3A8400] transition-colors hover:text-[#50B000] dark:text-emerald-300 dark:hover:text-emerald-200"
                                            >
                                                <span>
                                                    {isSelected ? copy.activeBadge : copy.inspectHint}
                                                </span>
                                                <ArrowRight
                                                    size={13}
                                                    className="transition-transform duration-200 group-hover:translate-x-0.5"
                                                />
                                            </button>
                                        </div>
                                    </article>
                                </Tilt3DCard>
                            </div>
                        );
                    })}
                </div>
            </div>
        </section>
    );
}
