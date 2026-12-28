/**
 * Zero-dependency, DPR-scaled HTML5 Canvas Engine powering 4 New Year animations
 * tuned for both Track My Survey's Light (#F8FAF9) and Dark (#04120D) themes:
 *   1. Multi-style Fireworks (Chrysanthemum, Golden Willow, Emerald-Gold Dual-Ring)
 *   2. 3D Tumbling Foil Confetti & Star Ribbons
 *   3. Interactive Golden-Emerald Sparkler Cursor Trail
 *   4. Rising Glowing Sky Lanterns & Golden Bokeh
 */

const DARK_FIREWORK_COLORS = [
    '#FFD166',
    '#50B000',
    '#34D399',
    '#F59E0B',
    '#FB7185',
    '#38BDF8',
    '#C084FC',
    '#FEF08A',
];

const LIGHT_FIREWORK_COLORS = [
    '#D97706',
    '#439600',
    '#059669',
    '#E11D48',
    '#7C3AED',
    '#0284C7',
    '#EA580C',
    '#B45309',
];

const CONFETTI_COLORS_DARK = [
    '#FDE047',
    '#F59E0B',
    '#50B000',
    '#34D399',
    '#FB7185',
    '#38BDF8',
    '#FFFFFF',
];

const CONFETTI_COLORS_LIGHT = [
    '#D97706',
    '#F59E0B',
    '#50B000',
    '#10B981',
    '#E11D48',
    '#0284C7',
    '#7C3AED',
];

function rand(min, max) {
    return min + Math.random() * (max - min);
}

function pick(arr) {
    return arr[Math.floor(Math.random() * arr.length)];
}

function drawFourPointStar(ctx, x, y, outerR, innerR) {
    ctx.beginPath();
    for (let i = 0; i < 8; i += 1) {
        const angle = (i * Math.PI) / 4;
        const r = i % 2 === 0 ? outerR : innerR;
        const px = x + Math.cos(angle) * r;
        const py = y + Math.sin(angle) * r;
        if (i === 0) ctx.moveTo(px, py);
        else ctx.lineTo(px, py);
    }
    ctx.closePath();
    ctx.fill();
}

export function createNewYearCanvasEngine(canvas, initialConfig = {}) {
    if (!canvas) return null;
    const ctx = canvas.getContext('2d', { alpha: true });
    if (!ctx) return null;

    let width = window.innerWidth;
    let height = window.innerHeight;
    let isMobile = width < 768;
    let isDark = Boolean(initialConfig.isDark);
    let enabled = initialConfig.enabled !== false;
    let effects = {
        fireworks: true,
        confetti: true,
        sparkler: true,
        lanterns: true,
        ...(initialConfig.effects || {}),
    };

    const rockets = [];
    const sparks = [];
    const confetti = [];
    const cursorSparks = [];
    const lanterns = [];
    const bokehOrbs = [];

    let rafId = null;
    let lastTime = 0;
    let elapsed = 0;
    let nextFireworkAt = 1.2;
    let nextAmbientConfettiAt = 0.8;
    let burstStyleIdx = 0;
    let lastPointerX = null;
    let lastPointerY = null;
    let destroyed = false;

    const getLimits = () => ({
        maxSparks: isMobile ? 160 : 380,
        maxConfetti: isMobile ? 70 : 165,
        maxCursorSparks: 70,
        lanternCount: isMobile ? 4 : 8,
        bokehCount: isMobile ? 7 : 13,
    });

    const spawnMarginX = () => {
        // Keep ambient lanterns softly framing the outer sides rather than center text
        if (Math.random() < 0.5) {
            return rand(width * 0.03, width * (isMobile ? 0.28 : 0.22));
        }
        return rand(width * (isMobile ? 0.72 : 0.78), width * 0.97);
    };

    const createLantern = (randomY = true) => ({
        x: spawnMarginX(),
        y: randomY ? rand(height * 0.08, height * 1.05) : height + rand(25, 90),
        size: rand(isMobile ? 10 : 13, isMobile ? 15 : 20),
        vy: rand(-0.26, -0.52),
        swayAmp: rand(0.18, 0.45),
        swaySpeed: rand(0.6, 1.3),
        phase: rand(0, Math.PI * 2),
        flickerSpeed: rand(3.5, 6.5),
        alpha: rand(0.45, 0.82),
    });

    const createBokeh = (randomY = true) => ({
        x: rand(0, width),
        y: randomY ? rand(0, height) : height + rand(10, 60),
        r: rand(2.2, isMobile ? 5.5 : 8.5),
        vy: rand(-0.15, -0.38),
        vx: rand(-0.12, 0.12),
        phase: rand(0, Math.PI * 2),
        hue: Math.random() < 0.65 ? 'gold' : 'emerald',
        alpha: rand(0.14, 0.34),
    });

    const syncAmbientPools = () => {
        const { lanternCount, bokehCount } = getLimits();
        while (lanterns.length < lanternCount) {
            lanterns.push(createLantern(true));
        }
        if (lanterns.length > lanternCount) {
            lanterns.length = lanternCount;
        }
        while (bokehOrbs.length < bokehCount) {
            bokehOrbs.push(createBokeh(true));
        }
        if (bokehOrbs.length > bokehCount) {
            bokehOrbs.length = bokehCount;
        }
    };

    const resize = () => {
        width = window.innerWidth;
        height = window.innerHeight;
        isMobile = width < 768;
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.floor(width * dpr);
        canvas.height = Math.floor(height * dpr);
        canvas.style.width = `${width}px`;
        canvas.style.height = `${height}px`;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        syncAmbientPools();
    };

    // ------------------------------------------------------------------
    // ANIMATION #1: MULTI-STYLE FIREWORKS
    // ------------------------------------------------------------------
    const detonateRocket = (rocket) => {
        const { maxSparks } = getLimits();
        const palette = isDark ? DARK_FIREWORK_COLORS : LIGHT_FIREWORK_COLORS;
        const primary = rocket.color || pick(palette);
        const secondary = pick(palette);
        const style = rocket.style;

        if (style === 'dualRing') {
            const innerCount = isMobile ? 14 : 22;
            const outerCount = isMobile ? 18 : 30;
            const emeraldColor = isDark ? '#34D399' : '#439600';
            const goldColor = isDark ? '#FFD166' : '#D97706';

            for (let i = 0; i < innerCount && sparks.length < maxSparks; i += 1) {
                const angle = (Math.PI * 2 * i) / innerCount + rand(-0.04, 0.04);
                const speed = rand(1.9, 2.5);
                sparks.push({
                    x: rocket.x,
                    y: rocket.y,
                    px: rocket.x,
                    py: rocket.y,
                    vx: Math.cos(angle) * speed,
                    vy: Math.sin(angle) * speed,
                    gravity: 0.032,
                    drag: 0.968,
                    life: 1,
                    decay: rand(0.015, 0.022),
                    size: rand(1.8, 2.7),
                    color: emeraldColor,
                    twinkle: true,
                    star: i % 4 === 0,
                });
            }

            for (let i = 0; i < outerCount && sparks.length < maxSparks; i += 1) {
                const angle = (Math.PI * 2 * i) / outerCount + rand(-0.04, 0.04);
                const speed = rand(3.3, 4.4);
                sparks.push({
                    x: rocket.x,
                    y: rocket.y,
                    px: rocket.x,
                    py: rocket.y,
                    vx: Math.cos(angle) * speed,
                    vy: Math.sin(angle) * speed,
                    gravity: 0.038,
                    drag: 0.966,
                    life: 1,
                    decay: rand(0.013, 0.019),
                    size: rand(2.0, 3.0),
                    color: goldColor,
                    twinkle: true,
                    star: i % 5 === 0,
                });
            }
            return;
        }

        if (style === 'willow') {
            const count = isMobile ? 22 : 42;
            const willowGold = isDark ? '#FDE047' : '#D97706';
            const willowAmber = isDark ? '#F59E0B' : '#B45309';

            for (let i = 0; i < count && sparks.length < maxSparks; i += 1) {
                const angle = rand(0, Math.PI * 2);
                const speed = rand(1.2, 4.1);
                sparks.push({
                    x: rocket.x,
                    y: rocket.y,
                    px: rocket.x,
                    py: rocket.y,
                    vx: Math.cos(angle) * speed,
                    vy: Math.sin(angle) * speed - 0.5,
                    gravity: 0.062,
                    drag: 0.976,
                    life: 1,
                    decay: rand(0.009, 0.015),
                    size: rand(1.6, 2.5),
                    color: i % 3 === 0 ? willowAmber : willowGold,
                    twinkle: true,
                    star: false,
                });
            }
            return;
        }

        // Chrysanthemum radial starlight burst
        const count = isMobile ? 24 : 46;
        for (let i = 0; i < count && sparks.length < maxSparks; i += 1) {
            const angle = (Math.PI * 2 * i) / count + rand(-0.08, 0.08);
            const speed = rand(1.6, 4.8);
            sparks.push({
                x: rocket.x,
                y: rocket.y,
                px: rocket.x,
                py: rocket.y,
                vx: Math.cos(angle) * speed,
                vy: Math.sin(angle) * speed,
                gravity: 0.044,
                drag: 0.962,
                life: 1,
                decay: rand(0.014, 0.022),
                size: rand(1.8, 3.0),
                color: i % 3 === 0 ? secondary : primary,
                twinkle: Math.random() < 0.65,
                star: i % 6 === 0,
            });
        }
    };

    const launchFirework = (targetX = null, targetY = null) => {
        if (destroyed) return;
        const palette = isDark ? DARK_FIREWORK_COLORS : LIGHT_FIREWORK_COLORS;
        const styles = ['dualRing', 'chrysanthemum', 'willow'];
        const style = styles[burstStyleIdx % styles.length];
        burstStyleIdx += 1;

        let tx = targetX;
        if (tx === null) {
            // Bias auto-launches toward upper left & right sky bands so center copy stays clear
            const leftBand = Math.random() < 0.5;
            tx = leftBand
                ? rand(width * 0.1, width * 0.34)
                : rand(width * 0.66, width * 0.9);
        }
        const ty = targetY !== null ? targetY : rand(height * 0.13, height * 0.38);
        const startX = tx + rand(-width * 0.07, width * 0.07);
        const startY = height + 10;

        const travelFrames = rand(30, 42);
        const vx = (tx - startX) / travelFrames;
        const vy = (ty - startY) / travelFrames;

        rockets.push({
            x: startX,
            y: startY,
            tx,
            ty,
            vx,
            vy,
            color: pick(palette),
            style,
            trail: [],
            age: 0,
            maxAge: travelFrames,
        });
    };

    const launchFireworkVolley = () => {
        const positions = isMobile
            ? [
                [0.24, 0.22],
                [0.76, 0.2],
                [0.5, 0.16],
            ]
            : [
                [0.18, 0.24],
                [0.82, 0.22],
                [0.36, 0.17],
                [0.64, 0.18],
                [0.5, 0.14],
            ];

        positions.forEach(([rx, ry], idx) => {
            window.setTimeout(() => {
                if (!destroyed && enabled) {
                    launchFirework(width * rx, height * ry);
                }
            }, idx * 240);
        });
    };

    // ------------------------------------------------------------------
    // ANIMATION #2: 3D TUMBLING FOIL CONFETTI & STAR RIBBONS
    // ------------------------------------------------------------------
    const spawnConfettiPiece = (originX, originY, vx, vy) => {
        const { maxConfetti } = getLimits();
        if (confetti.length >= maxConfetti) return;
        const colors = isDark ? CONFETTI_COLORS_DARK : CONFETTI_COLORS_LIGHT;
        const shapes = ['foil', 'foil', 'ribbon', 'star'];

        confetti.push({
            x: originX,
            y: originY,
            vx,
            vy,
            w: rand(6, 10.5),
            h: rand(3.5, 6.5),
            color: pick(colors),
            shape: pick(shapes),
            rotation: rand(0, Math.PI * 2),
            rotationSpeed: rand(-0.14, 0.14),
            tilt: rand(0, Math.PI * 2),
            tiltSpeed: rand(0.08, 0.19),
            swayPhase: rand(0, Math.PI * 2),
            life: 1,
            decay: rand(0.0042, 0.0075),
        });
    };

    const launchConfettiCannon = (intensity = 1) => {
        if (destroyed) return;
        const perSide = Math.round((isMobile ? 22 : 42) * intensity);

        // Left cannon
        for (let i = 0; i < perSide; i += 1) {
            const angle = rand(-Math.PI * 0.44, -Math.PI * 0.18);
            const speed = rand(6.5, isMobile ? 11.5 : 14.5);
            spawnConfettiPiece(
                width * 0.04,
                height * 0.92,
                Math.cos(angle) * speed,
                Math.sin(angle) * speed
            );
        }

        // Right cannon
        for (let i = 0; i < perSide; i += 1) {
            const angle = rand(-Math.PI * 0.82, -Math.PI * 0.56);
            const speed = rand(6.5, isMobile ? 11.5 : 14.5);
            spawnConfettiPiece(
                width * 0.96,
                height * 0.92,
                Math.cos(angle) * speed,
                Math.sin(angle) * speed
            );
        }
    };

    const launchGrandFinale = () => {
        if (destroyed || !enabled) return;
        launchFireworkVolley();
        launchConfettiCannon(1.15);
    };

    // ------------------------------------------------------------------
    // ANIMATION #3: GOLDEN-EMERALD SPARKLER CURSOR TRAIL
    // ------------------------------------------------------------------
    const handlePointerMove = (e) => {
        if (destroyed || !enabled || !effects.sparkler || isMobile) return;
        if (e.pointerType && e.pointerType === 'touch') return;

        const x = e.clientX;
        const y = e.clientY;

        if (lastPointerX !== null && lastPointerY !== null) {
            const dx = x - lastPointerX;
            const dy = y - lastPointerY;
            const dist = Math.hypot(dx, dy);
            if (dist < 6) return;

            const { maxCursorSparks } = getLimits();
            const count = Math.min(4, Math.max(1, Math.floor(dist / 14)));
            for (let i = 0; i < count && cursorSparks.length < maxCursorSparks; i += 1) {
                const spread = rand(0, Math.PI * 2);
                const spd = rand(0.45, 1.85);
                cursorSparks.push({
                    x: x + rand(-3, 3),
                    y: y + rand(-3, 3),
                    vx: Math.cos(spread) * spd - dx * 0.03,
                    vy: Math.sin(spread) * spd - dy * 0.03,
                    life: 1,
                    decay: rand(0.036, 0.06),
                    size: rand(1.4, 2.8),
                    tone: Math.random() < 0.72 ? 'gold' : 'emerald',
                    star: Math.random() < 0.3,
                });
            }
        }

        lastPointerX = x;
        lastPointerY = y;
    };

    // ------------------------------------------------------------------
    // UNIFIED 60FPS RENDER LOOP
    // ------------------------------------------------------------------
    const tick = (now) => {
        if (destroyed) return;
        rafId = window.requestAnimationFrame(tick);

        if (document.hidden) {
            lastTime = now;
            return;
        }

        const dtMs = lastTime ? Math.min(40, now - lastTime) : 16.67;
        lastTime = now;
        const dt = dtMs / 16.67; // normalized to 60fps
        elapsed += dtMs / 1000;

        ctx.clearRect(0, 0, width, height);

        if (!enabled) {
            return;
        }

        // 1. Auto-schedule gentle Fireworks & Ambient Foil Confetti
        if (effects.fireworks && elapsed >= nextFireworkAt) {
            launchFirework();
            nextFireworkAt = elapsed + rand(isMobile ? 4.8 : 3.4, isMobile ? 7.2 : 5.6);
        }

        if (effects.confetti && elapsed >= nextAmbientConfettiAt) {
            spawnConfettiPiece(
                rand(width * 0.04, width * 0.96),
                -10,
                rand(-0.55, 0.55),
                rand(0.9, 1.8)
            );
            nextAmbientConfettiAt = elapsed + rand(isMobile ? 1.5 : 0.85, isMobile ? 2.4 : 1.45);
        }

        // 2. Render Layer A: Rising Golden Bokeh & Glowing Sky Lanterns (background depth)
        if (effects.lanterns) {
            for (let i = 0; i < bokehOrbs.length; i += 1) {
                const orb = bokehOrbs[i];
                orb.y += orb.vy * dt;
                orb.x += (orb.vx + Math.sin(elapsed * 0.8 + orb.phase) * 0.14) * dt;
                if (orb.y < -20) {
                    orb.y = height + 20;
                    orb.x = rand(0, width);
                }

                const pulse = 0.75 + 0.25 * Math.sin(elapsed * 1.8 + orb.phase);
                const alpha = orb.alpha * pulse * (isDark ? 1 : 0.85);
                const rgb =
                    orb.hue === 'gold'
                        ? isDark
                            ? '253, 224, 71'
                            : '217, 119, 6'
                        : isDark
                            ? '52, 211, 153'
                            : '80, 176, 0';

                const grad = ctx.createRadialGradient(orb.x, orb.y, 0, orb.x, orb.y, orb.r * 2.2);
                grad.addColorStop(0, `rgba(${rgb}, ${alpha.toFixed(3)})`);
                grad.addColorStop(1, `rgba(${rgb}, 0)`);
                ctx.fillStyle = grad;
                ctx.beginPath();
                ctx.arc(orb.x, orb.y, orb.r * 2.2, 0, Math.PI * 2);
                ctx.fill();
            }

            for (let i = 0; i < lanterns.length; i += 1) {
                const l = lanterns[i];
                l.y += l.vy * dt;
                l.x += Math.sin(elapsed * l.swaySpeed + l.phase) * l.swayAmp * dt;
                if (l.y < -l.size * 3) {
                    Object.assign(l, createLantern(false));
                }

                const flicker = 0.88 + 0.12 * Math.sin(elapsed * l.flickerSpeed + l.phase);
                const glowR = l.size * 2.5;
                const halo = ctx.createRadialGradient(l.x, l.y, l.size * 0.15, l.x, l.y, glowR);
                if (isDark) {
                    halo.addColorStop(0, `rgba(254, 240, 138, ${(0.34 * l.alpha * flicker).toFixed(3)})`);
                    halo.addColorStop(0.5, `rgba(245, 158, 11, ${(0.14 * l.alpha * flicker).toFixed(3)})`);
                    halo.addColorStop(1, 'rgba(245, 158, 11, 0)');
                } else {
                    halo.addColorStop(0, `rgba(245, 158, 11, ${(0.22 * l.alpha * flicker).toFixed(3)})`);
                    halo.addColorStop(0.55, `rgba(217, 119, 6, ${(0.09 * l.alpha * flicker).toFixed(3)})`);
                    halo.addColorStop(1, 'rgba(217, 119, 6, 0)');
                }
                ctx.fillStyle = halo;
                ctx.beginPath();
                ctx.arc(l.x, l.y, glowR, 0, Math.PI * 2);
                ctx.fill();

                // Tapered warm paper lantern silhouette
                ctx.save();
                ctx.translate(l.x, l.y);
                ctx.rotate(Math.sin(elapsed * l.swaySpeed + l.phase) * 0.06);
                const wTop = l.size * 0.62;
                const wBot = l.size * 0.38;
                const hHalf = l.size * 0.72;

                const bodyGrad = ctx.createLinearGradient(0, -hHalf, 0, hHalf);
                if (isDark) {
                    bodyGrad.addColorStop(0, `rgba(245, 158, 11, ${(0.72 * l.alpha).toFixed(3)})`);
                    bodyGrad.addColorStop(0.65, `rgba(251, 191, 36, ${(0.88 * l.alpha * flicker).toFixed(3)})`);
                    bodyGrad.addColorStop(1, `rgba(254, 249, 195, ${(0.95 * l.alpha * flicker).toFixed(3)})`);
                } else {
                    bodyGrad.addColorStop(0, `rgba(217, 119, 6, ${(0.56 * l.alpha).toFixed(3)})`);
                    bodyGrad.addColorStop(0.65, `rgba(245, 158, 11, ${(0.72 * l.alpha * flicker).toFixed(3)})`);
                    bodyGrad.addColorStop(1, `rgba(254, 240, 138, ${(0.88 * l.alpha * flicker).toFixed(3)})`);
                }

                ctx.fillStyle = bodyGrad;
                ctx.beginPath();
                ctx.moveTo(-wTop, -hHalf * 0.65);
                ctx.quadraticCurveTo(0, -hHalf * 1.15, wTop, -hHalf * 0.65);
                ctx.lineTo(wBot, hHalf);
                ctx.lineTo(-wBot, hHalf);
                ctx.closePath();
                ctx.fill();

                // Warm inner flame dot
                ctx.fillStyle = `rgba(255, 251, 235, ${(0.9 * l.alpha * flicker).toFixed(3)})`;
                ctx.beginPath();
                ctx.arc(0, hHalf * 0.45, Math.max(1.5, l.size * 0.14), 0, Math.PI * 2);
                ctx.fill();
                ctx.restore();
            }
        }

        // 3. Render Layer B: Fireworks Rockets & Burst Sparks
        ctx.save();
        if (isDark) {
            ctx.globalCompositeOperation = 'lighter';
        }

        for (let i = rockets.length - 1; i >= 0; i -= 1) {
            const r = rockets[i];
            r.trail.push({ x: r.x, y: r.y });
            if (r.trail.length > 7) r.trail.shift();

            r.x += r.vx * dt;
            r.y += r.vy * dt;
            r.age += dt;

            // Draw rocket streak
            if (r.trail.length > 1) {
                for (let t = 1; t < r.trail.length; t += 1) {
                    const ratio = t / r.trail.length;
                    ctx.strokeStyle = r.color;
                    ctx.globalAlpha = ratio * (isDark ? 0.85 : 0.72);
                    ctx.lineWidth = ratio * 2.4;
                    ctx.beginPath();
                    ctx.moveTo(r.trail[t - 1].x, r.trail[t - 1].y);
                    ctx.lineTo(r.trail[t].x, r.trail[t].y);
                    ctx.stroke();
                }
            }

            // Bright tip
            ctx.globalAlpha = 0.95;
            ctx.fillStyle = isDark ? '#FFFBEB' : r.color;
            ctx.beginPath();
            ctx.arc(r.x, r.y, 2.3, 0, Math.PI * 2);
            ctx.fill();

            if (r.age >= r.maxAge || r.y <= r.ty) {
                detonateRocket(r);
                rockets.splice(i, 1);
            }
        }

        for (let i = sparks.length - 1; i >= 0; i -= 1) {
            const s = sparks[i];
            s.px = s.x;
            s.py = s.y;
            s.vx *= Math.pow(s.drag, dt);
            s.vy = s.vy * Math.pow(s.drag, dt) + s.gravity * dt;
            s.x += s.vx * dt;
            s.y += s.vy * dt;
            s.life -= s.decay * dt;

            if (s.life <= 0) {
                sparks.splice(i, 1);
                continue;
            }

            const twinkleFactor =
                s.twinkle && s.life < 0.45 ? (Math.sin(elapsed * 32 + i) > -0.2 ? 1 : 0.25) : 1;
            const alpha = Math.max(0, Math.min(1, s.life * twinkleFactor));

            ctx.globalAlpha = alpha * (isDark ? 0.92 : 0.85);
            ctx.strokeStyle = s.color;
            ctx.lineWidth = Math.max(1, s.size * s.life);
            ctx.lineCap = 'round';
            ctx.beginPath();
            ctx.moveTo(s.px, s.py);
            ctx.lineTo(s.x, s.y);
            ctx.stroke();

            if (s.star && s.life > 0.35) {
                ctx.fillStyle = isDark ? '#FFFBEB' : s.color;
                ctx.globalAlpha = alpha * 0.95;
                drawFourPointStar(ctx, s.x, s.y, s.size * 1.9, s.size * 0.5);
            }
        }
        ctx.restore();

        // 4. Render Layer C: 3D Tumbling Foil Confetti & Star Ribbons
        for (let i = confetti.length - 1; i >= 0; i -= 1) {
            const c = confetti[i];
            c.vx *= Math.pow(0.985, dt);
            c.vy = Math.min(4.2, c.vy * Math.pow(0.986, dt) + 0.085 * dt);
            c.x += (c.vx + Math.sin(elapsed * 3 + c.swayPhase) * 0.45) * dt;
            c.y += c.vy * dt;
            c.rotation += c.rotationSpeed * dt;
            c.tilt += c.tiltSpeed * dt;
            c.life -= c.decay * dt;

            if (c.life <= 0 || c.y > height + 30) {
                confetti.splice(i, 1);
                continue;
            }

            const cosTilt = Math.cos(c.tilt);
            const alpha = Math.min(1, c.life * 1.4) * (isDark ? 0.92 : 0.86);

            ctx.save();
            ctx.translate(c.x, c.y);
            ctx.rotate(c.rotation);
            ctx.globalAlpha = alpha;
            ctx.fillStyle = c.color;

            if (c.shape === 'star') {
                const s = c.w * 0.52;
                drawFourPointStar(ctx, 0, 0, s, s * 0.36);
            } else if (c.shape === 'ribbon') {
                ctx.strokeStyle = c.color;
                ctx.lineWidth = 2.1;
                ctx.lineCap = 'round';
                ctx.beginPath();
                ctx.moveTo(-c.w * 0.7, -2);
                ctx.quadraticCurveTo(0, cosTilt * 5.5, c.w * 0.7, 2);
                ctx.stroke();
            } else {
                // 3D tumbling foil piece with metallic specular flash when edge-on
                const rw = Math.max(1.2, Math.abs(cosTilt) * c.w);
                ctx.fillRect(-rw / 2, -c.h / 2, rw, c.h);
                if (Math.abs(cosTilt) < 0.28) {
                    ctx.fillStyle = 'rgba(255, 255, 255, 0.75)';
                    ctx.fillRect(-rw / 2, -c.h / 2, rw, c.h);
                }
            }
            ctx.restore();
        }

        // 5. Render Layer D: Interactive Golden-Emerald Sparkler Cursor Trail
        if (cursorSparks.length > 0) {
            ctx.save();
            if (isDark) ctx.globalCompositeOperation = 'lighter';

            for (let i = cursorSparks.length - 1; i >= 0; i -= 1) {
                const sp = cursorSparks[i];
                sp.vx *= Math.pow(0.95, dt);
                sp.vy = sp.vy * Math.pow(0.95, dt) + 0.045 * dt;
                sp.x += sp.vx * dt;
                sp.y += sp.vy * dt;
                sp.life -= sp.decay * dt;

                if (sp.life <= 0) {
                    cursorSparks.splice(i, 1);
                    continue;
                }

                const alpha = Math.max(0, Math.min(1, sp.life));
                const color =
                    sp.tone === 'emerald'
                        ? isDark
                            ? '#34D399'
                            : '#50B000'
                        : sp.life > 0.6
                            ? isDark
                                ? '#FFFBEB'
                                : '#D97706'
                            : '#F59E0B';

                ctx.globalAlpha = alpha * (isDark ? 0.92 : 0.85);
                ctx.fillStyle = color;

                if (sp.star) {
                    drawFourPointStar(ctx, sp.x, sp.y, sp.size * 2.1 * sp.life, sp.size * 0.55 * sp.life);
                } else {
                    ctx.beginPath();
                    ctx.arc(sp.x, sp.y, Math.max(0.8, sp.size * sp.life), 0, Math.PI * 2);
                    ctx.fill();
                }
            }
            ctx.restore();
        }
    };

    const handleVisibilityChange = () => {
        if (!document.hidden) {
            lastTime = performance.now();
        }
    };

    resize();
    window.addEventListener('resize', resize, { passive: true });
    window.addEventListener('pointermove', handlePointerMove, { passive: true });
    document.addEventListener('visibilitychange', handleVisibilityChange);
    rafId = window.requestAnimationFrame(tick);

    return {
        updateConfig(nextConfig = {}) {
            if (typeof nextConfig.isDark === 'boolean') isDark = nextConfig.isDark;
            if (typeof nextConfig.enabled === 'boolean') {
                enabled = nextConfig.enabled;
                if (!enabled) {
                    rockets.length = 0;
                    sparks.length = 0;
                    confetti.length = 0;
                    cursorSparks.length = 0;
                    ctx.clearRect(0, 0, width, height);
                }
            }
            if (nextConfig.effects) {
                effects = { ...effects, ...nextConfig.effects };
            }
        },
        launchFirework,
        launchFireworkVolley,
        launchConfettiCannon,
        launchGrandFinale,
        destroy() {
            destroyed = true;
            if (rafId !== null) window.cancelAnimationFrame(rafId);
            window.removeEventListener('resize', resize);
            window.removeEventListener('pointermove', handlePointerMove);
            document.removeEventListener('visibilitychange', handleVisibilityChange);
        },
    };
}
