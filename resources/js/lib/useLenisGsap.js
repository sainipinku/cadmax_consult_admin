import { useEffect, useRef } from 'react';
import Lenis from 'lenis';
import {
    gsap,
    ScrollTrigger,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';

/**
 * Initializes Lenis smooth wheel scrolling synchronized with GSAP's ticker
 * and ScrollTrigger, plus smooth in-page anchor navigation.
 */
export function useLenisGsap({ disabled = false } = {}) {
    const lenisRef = useRef(null);

    useEffect(() => {
        if (typeof window === 'undefined') return undefined;

        registerPublicGsapPlugins();

        if (disabled || prefersReducedMotion()) {
            lenisRef.current = null;
            return undefined;
        }

        const lenis = new Lenis({
            lerp: 0.085,
            wheelMultiplier: 0.95,
            smoothWheel: true,
        });

        lenisRef.current = lenis;
        window.__tmsLenis = lenis;

        lenis.on('scroll', ScrollTrigger.update);

        const updateTicker = (time) => {
            lenis.raf(time * 1000);
        };

        gsap.ticker.add(updateTicker);
        gsap.ticker.lagSmoothing(0);

        const handleAnchorClick = (event) => {
            const anchor = event.target?.closest?.('a[href*="#"]');
            if (!anchor) return;

            const rawHref = anchor.getAttribute('href');
            if (!rawHref || rawHref === '#') return;

            let targetUrl;
            try {
                targetUrl = new URL(rawHref, window.location.origin);
            } catch {
                return;
            }

            if (targetUrl.pathname !== window.location.pathname || !targetUrl.hash) {
                return;
            }

            const targetEl = document.querySelector(targetUrl.hash);
            if (!targetEl) return;

            event.preventDefault();
            lenis.scrollTo(targetEl, { offset: -84, duration: 1.05 });
        };

        document.addEventListener('click', handleAnchorClick);

        return () => {
            document.removeEventListener('click', handleAnchorClick);
            gsap.ticker.remove(updateTicker);
            lenis.destroy();
            if (window.__tmsLenis === lenis) {
                delete window.__tmsLenis;
            }
            lenisRef.current = null;
        };
    }, [disabled]);

    return lenisRef;
}

/**
 * Scrolls smoothly to the top using the active Lenis instance or native fallback.
 */
export function scrollPageToTop() {
    if (typeof window === 'undefined') return;
    if (window.__tmsLenis) {
        window.__tmsLenis.scrollTo(0, { duration: 1.0 });
        return;
    }
    window.scrollTo({
        top: 0,
        behavior: prefersReducedMotion() ? 'auto' : 'smooth',
    });
}
