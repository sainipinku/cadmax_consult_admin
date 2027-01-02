import { useEffect, useRef, useState } from 'react';
import { CheckCircle2, Compass, FileCheck2, Layers, MapPin, Truck } from 'lucide-react';
import { gsap, prefersReducedMotion, registerPublicGsapPlugins } from '@/lib/motionConfig';
import LivingPhotoStage from './LivingPhotoStage';
import OpticalDepthFrame from './OpticalDepthFrame';

const DEFAULT_LAYERS = [
    {
        id: 'parcel',
        code: 'L-01',
        title: 'Site Parcel & Khasra Boundary',
        subtitle: 'Project setup, polygon scope & budget ceilings',
        status: 'BOUNDARY LOCKED',
        metricLabel: 'Coordinate Frame',
        metricValue: 'WGS84 / UTM',
        icon: Compass,
    },
    {
        id: 'contours',
        code: 'L-02',
        title: 'Topographic Elevation Contours',
        subtitle: 'Benchmarks, grid intervals & corridor alignment',
        status: 'CONTOUR GRID',
        metricLabel: 'Datum Interval',
        metricValue: '0.50m Grid',
        icon: Layers,
    },
    {
        id: 'gps-media',
        code: 'L-03',
        title: 'Live Field GPS & Site Photos',
        subtitle: 'Verified attendance check-ins & geotagged site proofs',
        status: 'GPS SYNCED',
        metricLabel: 'Field Telemetry',
        metricValue: 'Live Route + Photos',
        icon: MapPin,
    },
    {
        id: 'fleet',
        code: 'L-04',
        title: 'Vehicles, Fuel & Survey Kits',
        subtitle: 'Total Stations, GNSS rovers & driver logs linked to project',
        status: 'ASSETS LINKED',
        metricLabel: 'Kit Custody',
        metricValue: 'Issued & Logged',
        icon: Truck,
    },
    {
        id: 'cad-signoff',
        code: 'L-05',
        title: 'CAD Revision & Final Approval',
        subtitle: 'Draftsman uploads, admin review & closure readiness',
        status: 'READY TO SIGN',
        metricLabel: 'Office Gate',
        metricValue: 'Verified Closure',
        icon: FileCheck2,
    },
];

/**
 * Low-key interactive + scroll-scrubbed 5-layer CAD Exploded View Stage.
 * Combines the depth-mapped studio CAD glass Living Photo with an isometric
 * 3D stratum stack that expands smoothly on scroll and responds to layer selection.
 */
export default function ExplodedViewStage({
    badge = 'EXPLODED CAD ARCHITECTURE · 5 LAYERS',
    heading = 'Five operational layers unified into one signed deliverable.',
    description = 'Inspect how field boundaries, contours, GPS proof, equipment logs, and office CAD approvals stack cleanly without spreadsheet chaos.',
    layers = DEFAULT_LAYERS,
    imageSrc = '/images/cinematic/cad-studio-exploded.jpg',
    depthSrc = '/images/cinematic/cad-studio-exploded-depth.jpg',
    imageAlt = 'Five stacked low-key glass plates etched with glowing emerald topographic CAD contours',
    className = '',
}) {
    const stageRef = useRef(null);
    const [activeIndex, setActiveIndex] = useState(2);
    const [explodeProgress, setExplodeProgress] = useState(0.55);

    const safeLayers = layers && layers.length > 0 ? layers : DEFAULT_LAYERS;
    const activeLayer = safeLayers[activeIndex] || safeLayers[0];
    const ActiveIcon = activeLayer.icon || Layers;

    useEffect(() => {
        if (typeof window === 'undefined' || prefersReducedMotion()) {
            setExplodeProgress(1);
            return undefined;
        }

        registerPublicGsapPlugins();
        const el = stageRef.current;
        if (!el) return undefined;

        const ctx = gsap.context(() => {
            gsap.to(
                { val: 0.2 },
                {
                    val: 1,
                    ease: 'none',
                    scrollTrigger: {
                        trigger: el,
                        start: 'top 82%',
                        end: 'center 42%',
                        scrub: 0.65,
                        onUpdate: (self) => {
                            setExplodeProgress(0.2 + self.progress * 0.8);
                        },
                    },
                }
            );
        }, el);

        return () => ctx.revert();
    }, []);

    return (
        <div ref={stageRef} className={className}>
            <OpticalDepthFrame
                tone="lowkey"
                badge={badge}
                coordinates={`STRATUM 0${activeIndex + 1} / 0${safeLayers.length}`}
                caption={activeLayer.subtitle}
                scaleLabel={`Z-STACK ${Math.round(explodeProgress * 100)}%`}
            >
                <div className="grid items-stretch gap-0 lg:grid-cols-12">
                    {/* Left: Low-Key Living CAD Glass Photo + Interactive 3D Stratum Stack */}
                    <div className="relative min-h-[380px] overflow-hidden lg:col-span-7 lg:min-h-[470px]">
                        <LivingPhotoStage
                            src={imageSrc}
                            depthSrc={depthSrc}
                            alt={imageAlt}
                            preset="cad-glass"
                            intensity={0.78}
                            className="absolute inset-0 h-full w-full"
                        />

                        {/* Interactive Isometric Exploded Glass Plates Overlay */}
                        <div className="relative z-20 flex h-full flex-col justify-between p-5 sm:p-7">
                            <div className="max-w-md">
                                <h3 className="text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                                    {heading}
                                </h3>
                                <p className="mt-2 text-xs leading-relaxed text-slate-300/90 sm:text-sm">
                                    {description}
                                </p>
                            </div>

                            {/* Isometric Interactive Strata Selector */}
                            <div
                                className="relative mx-auto my-4 flex h-56 w-full max-w-[360px] items-center justify-center sm:h-60"
                                style={{ perspective: '960px' }}
                            >
                                {safeLayers.map((layer, idx) => {
                                    const isActive = idx === activeIndex;
                                    const spread = 24 + explodeProgress * 18;
                                    const centerOffset = (idx - (safeLayers.length - 1) / 2) * spread;
                                    const activeLift = isActive ? -8 : 0;

                                    return (
                                        <button
                                            key={layer.id || layer.code}
                                            type="button"
                                            onClick={() => setActiveIndex(idx)}
                                            onMouseEnter={() => setActiveIndex(idx)}
                                            aria-pressed={isActive}
                                            aria-label={`${layer.code} ${layer.title}`}
                                            style={{
                                                transform: `translate3d(${isActive ? 14 : 0}px, ${
                                                    centerOffset + activeLift
                                                }px, 0) rotateX(56deg) rotateZ(-28deg) scale(${
                                                    isActive ? 1.04 : 0.96
                                                })`,
                                                zIndex: isActive ? 30 : 10 + (safeLayers.length - idx),
                                            }}
                                            className={`absolute flex h-28 w-52 items-end justify-between rounded-2xl border px-3.5 py-2.5 text-left transition-all duration-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 sm:h-32 sm:w-60 ${
                                                isActive
                                                    ? 'border-emerald-300/80 bg-[#0B2D20]/80 shadow-[0_18px_40px_rgba(0,0,0,0.65),0_0_24px_rgba(80,176,0,0.35)] backdrop-blur-md'
                                                    : 'border-emerald-400/25 bg-[#04140E]/55 hover:border-emerald-400/50 backdrop-blur-[3px]'
                                            }`}
                                        >
                                            <span
                                                className={`font-mono text-[10px] font-bold tracking-[0.16em] ${
                                                    isActive ? 'text-emerald-300' : 'text-emerald-200/60'
                                                }`}
                                            >
                                                {layer.code}
                                            </span>
                                            <span
                                                className={`truncate text-[11px] font-semibold ${
                                                    isActive ? 'text-white' : 'text-slate-300/70'
                                                }`}
                                            >
                                                {layer.status}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </div>

                    {/* Right: Stageshow Layer Telemetry Inspector */}
                    <div className="flex flex-col justify-between border-t border-emerald-500/15 bg-[#04110C]/95 p-5 sm:p-7 lg:col-span-5 lg:border-l lg:border-t-0">
                        <div>
                            <div className="flex items-center justify-between gap-2">
                                <span className="inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/10 px-3 py-1 font-mono text-[10px] font-bold uppercase tracking-[0.15em] text-emerald-300">
                                    <ActiveIcon className="h-3.5 w-3.5 text-[#80D000]" />
                                    {activeLayer.code} · {activeLayer.status}
                                </span>
                                <span className="font-mono text-[11px] text-slate-400 tabular-nums">
                                    {activeLayer.metricValue}
                                </span>
                            </div>

                            <h4 className="mt-4 text-lg font-bold text-white sm:text-xl">
                                {activeLayer.title}
                            </h4>
                            <p className="mt-1.5 text-sm leading-relaxed text-slate-300">
                                {activeLayer.subtitle}
                            </p>

                            {/* Interactive Layer List */}
                            <div className="mt-5 space-y-2" role="tablist" aria-label="CAD architectural layers">
                                {safeLayers.map((layer, idx) => {
                                    const Icon = layer.icon || Layers;
                                    const isActive = idx === activeIndex;
                                    return (
                                        <button
                                            key={layer.id || layer.code}
                                            type="button"
                                            role="tab"
                                            aria-selected={isActive}
                                            onClick={() => setActiveIndex(idx)}
                                            className={`flex w-full items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5 text-left transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 ${
                                                isActive
                                                    ? 'border-emerald-400/55 bg-emerald-500/15 text-white shadow-[0_0_24px_rgba(16,185,129,0.12)]'
                                                    : 'border-white/10 bg-white/[0.02] text-slate-300 hover:border-emerald-500/30 hover:bg-white/[0.05]'
                                            }`}
                                        >
                                            <div className="flex min-w-0 items-center gap-3">
                                                <span
                                                    className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-lg font-mono text-[11px] font-bold ${
                                                        isActive
                                                            ? 'bg-[#50B000] text-white'
                                                            : 'bg-emerald-500/10 text-emerald-300/80'
                                                    }`}
                                                >
                                                    <Icon className="h-3.5 w-3.5" />
                                                </span>
                                                <div className="min-w-0">
                                                    <div className="truncate text-xs font-bold sm:text-sm">
                                                        {layer.title}
                                                    </div>
                                                    <div className="truncate text-[11px] text-slate-400">
                                                        {layer.metricLabel}
                                                    </div>
                                                </div>
                                            </div>
                                            <CheckCircle2
                                                className={`h-4 w-4 shrink-0 transition-opacity ${
                                                    isActive
                                                        ? 'text-[#80D000] opacity-100'
                                                        : 'text-emerald-400/30 opacity-40'
                                                }`}
                                            />
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="mt-5 flex items-center justify-between border-t border-white/10 pt-3.5 font-mono text-[10px] uppercase tracking-[0.14em] text-emerald-300/75">
                            <span>{activeLayer.metricLabel}</span>
                            <span className="tabular-nums text-white">{activeLayer.metricValue}</span>
                        </div>
                    </div>
                </div>
            </OpticalDepthFrame>
        </div>
    );
}
