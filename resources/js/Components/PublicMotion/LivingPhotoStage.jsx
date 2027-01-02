import { useEffect, useRef, useState } from 'react';
import { prefersReducedMotion } from '@/lib/motionConfig';

const VERTEX_SHADER_SRC = `
attribute vec2 a_position;
attribute vec2 a_texCoord;
varying vec2 v_uv;

void main() {
    gl_Position = vec4(a_position, 0.0, 1.0);
    v_uv = vec2(a_texCoord.x, 1.0 - a_texCoord.y);
}
`;

const FRAGMENT_SHADER_SRC = `
precision mediump float;

varying vec2 v_uv;

uniform sampler2D u_image;
uniform sampler2D u_depthMap;
uniform vec2 u_mouse;
uniform vec2 u_cursorUv;
uniform vec2 u_resolution;
uniform vec2 u_imageRes;
uniform float u_time;
uniform float u_parallax;
uniform float u_flowStrength;
uniform vec2 u_flowDir;
uniform float u_hasDepth;
uniform float u_lowKeyGrade;

vec2 coverUv(vec2 uv, vec2 res, vec2 imgRes) {
    float canvasAspect = res.x / max(res.y, 1.0);
    float imgAspect = imgRes.x / max(imgRes.y, 1.0);
    vec2 scale = vec2(1.0);
    if (canvasAspect > imgAspect) {
        scale.y = imgAspect / canvasAspect;
    } else {
        scale.x = canvasAspect / imgAspect;
    }
    return (uv - 0.5) * scale + 0.5;
}

void main() {
    vec2 baseUv = coverUv(v_uv, u_resolution, u_imageRes);

    // Sample depth map (white = near foreground, black = distant atmosphere)
    float depth = u_hasDepth > 0.5
        ? texture2D(u_depthMap, clamp(baseUv, 0.002, 0.998)).r
        : (1.0 - smoothstep(0.05, 0.95, baseUv.y)) * 0.55 + 0.25;

    // Gentle autonomous ambient breathing parallax + damped cursor parallax
    vec2 ambient = vec2(sin(u_time * 0.42) * 0.18, cos(u_time * 0.31) * 0.12);
    vec2 offsetVec = (u_mouse + ambient) * (depth - 0.42) * u_parallax;

    // Slight zoom-in cushion prevents edge clamping artifacts during parallax shift
    vec2 parallaxUv = (baseUv - 0.5) * 0.955 + 0.5 + offsetVec;

    // Dual-phase Plotagraph UV advection restricted to atmospheric/far-mid bands
    // Solid near-foreground instruments (high depth) stay crisp and anchored.
    float flowMask = smoothstep(0.84, 0.24, depth) * u_flowStrength;
    float cycle = u_time * 0.16;
    float p0 = fract(cycle);
    float p1 = fract(cycle + 0.5);
    float blend = abs(2.0 * p0 - 1.0);

    vec2 driftWave = vec2(
        sin(baseUv.y * 7.0 + u_time * 0.55) * 0.0018,
        cos(baseUv.x * 6.0 + u_time * 0.45) * 0.0012
    );

    vec2 uv0 = clamp(parallaxUv + (u_flowDir * (p0 - 0.5) + driftWave) * flowMask, 0.002, 0.998);
    vec2 uv1 = clamp(parallaxUv + (u_flowDir * (p1 - 0.5) + driftWave) * flowMask, 0.002, 0.998);

    vec4 col0 = texture2D(u_image, uv0);
    vec4 col1 = texture2D(u_image, uv1);
    vec3 color = mix(col0.rgb, col1.rgb, blend);

    // Subtle low-key chiaroscuro studio grade + emerald rim spotlight following cursor
    if (u_lowKeyGrade > 0.5) {
        // Gentle shadow deepening while preserving luminous emerald accents
        color = pow(max(color, 0.0), vec3(1.06));
        color *= 0.95;

        // Cursor-tracked key spotlight catchlight
        float spotDist = distance(v_uv, u_cursorUv);
        float spotBeam = smoothstep(0.56, 0.0, spotDist);
        color += color * spotBeam * 0.24;
        color += vec3(0.03, 0.14, 0.08) * spotBeam * 0.22;

        // Photographic optical lens vignette
        float vig = smoothstep(0.92, 0.28, distance(v_uv, vec2(0.5, 0.48)));
        color *= mix(0.56, 1.05, vig);
    }

    gl_FragColor = vec4(color, 1.0);
}
`;

const PRESET_FLOW = {
    'corridor-laser': { dir: [0.022, -0.008], strength: 0.62 },
    'field-rover': { dir: [0.018, -0.005], strength: 0.54 },
    'cad-glass': { dir: [0.006, -0.018], strength: 0.46 },
    'command-desk': { dir: [0.014, -0.004], strength: 0.36 },
    'network-radar': { dir: [0.02, -0.01], strength: 0.58 },
    expedition: { dir: [0.019, -0.007], strength: 0.56 },
};

function CinemagraphOverlay({ preset }) {
    if (preset === 'corridor-laser') {
        return (
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 z-10 overflow-hidden">
                {/* Animated EDM Emerald Laser Sightline */}
                <svg
                    viewBox="0 0 1200 675"
                    fill="none"
                    preserveAspectRatio="xMidYMid slice"
                    className="h-full w-full"
                >
                    <line
                        x1="398"
                        y1="242"
                        x2="962"
                        y2="412"
                        stroke="#50B000"
                        strokeWidth="2.4"
                        strokeOpacity="0.65"
                        className="cinemagraph-laser-pulse"
                    />
                    <line
                        x1="398"
                        y1="242"
                        x2="962"
                        y2="412"
                        stroke="#A7F3D0"
                        strokeWidth="2.2"
                        strokeLinecap="round"
                        className="cinemagraph-beam-travel"
                    />
                    <circle
                        cx="958"
                        cy="410"
                        r="6"
                        fill="#80D000"
                        className="cinemagraph-laser-pulse"
                    />
                    <circle
                        cx="958"
                        cy="410"
                        r="18"
                        stroke="#50B000"
                        strokeOpacity="0.45"
                        strokeWidth="1.5"
                        className="hero-radar-pulse"
                        style={{ transformOrigin: '958px 410px' }}
                    />
                </svg>
                {/* Drifting Twilight Highway Mist */}
                <div
                    className="cinemagraph-mist-drift absolute inset-x-[-10%] top-[24%] h-44 rounded-full bg-gradient-to-r from-transparent via-emerald-300/12 to-transparent blur-3xl"
                />
                <div
                    className="cinemagraph-mist-drift absolute right-[-6%] top-[44%] h-36 w-[55%] rounded-full bg-gradient-to-r from-transparent via-teal-200/10 to-transparent blur-2xl"
                    style={{ animationDelay: '-4.2s' }}
                />
                {/* Atmospheric Light Specks */}
                <span className="cinemagraph-spark-float absolute left-[56%] top-[36%] h-1.5 w-1.5 rounded-full bg-emerald-300/80 shadow-[0_0_8px_#34D399]" />
                <span
                    className="cinemagraph-spark-float absolute left-[72%] top-[48%] h-1 w-1 rounded-full bg-lime-300/85 shadow-[0_0_8px_#80D000]"
                    style={{ animationDelay: '-2.6s' }}
                />
                <span
                    className="cinemagraph-spark-float absolute left-[44%] top-[30%] h-1 w-1 rounded-full bg-emerald-200/70"
                    style={{ animationDelay: '-4.8s' }}
                />
            </div>
        );
    }

    if (preset === 'field-rover') {
        return (
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 z-10 overflow-hidden">
                {/* RTK GNSS Receiver Satellite Lock Ring */}
                <div className="absolute left-[34%] top-[16%] h-16 w-16 -translate-x-1/2 -translate-y-1/2">
                    <span className="hero-radar-pulse absolute inset-0 rounded-full border border-emerald-400/50" />
                    <span
                        className="hero-radar-pulse absolute inset-2 rounded-full border border-[#80D000]/40"
                        style={{ animationDelay: '0.9s' }}
                    />
                </div>
                {/* Rugged Field Tablet Contour Glow Breath */}
                <div className="cinemagraph-contour-breath absolute left-[62%] top-[62%] h-36 w-52 -translate-x-1/2 -translate-y-1/2 rounded-full bg-emerald-400/20 blur-2xl" />
                {/* Drifting Dusk Mist over Terraced Hills */}
                <div className="cinemagraph-mist-drift absolute inset-x-[-8%] top-[18%] h-32 rounded-full bg-gradient-to-r from-transparent via-emerald-200/10 to-transparent blur-3xl" />
                <span className="cinemagraph-spark-float absolute left-[48%] top-[46%] h-1.5 w-1.5 rounded-full bg-emerald-300/75 shadow-[0_0_8px_#10B981]" />
                <span
                    className="cinemagraph-spark-float absolute left-[66%] top-[40%] h-1 w-1 rounded-full bg-lime-300/75"
                    style={{ animationDelay: '-3.1s' }}
                />
            </div>
        );
    }

    if (preset === 'cad-glass') {
        return (
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 z-10 overflow-hidden">
                {/* Vertical Volumetric Scan Plane across Glass Strata */}
                <div className="cinemagraph-glass-scan absolute inset-x-0 top-0 h-24 bg-gradient-to-b from-transparent via-emerald-400/18 to-transparent blur-md" />
                <div className="cinemagraph-contour-breath absolute left-1/2 top-1/2 h-44 w-72 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[#50B000]/14 blur-3xl" />
                <span className="cinemagraph-spark-float absolute left-[32%] top-[44%] h-1 w-1 rounded-full bg-emerald-300/80 shadow-[0_0_6px_#34D399]" />
                <span
                    className="cinemagraph-spark-float absolute left-[68%] top-[52%] h-1.5 w-1.5 rounded-full bg-lime-300/70 shadow-[0_0_8px_#80D000]"
                    style={{ animationDelay: '-2.2s' }}
                />
            </div>
        );
    }

    if (preset === 'command-desk') {
        return (
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 z-10 overflow-hidden">
                {/* Monitor Topographic Luminescence Breath */}
                <div className="cinemagraph-contour-breath absolute left-[24%] top-[16%] h-40 w-64 rounded-full bg-emerald-400/18 blur-3xl" />
                {/* Specular Metallic Glint across Precision Caliper */}
                <div className="cinemagraph-shimmer-sweep absolute inset-y-0 left-0 w-32 bg-gradient-to-r from-transparent via-white/14 to-transparent blur-sm" />
                <span className="cinemagraph-spark-float absolute left-[42%] top-[54%] h-1 w-1 rounded-full bg-emerald-200/75" />
            </div>
        );
    }

    if (preset === 'network-radar') {
        return (
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 z-10 overflow-hidden">
                <div className="absolute right-[14%] top-[24%] h-52 w-52 opacity-40">
                    <div
                        className="cinemagraph-radar-spin h-full w-full rounded-full"
                        style={{
                            background:
                                'conic-gradient(from 0deg, rgba(80,176,0,0.34) 0deg, rgba(16,185,129,0.08) 46deg, transparent 74deg, transparent 360deg)',
                            maskImage: 'radial-gradient(circle, black 35%, transparent 72%)',
                            WebkitMaskImage: 'radial-gradient(circle, black 35%, transparent 72%)',
                        }}
                    />
                </div>
                <div className="cinemagraph-mist-drift absolute inset-x-[-10%] bottom-[16%] h-36 rounded-full bg-gradient-to-r from-transparent via-emerald-400/12 to-transparent blur-3xl" />
                <span className="cinemagraph-spark-float absolute left-[28%] top-[42%] h-1.5 w-1.5 rounded-full bg-emerald-300/80 shadow-[0_0_8px_#34D399]" />
                <span
                    className="cinemagraph-spark-float absolute left-[64%] top-[36%] h-1.5 w-1.5 rounded-full bg-lime-300/80 shadow-[0_0_8px_#80D000]"
                    style={{ animationDelay: '-3.4s' }}
                />
            </div>
        );
    }

    if (preset === 'expedition') {
        return (
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 z-10 overflow-hidden">
                {/* Optical Prism Alignment Glint */}
                <div className="absolute left-[38%] top-[36%] h-16 w-16 -translate-x-1/2 -translate-y-1/2">
                    <span className="hero-radar-pulse absolute inset-0 rounded-full border border-[#80D000]/55" />
                    <span className="cinemagraph-laser-pulse absolute left-1/2 top-1/2 h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[#80D000] shadow-[0_0_16px_#80D000]" />
                </div>
                <div className="cinemagraph-mist-drift absolute inset-x-[-8%] top-[30%] h-36 rounded-full bg-gradient-to-r from-transparent via-emerald-300/12 to-transparent blur-3xl" />
                <span className="cinemagraph-spark-float absolute left-[62%] top-[44%] h-1 w-1 rounded-full bg-emerald-200/80" />
            </div>
        );
    }

    return null;
}

/**
 * Native WebGL 2.5D Depth-Displacement + Dual-Phase Plotagraph Advection + Cinemagraph FX Stage.
 * Renders an eager/lazy semantic <img> underneath for instant LCP, SEO, reduced-motion,
 * and non-WebGL resilience, then smoothly layers the hardware-accelerated living canvas on top.
 */
export default function LivingPhotoStage({
    src,
    depthSrc = null,
    alt = '',
    preset = 'corridor-laser',
    intensity = 0.72,
    flowStrength = null,
    lowKeyGrade = true,
    priority = false,
    interactive = true,
    showVignette = true,
    showFilmGrain = true,
    className = '',
    imgClassName = '',
    children = null,
}) {
    const containerRef = useRef(null);
    const canvasRef = useRef(null);
    const pointerRef = useRef({
        x: 0,
        y: 0,
        targetX: 0,
        targetY: 0,
        uvX: 0.5,
        uvY: 0.45,
        targetUvX: 0.5,
        targetUvY: 0.45,
    });
    const isVisibleRef = useRef(true);
    const [webglReady, setWebglReady] = useState(false);

    useEffect(() => {
        if (typeof window === 'undefined' || prefersReducedMotion()) {
            setWebglReady(false);
            return undefined;
        }

        const container = containerRef.current;
        const canvas = canvasRef.current;
        if (!container || !canvas || !src) return undefined;

        const gl = canvas.getContext('webgl', {
            alpha: false,
            antialias: false,
            depth: false,
            stencil: false,
            powerPreference: 'default',
            preserveDrawingBuffer: false,
        });

        if (!gl) {
            setWebglReady(false);
            return undefined;
        }

        const compile = (type, source) => {
            const shader = gl.createShader(type);
            if (!shader) return null;
            gl.shaderSource(shader, source);
            gl.compileShader(shader);
            if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
                gl.deleteShader(shader);
                return null;
            }
            return shader;
        };

        const vs = compile(gl.VERTEX_SHADER, VERTEX_SHADER_SRC);
        const fs = compile(gl.FRAGMENT_SHADER, FRAGMENT_SHADER_SRC);
        if (!vs || !fs) return undefined;

        const program = gl.createProgram();
        gl.attachShader(program, vs);
        gl.attachShader(program, fs);
        gl.linkProgram(program);
        if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
            gl.deleteProgram(program);
            gl.deleteShader(vs);
            gl.deleteShader(fs);
            return undefined;
        }

        const posBuffer = gl.createBuffer();
        gl.bindBuffer(gl.ARRAY_BUFFER, posBuffer);
        gl.bufferData(
            gl.ARRAY_BUFFER,
            new Float32Array([-1, -1, 1, -1, -1, 1, -1, 1, 1, -1, 1, 1]),
            gl.STATIC_DRAW
        );

        const uvBuffer = gl.createBuffer();
        gl.bindBuffer(gl.ARRAY_BUFFER, uvBuffer);
        gl.bufferData(
            gl.ARRAY_BUFFER,
            new Float32Array([0, 0, 1, 0, 0, 1, 0, 1, 1, 0, 1, 1]),
            gl.STATIC_DRAW
        );

        const createTexture = () => {
            const tex = gl.createTexture();
            gl.bindTexture(gl.TEXTURE_2D, tex);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
            gl.texImage2D(
                gl.TEXTURE_2D,
                0,
                gl.RGBA,
                1,
                1,
                0,
                gl.RGBA,
                gl.UNSIGNED_BYTE,
                new Uint8Array([4, 18, 13, 255])
            );
            return tex;
        };

        const texImage = createTexture();
        const texDepth = createTexture();

        let disposed = false;
        let imageLoaded = false;
        let hasDepthLoaded = false;
        const imageSize = { w: 1600, h: 900 };

        const mainImg = new Image();
        mainImg.decoding = 'async';
        mainImg.src = src;
        mainImg.onload = () => {
            if (disposed) return;
            imageSize.w = mainImg.naturalWidth || 1600;
            imageSize.h = mainImg.naturalHeight || 900;
            gl.activeTexture(gl.TEXTURE0);
            gl.bindTexture(gl.TEXTURE_2D, texImage);
            gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, mainImg);
            imageLoaded = true;
            setWebglReady(true);
        };

        if (depthSrc) {
            const depthImg = new Image();
            depthImg.decoding = 'async';
            depthImg.src = depthSrc;
            depthImg.onload = () => {
                if (disposed) return;
                gl.activeTexture(gl.TEXTURE1);
                gl.bindTexture(gl.TEXTURE_2D, texDepth);
                gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, depthImg);
                hasDepthLoaded = true;
            };
        }

        const aPos = gl.getAttribLocation(program, 'a_position');
        const aUv = gl.getAttribLocation(program, 'a_texCoord');
        const uImage = gl.getUniformLocation(program, 'u_image');
        const uDepthMap = gl.getUniformLocation(program, 'u_depthMap');
        const uMouse = gl.getUniformLocation(program, 'u_mouse');
        const uCursorUv = gl.getUniformLocation(program, 'u_cursorUv');
        const uResolution = gl.getUniformLocation(program, 'u_resolution');
        const uImageRes = gl.getUniformLocation(program, 'u_imageRes');
        const uTime = gl.getUniformLocation(program, 'u_time');
        const uParallax = gl.getUniformLocation(program, 'u_parallax');
        const uFlowStrength = gl.getUniformLocation(program, 'u_flowStrength');
        const uFlowDir = gl.getUniformLocation(program, 'u_flowDir');
        const uHasDepth = gl.getUniformLocation(program, 'u_hasDepth');
        const uLowKeyGrade = gl.getUniformLocation(program, 'u_lowKeyGrade');

        const presetCfg = PRESET_FLOW[preset] || PRESET_FLOW['corridor-laser'];
        const effectiveFlow = flowStrength !== null ? flowStrength : presetCfg.strength;
        const effectiveParallax = 0.026 * Math.max(0.2, Math.min(1.2, intensity));

        const syncSize = () => {
            const rect = container.getBoundingClientRect();
            const dpr = Math.min(window.devicePixelRatio || 1, 1.5);
            const w = Math.max(1, Math.round(rect.width * dpr));
            const h = Math.max(1, Math.round(rect.height * dpr));
            if (canvas.width !== w || canvas.height !== h) {
                canvas.width = w;
                canvas.height = h;
            }
        };

        syncSize();
        const resizeObserver =
            typeof ResizeObserver !== 'undefined' ? new ResizeObserver(syncSize) : null;
        resizeObserver?.observe(container);

        let rafId = null;
        const start = performance.now();

        const renderFrame = (now) => {
            if (disposed) return;
            if (!isVisibleRef.current) {
                rafId = null;
                return;
            }

            if (imageLoaded) {
                const p = pointerRef.current;
                p.x += (p.targetX - p.x) * 0.075;
                p.y += (p.targetY - p.y) * 0.075;
                p.uvX += (p.targetUvX - p.uvX) * 0.085;
                p.uvY += (p.targetUvY - p.uvY) * 0.085;

                gl.viewport(0, 0, canvas.width, canvas.height);
                gl.useProgram(program);

                gl.enableVertexAttribArray(aPos);
                gl.bindBuffer(gl.ARRAY_BUFFER, posBuffer);
                gl.vertexAttribPointer(aPos, 2, gl.FLOAT, false, 0, 0);

                gl.enableVertexAttribArray(aUv);
                gl.bindBuffer(gl.ARRAY_BUFFER, uvBuffer);
                gl.vertexAttribPointer(aUv, 2, gl.FLOAT, false, 0, 0);

                gl.activeTexture(gl.TEXTURE0);
                gl.bindTexture(gl.TEXTURE_2D, texImage);
                gl.uniform1i(uImage, 0);

                gl.activeTexture(gl.TEXTURE1);
                gl.bindTexture(gl.TEXTURE_2D, texDepth);
                gl.uniform1i(uDepthMap, 1);

                gl.uniform2f(uMouse, p.x, p.y);
                gl.uniform2f(uCursorUv, p.uvX, p.uvY);
                gl.uniform2f(uResolution, canvas.width, canvas.height);
                gl.uniform2f(uImageRes, imageSize.w, imageSize.h);
                gl.uniform1f(uTime, (now - start) * 0.001);
                gl.uniform1f(uParallax, effectiveParallax);
                gl.uniform1f(uFlowStrength, effectiveFlow);
                gl.uniform2f(uFlowDir, presetCfg.dir[0], presetCfg.dir[1]);
                gl.uniform1f(uHasDepth, hasDepthLoaded ? 1.0 : 0.0);
                gl.uniform1f(uLowKeyGrade, lowKeyGrade ? 1.0 : 0.0);

                gl.drawArrays(gl.TRIANGLES, 0, 6);
            }

            rafId = window.requestAnimationFrame(renderFrame);
        };

        const startLoop = () => {
            if (rafId === null && !disposed && isVisibleRef.current) {
                rafId = window.requestAnimationFrame(renderFrame);
            }
        };

        let intersectionObserver = null;
        if (typeof IntersectionObserver !== 'undefined') {
            intersectionObserver = new IntersectionObserver(
                (entries) => {
                    const entry = entries[0];
                    isVisibleRef.current = Boolean(entry?.isIntersecting);
                    if (isVisibleRef.current) {
                        startLoop();
                    } else if (rafId !== null) {
                        window.cancelAnimationFrame(rafId);
                        rafId = null;
                    }
                },
                { rootMargin: '120px 0px' }
            );
            intersectionObserver.observe(container);
        }

        startLoop();

        return () => {
            disposed = true;
            if (rafId !== null) window.cancelAnimationFrame(rafId);
            resizeObserver?.disconnect();
            intersectionObserver?.disconnect();
            gl.deleteTexture(texImage);
            gl.deleteTexture(texDepth);
            gl.deleteBuffer(posBuffer);
            gl.deleteBuffer(uvBuffer);
            gl.deleteProgram(program);
            gl.deleteShader(vs);
            gl.deleteShader(fs);
        };
    }, [src, depthSrc, preset, intensity, flowStrength, lowKeyGrade]);

    const handlePointerMove = (event) => {
        if (!interactive) return;
        const rect = containerRef.current?.getBoundingClientRect();
        if (!rect || rect.width <= 0 || rect.height <= 0) return;
        const normX = (event.clientX - rect.left) / rect.width;
        const normY = (event.clientY - rect.top) / rect.height;
        pointerRef.current.targetX = (normX - 0.5) * 2;
        pointerRef.current.targetY = (0.5 - normY) * 2;
        pointerRef.current.targetUvX = normX;
        pointerRef.current.targetUvY = normY;
    };

    const handlePointerLeave = () => {
        pointerRef.current.targetX = 0;
        pointerRef.current.targetY = 0;
        pointerRef.current.targetUvX = 0.5;
        pointerRef.current.targetUvY = 0.45;
    };

    return (
        <div
            ref={containerRef}
            onPointerMove={handlePointerMove}
            onPointerLeave={handlePointerLeave}
            className={`relative overflow-hidden bg-[#04120D] ${className}`}
        >
            {/* Semantic Base Photo (Instant LCP, SEO, Reduced-Motion & Non-WebGL Fallback) */}
            <img
                src={src}
                alt={alt}
                loading={priority ? 'eager' : 'lazy'}
                decoding={priority ? 'sync' : 'async'}
                {...(priority ? { fetchpriority: 'high' } : {})}
                aria-hidden={alt === '' ? 'true' : undefined}
                className={`h-full w-full object-cover ${
                    lowKeyGrade ? 'brightness-[0.86] contrast-[1.08]' : ''
                } ${imgClassName}`}
            />

            {/* Native WebGL Depth + Dual-Phase Plotagraph Canvas */}
            <canvas
                ref={canvasRef}
                aria-hidden="true"
                className={`pointer-events-none absolute inset-0 h-full w-full transition-opacity duration-700 ${
                    webglReady ? 'opacity-100' : 'opacity-0'
                }`}
            />

            {/* Localized Cinemagraph Motion Overlay */}
            <CinemagraphOverlay preset={preset} />

            {/* Subtle Low-Key Vignette & Studio Grain */}
            {showVignette && (
                <div
                    aria-hidden="true"
                    className="lowkey-studio-vignette pointer-events-none absolute inset-0 z-10"
                />
            )}
            {showFilmGrain && (
                <div
                    aria-hidden="true"
                    className="lowkey-film-grain pointer-events-none absolute inset-0 z-10 opacity-40 mix-blend-overlay"
                />
            )}

            {/* Foreground Slot */}
            {children && <div className="relative z-20 h-full w-full">{children}</div>}
        </div>
    );
}
