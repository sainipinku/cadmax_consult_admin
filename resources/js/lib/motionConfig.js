import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { SplitText } from 'gsap/SplitText';
import { ScrambleTextPlugin } from 'gsap/ScrambleTextPlugin';
import { DrawSVGPlugin } from 'gsap/DrawSVGPlugin';
import { MotionPathPlugin } from 'gsap/MotionPathPlugin';

let registered = false;

/**
 * Checks whether the user requested reduced motion at the OS/browser level.
 */
export function prefersReducedMotion() {
    return (
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

/**
 * Registers public GSAP plugins once on the client.
 */
export function registerPublicGsapPlugins() {
    if (typeof window === 'undefined' || registered) {
        return;
    }

    gsap.registerPlugin(
        ScrollTrigger,
        SplitText,
        ScrambleTextPlugin,
        DrawSVGPlugin,
        MotionPathPlugin
    );
    registered = true;
}

export {
    gsap,
    ScrollTrigger,
    SplitText,
    ScrambleTextPlugin,
    DrawSVGPlugin,
    MotionPathPlugin,
};
