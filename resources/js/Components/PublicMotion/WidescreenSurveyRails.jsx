import { useEffect, useMemo, useRef, useState } from 'react';
import { prefersReducedMotion } from '@/lib/motionConfig';

const ROUTE_WAYPOINTS = {
    home: [
        { id: 'top-hero', code: '01', label: 'HERO' },
        { id: 'problem', code: '02', label: 'GAPS' },
        { id: 'features', code: '03', label: 'MODULES' },
        { id: 'admin-panel', code: '04', label: 'ADMIN' },
        { id: 'workflow', code: '05', label: 'FLOW' },
        { id: 'industries', code: '06', label: 'SECTORS' },
        { id: 'platform-faq', code: '07', label: 'FAQ' },
        { id: 'final-cta', code: '08', label: 'DEMO' },
    ],
    about: [
        { id: 'about-hero', code: '01', label: 'MISSION' },
        { id: 'about-pillars', code: '02', label: 'PILLARS' },
        { id: 'about-platform', code: '03', label: 'SYSTEM' },
        { id: 'about-answers', code: '04', label: 'ANSWERS' },
    ],
    contact: [
        { id: 'contact-hero', code: '01', label: 'DESK' },
        { id: 'contact-channels', code: '02', label: 'CHANNELS' },
        { id: 'contact-form', code: '03', label: 'REQUEST' },
    ],
    companies: [
        { id: 'companies-hero', code: '01', label: 'NETWORK' },
        { id: 'companies-directory', code: '02', label: 'FIRMS' },
    ],
    jobs: [
        { id: 'jobs-hero', code: '01', label: 'RADAR' },
        { id: 'jobs-filters', code: '02', label: 'FILTER' },
        { id: 'jobs-grid-container', code: '03', label: 'ROLES' },
    ],
    legal: [
        { id: 'legal-hero', code: '01', label: 'DOC' },
        { id: 'legal-body', code: '02', label: 'CLAUSES' },
    ],
};

function resolveRouteKey(path = '/') {
    const clean = (path || '/').toLowerCase().replace(/^\/hi(\/|$)/, '/');
    if (clean.startsWith('/about')) return 'about';
    if (clean.startsWith('/contact')) return 'contact';
    if (clean.startsWith('/companies')) return 'companies';
    if (clean.startsWith('/jobs')) return 'jobs';
    if (
        clean.startsWith('/privacy') ||
        clean.startsWith('/terms') ||
        clean.startsWith('/refund') ||
        clean.startsWith('/legal') ||
        clean.startsWith('/cookie')
    ) {
        return 'legal';
    }
    return 'home';
}

function formatChainage(ratio) {
    const meters = Math.round(Math.max(0, Math.min(1, ratio)) * 4850);
    const km = Math.floor(meters / 1000);
    const rem = String(meters % 1000).padStart(3, '0');
    return `CH ${km}+${rem}`;
}

/**
 * Architectural widescreen survey margin rails (active on viewports >= 1380px).
 * Eliminates empty outer gutters on 1440px–2560px+ monitors by framing the viewport
 * with low-key edge falloff, live scroll-synced station chainage, clickable section
 * waypoints, elevation tick rulers, and cursor-reactive WGS84 coordinate telemetry.
 */
export default function WidescreenSurveyRails({ isDark = false, currentPath = '/' }) {
    const routeKey = useMemo(() => resolveRouteKey(currentPath), [currentPath]);
    const waypoints = ROUTE_WAYPOINTS[routeKey] || ROUTE_WAYPOINTS.home;

    const [activeId, setActiveId] = useState(waypoints[0]?.id || 'top-hero');
    const chainageRef = useRef(null);
    const percentRef = useRef(null);
    const plumbRef = useRef(null);
    const leftLaserRef = useRef(null);
    const coordNRef = useRef(null);
    const coordERef = useRef(null);

    useEffect(() => {
        setActiveId(waypoints[0]?.id || '');
    }, [routeKey, waypoints]);

    useEffect(() => {
        if (typeof window === 'undefined') return undefined;

        let scrollRaf = null;
        let pointerRaf = null;
        let lastCoords = { n: 28.6139, e: 77.209 };

        const syncScroll = () => {
            scrollRaf = null;
            const top = window.scrollY || document.documentElement.scrollTop || 0;
            const maxScroll = Math.max(
                1,
                document.documentElement.scrollHeight - window.innerHeight
            );
            const ratio = Math.min(1, Math.max(0, top / maxScroll));

            if (chainageRef.current) {
                chainageRef.current.textContent = formatChainage(ratio);
            }
            if (percentRef.current) {
                percentRef.current.textContent = `${String(Math.round(ratio * 100)).padStart(2, '0')}%`;
            }
            if (plumbRef.current) {
                plumbRef.current.style.transform = `translateY(${(ratio * 220).toFixed(1)}px)`;
            }
            if (leftLaserRef.current) {
                leftLaserRef.current.style.transform = `scaleY(${Math.max(0.04, ratio).toFixed(3)})`;
            }

            // Detect active waypoint section cleanly
            let nextActive = waypoints[0]?.id || '';
            const probeY = window.innerHeight * 0.34;
            for (let i = 0; i < waypoints.length; i += 1) {
                const el = document.getElementById(waypoints[i].id);
                if (!el) continue;
                const rect = el.getBoundingClientRect();
                if (rect.top <= probeY) {
                    nextActive = waypoints[i].id;
                }
            }
            setActiveId((prev) => (prev === nextActive ? prev : nextActive));
        };

        const onScroll = () => {
            if (scrollRaf === null) {
                scrollRaf = window.requestAnimationFrame(syncScroll);
            }
        };

        const onPointerMove = (event) => {
            if (prefersReducedMotion()) return;
            const nx = event.clientX / Math.max(window.innerWidth, 1) - 0.5;
            const ny = 0.5 - event.clientY / Math.max(window.innerHeight, 1);
            lastCoords = {
                n: 28.6139 + ny * 0.042,
                e: 77.209 + nx * 0.056,
            };
            if (pointerRaf === null) {
                pointerRaf = window.requestAnimationFrame(() => {
                    pointerRaf = null;
                    if (coordNRef.current) {
                        coordNRef.current.textContent = `N ${lastCoords.n.toFixed(4)}°`;
                    }
                    if (coordERef.current) {
                        coordERef.current.textContent = `E ${lastCoords.e.toFixed(4)}°`;
                    }
                });
            }
        };

        syncScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', onScroll, { passive: true });
        window.addEventListener('pointermove', onPointerMove, { passive: true });

        return () => {
            if (scrollRaf !== null) window.cancelAnimationFrame(scrollRaf);
            if (pointerRaf !== null) window.cancelAnimationFrame(pointerRaf);
            window.removeEventListener('scroll', onScroll);
            window.removeEventListener('resize', onScroll);
            window.removeEventListener('pointermove', onPointerMove);
        };
    }, [waypoints]);

    const jumpToSection = (id) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.scrollIntoView({
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
            block: 'start',
        });
    };

    const tickMarks = useMemo(() => Array.from({ length: 25 }, (_, i) => i), []);

    return (
        <div
            aria-hidden="false"
            className="pointer-events-none fixed inset-0 z-30 hidden min-[1620px]:block"
        >
            {/* Sculpted Low-Key Outer Edge Framing (Removes Flat White/Dead Gutter Void) */}
            <div
                aria-hidden="true"
                className={`absolute inset-0 transition-opacity duration-500 ${
                    isDark ? 'lowkey-edge-vignette-dark' : 'lowkey-edge-vignette-light'
                }`}
            />

            {/* Architectural Left & Right Hairline Framing Axes */}
            <div
                aria-hidden="true"
                className={`absolute bottom-0 left-[54px] top-[76px] w-px 2xl:left-[88px] ${
                    isDark
                        ? 'bg-gradient-to-b from-emerald-400/20 via-emerald-500/12 to-emerald-400/20'
                        : 'bg-gradient-to-b from-[#06281E]/15 via-[#06281E]/10 to-[#06281E]/15'
                }`}
            />
            <div
                aria-hidden="true"
                className={`absolute bottom-0 right-[54px] top-[76px] w-px 2xl:right-[88px] ${
                    isDark
                        ? 'bg-gradient-to-b from-emerald-400/20 via-emerald-500/12 to-emerald-400/20'
                        : 'bg-gradient-to-b from-[#06281E]/15 via-[#06281E]/10 to-[#06281E]/15'
                }`}
            />

            {/* ============================================================== */}
            {/* LEFT SURVEY DATUM & WAYPOINT RAIL                              */}
            {/* ============================================================== */}
            <aside
                aria-label="Page survey station navigation"
                className="pointer-events-none fixed bottom-24 left-3 top-[92px] flex w-[84px] flex-col justify-between 2xl:left-5 2xl:w-[116px]"
            >
                {/* Top Datum Plate */}
                <div
                    className={`rounded-xl border px-2.5 py-2 backdrop-blur-md transition-colors ${
                        isDark
                            ? 'border-emerald-500/20 bg-[#04120D]/80 text-emerald-200/90'
                            : 'border-[#06281E]/12 bg-white/80 text-[#06281E] shadow-sm'
                    }`}
                >
                    <div className="flex items-center gap-1.5 font-mono text-[9px] font-bold uppercase tracking-[0.14em] text-[#50B000] dark:text-emerald-400">
                        <span className="h-1.5 w-1.5 rounded-full bg-[#50B000] shadow-[0_0_6px_#50B000]" />
                        DATUM
                    </div>
                    <div
                        ref={chainageRef}
                        className="mt-1 font-mono text-[11px] font-extrabold tracking-tight tabular-nums"
                    >
                        CH 0+000
                    </div>
                    <div className="mt-0.5 hidden font-mono text-[9px] opacity-60 2xl:block">
                        WGS84 · SURVEY
                    </div>
                </div>

                {/* Middle Interactive Section Waypoints + Vertical Laser Track */}
                <div className="pointer-events-auto relative my-auto py-3">
                    {/* Continuous Vertical Laser Progress Track */}
                    <div
                        aria-hidden="true"
                        className={`absolute bottom-4 left-[11px] top-4 w-[2px] rounded-full ${
                            isDark ? 'bg-emerald-500/15' : 'bg-[#06281E]/10'
                        }`}
                    >
                        <div
                            ref={leftLaserRef}
                            style={{ transform: 'scaleY(0.08)' }}
                            className="h-full w-full origin-top rounded-full bg-gradient-to-b from-[#50B000] via-emerald-400 to-[#80D000]"
                        />
                    </div>

                    <ul className="relative space-y-2.5">
                        {waypoints.map((wp) => {
                            const isActive = activeId === wp.id;
                            return (
                                <li key={wp.id}>
                                    <button
                                        type="button"
                                        onClick={() => jumpToSection(wp.id)}
                                        aria-current={isActive ? 'location' : undefined}
                                        className={`group flex items-center gap-2 rounded-lg py-1 pr-2 text-left transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] ${
                                            isActive
                                                ? isDark
                                                    ? 'text-emerald-300'
                                                    : 'text-[#06281E]'
                                                : isDark
                                                    ? 'text-slate-400/70 hover:text-emerald-300'
                                                    : 'text-[#4B6358]/70 hover:text-[#06281E]'
                                        }`}
                                    >
                                        <span
                                            className={`relative ml-[6px] flex h-3 w-3 shrink-0 items-center justify-center rounded-full border transition-all ${
                                                isActive
                                                    ? 'scale-110 border-[#50B000] bg-[#50B000] shadow-[0_0_10px_rgba(80,176,0,0.75)]'
                                                    : isDark
                                                        ? 'border-emerald-500/35 bg-[#04120D] group-hover:border-emerald-400'
                                                        : 'border-[#06281E]/25 bg-white group-hover:border-[#50B000]'
                                            }`}
                                        />
                                        <span className="font-mono text-[10px] font-bold tracking-[0.12em] tabular-nums">
                                            {wp.code}
                                        </span>
                                        <span
                                            className={`hidden truncate font-mono text-[9px] font-semibold tracking-[0.13em] 2xl:inline ${
                                                isActive ? 'opacity-100' : 'opacity-65 group-hover:opacity-100'
                                            }`}
                                        >
                                            {wp.label}
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </div>

                {/* Bottom Elevation Ruler Tick Strip */}
                <div
                    aria-hidden="true"
                    className={`rounded-xl border px-2.5 py-2 backdrop-blur-md ${
                        isDark
                            ? 'border-emerald-500/15 bg-[#04120D]/75 text-emerald-300/75'
                            : 'border-[#06281E]/10 bg-white/75 text-[#3A5A4D]'
                    }`}
                >
                    <div className="flex items-center justify-between font-mono text-[9px] font-semibold tracking-[0.12em]">
                        <span>SCALE</span>
                        <span className="tabular-nums">1:500</span>
                    </div>
                    <div className="mt-1.5 flex items-end justify-between gap-[2px]">
                        {[6, 10, 6, 14, 6, 10, 6, 14, 6, 10, 6].map((h, idx) => (
                            <span
                                key={idx}
                                style={{ height: `${h}px` }}
                                className={`w-px ${
                                    idx === 3 || idx === 7
                                        ? 'bg-[#50B000]'
                                        : isDark
                                            ? 'bg-emerald-400/35'
                                            : 'bg-[#06281E]/25'
                                }`}
                            />
                        ))}
                    </div>
                </div>
            </aside>

            {/* ============================================================== */}
            {/* RIGHT OPTICAL TELEMETRY & ELEVATION PLUMB RAIL                 */}
            {/* ============================================================== */}
            <div
                aria-hidden="true"
                className="pointer-events-none fixed bottom-24 right-3 top-[92px] flex w-[76px] flex-col items-end justify-between 2xl:right-5 2xl:w-[118px]"
            >
                {/* Live Cursor Grid Coordinate Telemetry */}
                <div
                    className={`w-full rounded-xl border px-2.5 py-2 text-right backdrop-blur-md ${
                        isDark
                            ? 'border-emerald-500/20 bg-[#04120D]/80 text-emerald-200/90'
                            : 'border-[#06281E]/12 bg-white/80 text-[#06281E] shadow-sm'
                    }`}
                >
                    <div className="font-mono text-[9px] font-bold uppercase tracking-[0.14em] text-[#50B000] dark:text-emerald-400">
                        GRID HUD
                    </div>
                    <div
                        ref={coordNRef}
                        className="mt-1 font-mono text-[10px] font-semibold tracking-tight tabular-nums"
                    >
                        N 28.6139°
                    </div>
                    <div
                        ref={coordERef}
                        className="font-mono text-[10px] font-semibold tracking-tight opacity-80 tabular-nums"
                    >
                        E 77.2090°
                    </div>
                </div>

                {/* Graduated Elevation Scale + Traveling Optical Plumb Marker */}
                <div className="relative my-auto flex h-[240px] items-center gap-2 pr-1">
                    <div className="flex h-[220px] flex-col justify-between">
                        {tickMarks.map((tick) => {
                            const isMajor = tick % 6 === 0;
                            return (
                                <span
                                    key={tick}
                                    className={`block h-px transition-colors ${
                                        isMajor
                                            ? 'w-4 bg-[#50B000]/75'
                                            : isDark
                                                ? 'w-2 bg-emerald-400/25'
                                                : 'w-2 bg-[#06281E]/20'
                                    }`}
                                />
                            );
                        })}
                    </div>

                    {/* Plumb Track */}
                    <div
                        className={`relative h-[220px] w-[2px] rounded-full ${
                            isDark ? 'bg-emerald-500/20' : 'bg-[#06281E]/12'
                        }`}
                    >
                        <div
                            ref={plumbRef}
                            className="absolute -left-[4px] top-0 h-2.5 w-2.5 rounded-full border border-emerald-300 bg-[#50B000] shadow-[0_0_12px_rgba(80,176,0,0.85)]"
                        />
                    </div>
                </div>

                {/* Depth Readout Badge */}
                <div
                    className={`w-full rounded-xl border px-2.5 py-2 text-right backdrop-blur-md ${
                        isDark
                            ? 'border-emerald-500/20 bg-[#04120D]/80 text-emerald-200/90'
                            : 'border-[#06281E]/12 bg-white/80 text-[#06281E] shadow-sm'
                    }`}
                >
                    <div className="font-mono text-[9px] uppercase tracking-[0.14em] opacity-65">
                        ELEVATION
                    </div>
                    <div
                        ref={percentRef}
                        className="mt-0.5 font-mono text-xs font-extrabold text-[#3A8400] dark:text-emerald-300 tabular-nums"
                    >
                        00%
                    </div>
                </div>
            </div>
        </div>
    );
}
