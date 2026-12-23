import { useEffect, useRef } from 'react';
import {
    gsap,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';

/**
 * GSAP ScrollTrigger or reactive value-change numeric counter.
 * Supports plain numbers or strings containing a leading number + suffix (e.g., "7 Portals").
 */
export default function CountUpMetric({
    value,
    as: Component = 'span',
    className = '',
    duration = 1.05,
    trigger = 'scroll', // 'scroll' | 'mount' | 'change'
}) {
    const ref = useRef(null);

    useEffect(() => {
        const el = ref.current;
        if (!el) return undefined;

        const raw = String(value ?? '');
        const match = raw.match(/^([^0-9-]*)(-?\d+(?:\.\d+)?)(.*)$/);
        if (!match || prefersReducedMotion()) {
            el.textContent = raw;
            return undefined;
        }

        registerPublicGsapPlugins();

        const [, prefix, numStr, suffix] = match;
        const target = parseFloat(numStr);
        const decimals = numStr.includes('.') ? numStr.split('.')[1].length : 0;
        const state = { val: 0 };

        const ctx = gsap.context(() => {
            gsap.to(state, {
                val: target,
                duration,
                ease: 'power3.out',
                onUpdate: () => {
                    const formatted =
                        decimals > 0
                            ? state.val.toFixed(decimals)
                            : Math.round(state.val).toString();
                    el.textContent = `${prefix}${formatted}${suffix}`;
                },
                ...(trigger === 'scroll'
                    ? {
                          scrollTrigger: {
                              trigger: el,
                              start: 'top 90%',
                              once: true,
                          },
                      }
                    : {}),
            });
        }, ref);

        return () => ctx.revert();
    }, [value, duration, trigger]);

    return (
        <Component ref={ref} className={className}>
            {value}
        </Component>
    );
}
