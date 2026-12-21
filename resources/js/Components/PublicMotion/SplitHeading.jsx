import { useEffect, useRef } from 'react';
import {
    gsap,
    SplitText,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';

/**
 * Reusable GSAP SplitText heading wrapper supporting masked lines, staggered words,
 * and scroll-scrubbed word opacity reveals with automatic reduced-motion fallback.
 */
export default function SplitHeading({
    as: Component = 'h2',
    children,
    className = '',
    variant = 'lines', // 'lines' | 'words' | 'scrub-words'
    immediate = false,
    delay = 0,
    stagger = 0.08,
    duration = 0.85,
    start = 'top 86%',
    end = 'top 42%',
    ...rest
}) {
    const ref = useRef(null);
    const visualRef = useRef(null);
    const isH1Immediate = immediate && Component === 'h1';

    useEffect(() => {
        const el = visualRef.current;
        if (!el || isH1Immediate || prefersReducedMotion()) return undefined;

        registerPublicGsapPlugins();

        let splitInstance;
        const ctx = gsap.context(() => {
            if (variant === 'scrub-words') {
                splitInstance = new SplitText(el, { type: 'words' });
                gsap.fromTo(
                    splitInstance.words,
                    { opacity: 0.28 },
                    {
                        opacity: 1,
                        stagger: 0.05,
                        ease: 'none',
                        scrollTrigger: {
                            trigger: el,
                            start,
                            end,
                            scrub: 0.6,
                        },
                    }
                );
                return;
            }

            if (variant === 'words') {
                splitInstance = new SplitText(el, { type: 'words' });
                gsap.from(splitInstance.words, {
                    y: 26,
                    opacity: 0,
                    duration,
                    stagger: stagger * 0.55,
                    delay,
                    ease: 'power3.out',
                    clearProps: 'transform,opacity',
                    ...(immediate
                        ? {}
                        : {
                              scrollTrigger: {
                                  trigger: el,
                                  start,
                                  once: true,
                              },
                          }),
                });
                return;
            }

            // Default: masked lines reveal
            splitInstance = new SplitText(el, {
                type: 'lines',
                mask: 'lines',
            });

            gsap.from(splitInstance.lines, {
                yPercent: 105,
                opacity: 0,
                duration,
                stagger,
                delay,
                ease: 'power4.out',
                clearProps: 'transform,opacity',
                ...(immediate
                    ? {}
                    : {
                          scrollTrigger: {
                              trigger: el,
                              start,
                              once: true,
                          },
                      }),
            });
        }, ref);

        return () => {
            ctx.revert();
            splitInstance?.revert?.();
        };
    }, [variant, immediate, isH1Immediate, delay, stagger, duration, start, end]);

    return (
        <Component ref={ref} className={className} {...rest}>
            <span className="sr-only">{children}</span>
            <span ref={visualRef} aria-hidden="true" className="block">
                {children}
            </span>
        </Component>
    );
}
