import { useCallback, useRef } from 'react';
import { prefersReducedMotion } from '@/lib/motionConfig';

/**
 * Low-key studio bezel housing with razor emerald rim lighting, cursor-tracked
 * GPU specular sheen (updated via DOM CSS variables with zero React re-renders),
 * optical viewfinder brackets, and optional technical telemetry header/footer.
 */
export default function OpticalDepthFrame({
    children,
    className = '',
    innerClassName = '',
    tone = 'lowkey',
    isDark = true,
    badge = null,
    coordinates = null,
    caption = null,
    scaleLabel = null,
    showReticles = true,
    spotlight = true,
}) {
    const frameRef = useRef(null);
    const rafRef = useRef(null);
    const lastPosRef = useRef({ x: '50%', y: '24%' });

    const isLowKey = tone === 'lowkey' || isDark;

    const handlePointerMove = useCallback(
        (event) => {
            if (!spotlight || prefersReducedMotion()) return;
            const node = frameRef.current;
            if (!node) return;

            const rect = node.getBoundingClientRect();
            const xPct = (((event.clientX - rect.left) / Math.max(rect.width, 1)) * 100).toFixed(2);
            const yPct = (((event.clientY - rect.top) / Math.max(rect.height, 1)) * 100).toFixed(2);
            lastPosRef.current = { x: `${xPct}%`, y: `${yPct}%` };

            if (rafRef.current === null) {
                rafRef.current = window.requestAnimationFrame(() => {
                    rafRef.current = null;
                    if (frameRef.current) {
                        frameRef.current.style.setProperty('--spot-x', lastPosRef.current.x);
                        frameRef.current.style.setProperty('--spot-y', lastPosRef.current.y);
                    }
                });
            }
        },
        [spotlight]
    );

    const handlePointerLeave = useCallback(() => {
        if (rafRef.current !== null) {
            window.cancelAnimationFrame(rafRef.current);
            rafRef.current = null;
        }
        if (frameRef.current) {
            frameRef.current.style.setProperty('--spot-x', '50%');
            frameRef.current.style.setProperty('--spot-y', '22%');
        }
    }, []);

    return (
        <div
            ref={frameRef}
            onPointerMove={handlePointerMove}
            onPointerLeave={handlePointerLeave}
            className={`group/frame relative max-w-full min-w-0 overflow-hidden rounded-[26px] ${
                isLowKey
                    ? 'lowkey-stage lowkey-rim-border'
                    : 'lowkey-rim-border-light bg-white/95 text-[#06281E]'
            } ${className}`}
        >
            {/* Dynamic Low-Key Specular Spotlight */}
            {spotlight && (
                <div
                    aria-hidden="true"
                    className={`lowkey-cursor-glow pointer-events-none absolute inset-0 z-20 ${
                        isLowKey
                            ? 'opacity-70 group-hover/frame:opacity-100'
                            : 'opacity-25 group-hover/frame:opacity-55'
                    }`}
                />
            )}

            {/* Subtle Top Rim Catchlight */}
            <div
                aria-hidden="true"
                className="pointer-events-none absolute inset-x-8 top-0 z-20 h-px bg-gradient-to-r from-transparent via-emerald-400/70 to-transparent"
            />

            {/* Precision Optical Viewfinder Corner Brackets */}
            {showReticles && (
                <div aria-hidden="true" className="pointer-events-none absolute inset-3 z-30">
                    <span
                        className={`absolute left-0 top-0 h-3.5 w-3.5 border-l-[1.5px] border-t-[1.5px] ${
                            isLowKey ? 'border-emerald-400/55' : 'border-[#3A8400]/45'
                        }`}
                    />
                    <span
                        className={`absolute right-0 top-0 h-3.5 w-3.5 border-r-[1.5px] border-t-[1.5px] ${
                            isLowKey ? 'border-emerald-400/55' : 'border-[#3A8400]/45'
                        }`}
                    />
                    <span
                        className={`absolute bottom-0 left-0 h-3.5 w-3.5 border-b-[1.5px] border-l-[1.5px] ${
                            isLowKey ? 'border-emerald-400/55' : 'border-[#3A8400]/45'
                        }`}
                    />
                    <span
                        className={`absolute bottom-0 right-0 h-3.5 w-3.5 border-b-[1.5px] border-r-[1.5px] ${
                            isLowKey ? 'border-emerald-400/55' : 'border-[#3A8400]/45'
                        }`}
                    />
                </div>
            )}

            {/* Optional Technical Header Bar */}
            {(badge || coordinates) && (
                <div
                    className={`relative z-30 flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5 text-[11px] font-semibold tracking-wide sm:px-5 ${
                        isLowKey
                            ? 'border-emerald-500/15 bg-[#030C09]/80 text-emerald-200/90 backdrop-blur-md'
                            : 'border-emerald-900/10 bg-[#F4F9F6]/90 text-[#1F4E3D] backdrop-blur-md'
                    }`}
                >
                    <div className="inline-flex items-center gap-2">
                        <span
                            aria-hidden="true"
                            className="h-1.5 w-1.5 rounded-full bg-[#50B000] shadow-[0_0_8px_#50B000]"
                        />
                        <span className="uppercase tracking-[0.14em]">{badge}</span>
                    </div>
                    {coordinates && (
                        <span className="font-mono text-[10px] tracking-[0.12em] opacity-75 tabular-nums">
                            {coordinates}
                        </span>
                    )}
                </div>
            )}

            {/* Main Content Slot */}
            <div className={`relative z-10 ${innerClassName}`}>{children}</div>

            {/* Optional Optical Caption Strip */}
            {(caption || scaleLabel) && (
                <div
                    className={`relative z-30 flex flex-wrap items-center justify-between gap-2 border-t px-5 py-2.5 text-[11px] ${
                        isLowKey
                            ? 'border-emerald-500/15 bg-[#030C09]/85 text-slate-300/90 backdrop-blur-md'
                            : 'border-emerald-900/10 bg-[#F4F9F6]/90 text-[#4B6358]'
                    }`}
                >
                    <span className="font-medium">{caption}</span>
                    {scaleLabel && (
                        <span className="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-emerald-400 tabular-nums">
                            {scaleLabel}
                        </span>
                    )}
                </div>
            )}
        </div>
    );
}
