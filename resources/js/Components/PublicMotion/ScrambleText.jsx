import { useEffect, useRef } from 'react';
import {
    gsap,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';

const HAS_LATIN = /^[A-Za-z0-9\s.,:+°'"/%|&\-()]+$/;

/**
 * GSAP ScrambleTextPlugin telemetry reveal on mount, scroll, or hover.
 * Automatically falls back to clean fade-up for non-Latin scripts or reduced motion.
 */
export default function ScrambleText({
    text,
    as: Component = 'span',
    className = '',
    trigger = 'mount', // 'mount' | 'scroll' | 'hover'
    duration = 0.85,
    delay = 0,
    chars = '0123456789ABCDEF°NSEW',
}) {
    const ref = useRef(null);

    const runScramble = () => {
        const el = ref.current;
        if (!el || prefersReducedMotion()) return;
        registerPublicGsapPlugins();

        if (!HAS_LATIN.test(String(text))) {
            gsap.fromTo(
                el,
                { opacity: 0, y: 6 },
                { opacity: 1, y: 0, duration: 0.4, ease: 'power2.out', clearProps: 'transform,opacity' }
            );
            return;
        }

        gsap.to(el, {
            duration,
            delay,
            scrambleText: {
                text: String(text),
                chars,
                speed: 0.65,
                revealDelay: 0.12,
            },
            ease: 'none',
        });
    };

    useEffect(() => {
        const el = ref.current;
        if (!el || prefersReducedMotion() || trigger === 'hover') return undefined;

        registerPublicGsapPlugins();

        const ctx = gsap.context(() => {
            if (!HAS_LATIN.test(String(text))) {
                gsap.from(el, {
                    opacity: 0,
                    y: 8,
                    duration: 0.45,
                    delay,
                    ease: 'power2.out',
                    clearProps: 'transform,opacity',
                    ...(trigger === 'scroll'
                        ? { scrollTrigger: { trigger: el, start: 'top 88%', once: true } }
                        : {}),
                });
                return;
            }

            gsap.to(el, {
                duration,
                delay,
                scrambleText: {
                    text: String(text),
                    chars,
                    speed: 0.65,
                    revealDelay: 0.12,
                },
                ease: 'none',
                ...(trigger === 'scroll'
                    ? { scrollTrigger: { trigger: el, start: 'top 88%', once: true } }
                    : {}),
            });
        }, ref);

        return () => ctx.revert();
    }, [text, trigger, duration, delay, chars]);

    return (
        <Component
            ref={ref}
            className={className}
            onMouseEnter={trigger === 'hover' ? runScramble : undefined}
        >
            {text}
        </Component>
    );
}
