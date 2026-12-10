import { useEffect } from "react";
import gsap from "gsap";

const prefersReducedMotion = () =>
    typeof window !== "undefined" &&
    typeof window.matchMedia === "function" &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches;

/**
 * Shared post-login GSAP staggered card/section entrance choreography applied
 * identically across Super Admin, Admin, and Draft Person / Member portals.
 */
export function useDashboardEntranceGsap(rootRef, deps = []) {
    useEffect(() => {
        if (!rootRef?.current || prefersReducedMotion()) return undefined;

        const ctx = gsap.context(() => {
            const targets = rootRef.current.querySelectorAll(".erp-stagger-item");
            if (!targets.length) return;

            gsap.fromTo(
                targets,
                { opacity: 0, y: 12, scale: 0.988 },
                {
                    opacity: 1,
                    y: 0,
                    scale: 1,
                    duration: 0.34,
                    stagger: 0.045,
                    ease: "power3.out",
                    clearProps: "transform,opacity",
                }
            );
        }, rootRef);

        return () => ctx.revert();
    }, deps);
}
