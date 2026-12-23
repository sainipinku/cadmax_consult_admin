import { useEffect, useId, useRef, useState } from 'react';
import { ArrowUp } from 'lucide-react';
import { gsap, prefersReducedMotion } from '@/lib/motionConfig';
import { scrollPageToTop } from '@/lib/useLenisGsap';

/**
 * Floating Survey Elevation / Scroll-to-Top badge combining an outer SVG progress ring,
 * rising inner liquid gradient with meniscus line, ambient pulsing halo, rim beacon,
 * and dynamic --scroll-circle-accent CSS variable support.
 */
export default function ScrollProgressCircle() {
    const uid = useId().replace(/:/g, '');
    const btnRef = useRef(null);
    const haloRef = useRef(null);
    const beaconRef = useRef(null);
    const [progress, setProgress] = useState(0);
    const [visible, setVisible] = useState(false);

    const size = 54;
    const strokeWidth = 3;
    const radius = (size - strokeWidth) / 2;
    const circumference = 2 * Math.PI * radius;
    const dashOffset = circumference * (1 - progress);

    useEffect(() => {
        if (typeof window === 'undefined') return undefined;

        const updateScroll = () => {
            const scrollTop = window.scrollY || document.documentElement.scrollTop || 0;
            const docHeight =
                document.documentElement.scrollHeight - window.innerHeight;
            const ratio = docHeight > 0 ? Math.min(1, Math.max(0, scrollTop / docHeight)) : 0;
            setProgress(ratio);
            setVisible(scrollTop > 220);
        };

        updateScroll();
        window.addEventListener('scroll', updateScroll, { passive: true });
        window.addEventListener('resize', updateScroll, { passive: true });

        return () => {
            window.removeEventListener('scroll', updateScroll);
            window.removeEventListener('resize', updateScroll);
        };
    }, []);

    useEffect(() => {
        const el = btnRef.current;
        if (!el) return;

        if (prefersReducedMotion()) {
            el.style.opacity = visible ? '1' : '0';
            el.style.pointerEvents = visible ? 'auto' : 'none';
            return;
        }

        gsap.to(el, {
            scale: visible ? 1 : 0.72,
            y: visible ? 0 : 18,
            opacity: visible ? 1 : 0,
            duration: visible ? 0.48 : 0.25,
            ease: visible ? 'back.out(1.7)' : 'power2.in',
            pointerEvents: visible ? 'auto' : 'none',
        });
    }, [visible]);

    useEffect(() => {
        if (prefersReducedMotion()) return undefined;
        const ctx = gsap.context(() => {
            if (haloRef.current) {
                gsap.to(haloRef.current, {
                    scale: 1.24,
                    opacity: 0.12,
                    duration: 1.9,
                    repeat: -1,
                    yoyo: true,
                    ease: 'sine.inOut',
                });
            }
            if (beaconRef.current) {
                gsap.to(beaconRef.current, {
                    opacity: 0.25,
                    scale: 0.78,
                    duration: 1.1,
                    repeat: -1,
                    yoyo: true,
                    ease: 'sine.inOut',
                });
            }
        });

        return () => ctx.revert();
    }, []);

    const fillHeight = 44 * progress;
    const fillY = 49 - fillHeight;
    const percent = Math.round(progress * 100);

    return (
        <button
            ref={btnRef}
            type="button"
            onClick={scrollPageToTop}
            aria-label={`Scroll back to top (${percent}% read)`}
            title={`Back to top (${percent}%)`}
            style={{ opacity: 0, pointerEvents: 'none' }}
            className="group fixed bottom-5 right-5 z-40 flex h-[54px] w-[54px] items-center justify-center rounded-full shadow-xl shadow-emerald-950/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] sm:bottom-6 sm:right-6"
        >
            {/* Pulsing outer aura */}
            <span
                ref={haloRef}
                aria-hidden="true"
                style={{ backgroundColor: 'var(--scroll-circle-accent, #50B000)' }}
                className="pointer-events-none absolute inset-0 rounded-full opacity-30 blur-md"
            />

            {/* Main glass disc + dual SVG progress */}
            <span className="relative flex h-full w-full items-center justify-center rounded-full bg-white/95 backdrop-blur-md transition-transform duration-300 group-hover:scale-105 dark:bg-[#071A13]/95">
                <svg
                    width={size}
                    height={size}
                    viewBox={`0 0 ${size} ${size}`}
                    className="absolute inset-0 -rotate-90"
                    aria-hidden="true"
                >
                    {/* Base track */}
                    <circle
                        cx={size / 2}
                        cy={size / 2}
                        r={radius}
                        fill="none"
                        stroke="currentColor"
                        strokeWidth={strokeWidth}
                        className="text-emerald-500/15"
                    />

                    {/* Outer progress ring */}
                    <circle
                        cx={size / 2}
                        cy={size / 2}
                        r={radius}
                        fill="none"
                        stroke="var(--scroll-circle-accent, #50B000)"
                        strokeWidth={strokeWidth}
                        strokeLinecap="round"
                        strokeDasharray={circumference}
                        strokeDashoffset={dashOffset}
                        style={{ transition: 'stroke 0.35s ease' }}
                    />
                </svg>

                {/* Rising liquid fill + meniscus */}
                <svg
                    width={size}
                    height={size}
                    viewBox={`0 0 ${size} ${size}`}
                    className="pointer-events-none absolute inset-0"
                    aria-hidden="true"
                >
                    <defs>
                        <clipPath id={`tms-liq-inner-${uid}`}>
                            <circle cx={size / 2} cy={size / 2} r={radius - 4} />
                        </clipPath>
                        <linearGradient id={`tms-liq-grad-${uid}`} x1="0" y1="1" x2="0" y2="0">
                            <stop offset="0%" stopColor="var(--scroll-circle-accent, #50B000)" stopOpacity="0.28" />
                            <stop offset="100%" stopColor="#10B981" stopOpacity="0.12" />
                        </linearGradient>
                    </defs>
                    <g clipPath={`url(#tms-liq-inner-${uid})`}>
                        <rect
                            x="4"
                            y={fillY}
                            width={size - 8}
                            height={fillHeight + 4}
                            fill={`url(#tms-liq-grad-${uid})`}
                        />
                        {progress > 0.02 && (
                            <line
                                x1="5"
                                x2={size - 5}
                                y1={fillY}
                                y2={fillY}
                                stroke="var(--scroll-circle-accent, #50B000)"
                                strokeOpacity="0.6"
                                strokeWidth="1.2"
                            />
                        )}
                    </g>
                </svg>

                {/* Center arrow / percentage */}
                <span className="relative z-10 flex flex-col items-center justify-center leading-none">
                    <ArrowUp
                        size={16}
                        className="text-[#06281E] transition-transform duration-300 group-hover:-translate-y-0.5 dark:text-emerald-300"
                    />
                    <span className="mt-0.5 text-[9px] font-extrabold tabular-nums text-[#3A8400] dark:text-emerald-400">
                        {percent}%
                    </span>
                </span>

                {/* Rim telemetry beacon */}
                <span
                    ref={beaconRef}
                    aria-hidden="true"
                    style={{ backgroundColor: 'var(--scroll-circle-accent, #50B000)' }}
                    className="pointer-events-none absolute -top-0.5 right-1.5 h-2 w-2 rounded-full ring-2 ring-white dark:ring-[#071A13]"
                />
            </span>
        </button>
    );
}
