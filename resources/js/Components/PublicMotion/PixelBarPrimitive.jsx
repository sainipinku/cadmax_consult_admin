import { useEffect, useRef } from 'react';
import {
    gsap,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';

/**
 * Soft blurred emerald gradient halo paired with a ScrollTrigger scaleX gradient underline draw.
 */
export default function PixelBarPrimitive({
    className = '',
    widthClass = 'w-28',
    align = 'center', // 'center' | 'left'
}) {
    const wrapRef = useRef(null);
    const barRef = useRef(null);

    useEffect(() => {
        const bar = barRef.current;
        const wrap = wrapRef.current;
        if (!bar || !wrap || prefersReducedMotion()) return undefined;

        registerPublicGsapPlugins();

        const ctx = gsap.context(() => {
            gsap.fromTo(
                bar,
                { scaleX: 0, opacity: 0.25 },
                {
                    scaleX: 1,
                    opacity: 1,
                    duration: 0.85,
                    ease: 'power3.out',
                    scrollTrigger: {
                        trigger: wrap,
                        start: 'top 90%',
                        once: true,
                    },
                }
            );
        }, wrapRef);

        return () => ctx.revert();
    }, []);

    const justifyClass = align === 'left' ? 'justify-start' : 'justify-center';
    const originClass = align === 'left' ? 'origin-left' : 'origin-center';

    return (
        <div
            ref={wrapRef}
            aria-hidden="true"
            className={`relative flex ${justifyClass} ${className}`}
        >
            <div className={`relative ${widthClass} h-1`}>
                <div className="absolute -inset-x-3 -inset-y-1.5 rounded-full bg-gradient-to-r from-[#50B000]/30 via-emerald-400/35 to-[#80D000]/30 blur-md" />
                <div
                    ref={barRef}
                    className={`relative h-1 w-full rounded-full bg-gradient-to-r from-[#50B000] via-emerald-500 to-[#80D000] ${originClass}`}
                />
            </div>
        </div>
    );
}
