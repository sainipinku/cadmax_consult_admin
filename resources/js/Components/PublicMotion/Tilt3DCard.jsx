import { useEffect, useRef } from 'react';
import { gsap, prefersReducedMotion } from '@/lib/motionConfig';

/**
 * Reusable 3D tilt container using GSAP quickTo (rotationX, rotationY, scale)
 * paired with a pointer-tracking radial emerald spotlight sheen.
 */
export default function Tilt3DCard({
    children,
    className = '',
    glowClassName = '',
    maxTilt = 6,
    scaleOnHover = 1.012,
    glowColor = 'rgba(80, 176, 0, 0.16)',
    disabled = false,
}) {
    const cardRef = useRef(null);
    const glowRef = useRef(null);
    const quickRef = useRef(null);
    const rectRef = useRef(null);

    useEffect(() => {
        const el = cardRef.current;
        if (!el || disabled || prefersReducedMotion()) return undefined;

        gsap.set(el, { transformPerspective: 1000, transformStyle: 'preserve-3d' });

        quickRef.current = {
            rx: gsap.quickTo(el, 'rotationX', { duration: 0.42, ease: 'power3.out' }),
            ry: gsap.quickTo(el, 'rotationY', { duration: 0.42, ease: 'power3.out' }),
            sc: gsap.quickTo(el, 'scale', { duration: 0.35, ease: 'power3.out' }),
        };

        return () => {
            gsap.killTweensOf(el);
            gsap.set(el, { clearProps: 'transform' });
            quickRef.current = null;
        };
    }, [disabled]);

    const handlePointerEnter = () => {
        if (cardRef.current) {
            rectRef.current = cardRef.current.getBoundingClientRect();
        }
    };

    const handlePointerMove = (e) => {
        if (disabled || prefersReducedMotion() || !cardRef.current || !quickRef.current) return;
        const rect = rectRef.current || cardRef.current.getBoundingClientRect();
        rectRef.current = rect;
        if (!rect.width || !rect.height) return;

        const relX = (e.clientX - rect.left) / rect.width;
        const relY = (e.clientY - rect.top) / rect.height;

        const rotY = (relX - 0.5) * (maxTilt * 2);
        const rotX = -(relY - 0.5) * (maxTilt * 2);

        quickRef.current.rx(rotX);
        quickRef.current.ry(rotY);
        quickRef.current.sc(scaleOnHover);

        if (glowRef.current) {
            glowRef.current.style.opacity = '1';
            glowRef.current.style.background = `radial-gradient(380px circle at ${relX * 100}% ${relY * 100}%, ${glowColor}, transparent 68%)`;
        }
    };

    const handlePointerLeave = () => {
        rectRef.current = null;
        if (quickRef.current) {
            quickRef.current.rx(0);
            quickRef.current.ry(0);
            quickRef.current.sc(1);
        }
        if (glowRef.current) {
            glowRef.current.style.opacity = '0';
        }
    };

    return (
        <div
            ref={cardRef}
            onPointerEnter={handlePointerEnter}
            onPointerMove={handlePointerMove}
            onPointerLeave={handlePointerLeave}
            className={`relative will-change-transform ${className}`}
        >
            <div
                ref={glowRef}
                aria-hidden="true"
                className={`pointer-events-none absolute inset-0 rounded-[inherit] opacity-0 transition-opacity duration-300 ${glowClassName}`}
            />
            {children}
        </div>
    );
}
