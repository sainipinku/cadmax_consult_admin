import { useEffect, useRef } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { ThemeProvider, useTheme } from '@/Contexts/ThemeContext';
import { LanguageProvider, useLanguage } from '@/Contexts/LanguageContext';
import HomepageLayout, { useBookDemo } from '@/Layouts/HomepageLayout';
import AdminControlShowcase from '@/Components/Homepage/AdminControlShowcase';
import PublicBrandMark from '@/Components/PublicBrandMark';
import {
    buildHomepageSchema,
    resolveSeoOrigin,
    serializeJsonLd,
} from '@/lib/seoSchema';
import {
    PixelBarPrimitive,
    RollButtonContent,
    ScrambleText,
    SplitHeading,
    Tilt3DCard,
} from '@/Components/PublicMotion';
import {
    gsap,
    ScrollTrigger,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';
import {
    AlertTriangle,
    ArrowRight,
    BarChart3,
    Building2,
    CalendarCheck,
    Camera,
    Car,
    CheckCircle2,
    ClipboardList,
    Compass,
    FileText,
    FolderKanban,
    Globe,
    Layers,
    Map,
    MapPin,
    Navigation,
    PhoneCall,
    ShieldCheck,
    Sparkles,
    Truck,
    Users,
    Workflow,
    Wrench,
} from 'lucide-react';

function HomepageContent() {
    const { isDark } = useTheme();
    const { openDemo } = useBookDemo();
    const { locale, isHindi, copy, localizedPath } = useLanguage();
    const { seo } = usePage().props;
    const t = copy.homepage;
    const origin = resolveSeoOrigin(seo);
    const pageTitle = t.seo.title;
    const pageDescription = t.seo.description;
    const canonical = `${origin}${localizedPath('/homepage')}`;
    const ogImage = `${origin}/images/Logo_1.jpeg`;
    const alternates = seo?.alternates || {};
    const ogLocale = seo?.og_locale || (locale === 'hi' ? 'hi_IN' : 'en_US');
    const ogLocaleAlt = seo?.og_locale_alternate || (locale === 'hi' ? 'en_US' : 'hi_IN');
    const rootRef = useRef(null);

    useEffect(() => {
        if (!rootRef.current || prefersReducedMotion()) return undefined;
        registerPublicGsapPlugins();

        const ctx = gsap.context(() => {
            // 1. Hero Topographic Contours & Ambient Float
            gsap.fromTo(
                '.hero-topo-path',
                { drawSVG: '0%', opacity: 0.15 },
                {
                    drawSVG: '100%',
                    opacity: 1,
                    duration: 1.65,
                    stagger: 0.18,
                    ease: 'power2.out',
                }
            );

            gsap.from('.hero-stagger', {
                y: 14,
                duration: 0.55,
                stagger: 0.06,
                ease: 'power3.out',
                clearProps: 'transform',
            });

            gsap.from('.hero-tile', {
                y: 16,
                scale: 0.96,
                opacity: 0,
                duration: 0.55,
                stagger: 0.07,
                delay: 0.35,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
            });

            gsap.to('.hero-float-card', {
                y: -7,
                duration: 3.1,
                repeat: -1,
                yoyo: true,
                ease: 'sine.inOut',
            });

            gsap.fromTo(
                '.hero-mini-route',
                { drawSVG: '0%' },
                {
                    drawSVG: '100%',
                    duration: 1.8,
                    delay: 0.55,
                    ease: 'power2.inOut',
                }
            );

            // 2. Problem Cards Stagger + Resolution Pill
            gsap.from('.problem-card', {
                y: 28,
                scale: 0.96,
                opacity: 0,
                duration: 0.62,
                stagger: 0.055,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '#problem-grid',
                    start: 'top 84%',
                    once: true,
                },
            });

            gsap.from('.problem-summary-pill', {
                scale: 0.88,
                y: 16,
                opacity: 0,
                duration: 0.65,
                ease: 'back.out(1.6)',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '.problem-summary-pill',
                    start: 'top 90%',
                    once: true,
                },
            });

            // 3. Core Features 9-Module Grid
            gsap.from('.feature-card-item', {
                y: 30,
                scale: 0.96,
                opacity: 0,
                duration: 0.65,
                stagger: 0.06,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '#features-grid',
                    start: 'top 84%',
                    once: true,
                },
            });

            // 4. Workflow 6-Step Grid + Desktop Survey Route MotionPath
            gsap.from('.workflow-step-card', {
                y: 26,
                opacity: 0,
                duration: 0.62,
                stagger: 0.08,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '#workflow-grid',
                    start: 'top 84%',
                    once: true,
                },
            });

            const mm = gsap.matchMedia();
            mm.add('(min-width: 1024px)', () => {
                const routePath = document.querySelector('#workflow-route-path');
                const roverPin = document.querySelector('#workflow-rover-pin');
                if (!routePath || !roverPin) return;

                const routeTl = gsap.timeline({
                    scrollTrigger: {
                        trigger: '#workflow-grid',
                        start: 'top 76%',
                        end: 'bottom 58%',
                        scrub: 0.7,
                    },
                });

                routeTl.fromTo(
                    routePath,
                    { drawSVG: '0%' },
                    { drawSVG: '100%', ease: 'none' },
                    0
                );

                routeTl.to(
                    roverPin,
                    {
                        motionPath: {
                            path: routePath,
                            align: routePath,
                            alignOrigin: [0.5, 0.5],
                            autoRotate: false,
                        },
                        ease: 'none',
                    },
                    0
                );
            });

            // 5. Industries & Why Track My Survey Split Reveal
            gsap.from('.industry-tile', {
                x: -20,
                opacity: 0,
                duration: 0.55,
                stagger: 0.045,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '#industries-grid',
                    start: 'top 85%',
                    once: true,
                },
            });

            gsap.from('.why-card-panel', {
                x: 24,
                opacity: 0,
                duration: 0.68,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '.why-card-panel',
                    start: 'top 84%',
                    once: true,
                },
            });

            gsap.from('.why-reason-item', {
                x: 14,
                opacity: 0,
                duration: 0.45,
                stagger: 0.055,
                ease: 'power2.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '.why-card-panel',
                    start: 'top 80%',
                    once: true,
                },
            });

            // 6. Final CTA Scale & Halo Glow
            gsap.from('.final-cta-card', {
                scale: 0.96,
                y: 26,
                opacity: 0,
                duration: 0.75,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '.final-cta-card',
                    start: 'top 85%',
                    once: true,
                },
            });

            gsap.fromTo(
                '.final-cta-halo',
                { scale: 0.75, opacity: 0.35 },
                {
                    scale: 1.15,
                    opacity: 0.75,
                    duration: 1.4,
                    ease: 'sine.out',
                    scrollTrigger: {
                        trigger: '.final-cta-card',
                        start: 'top 85%',
                        once: true,
                    },
                }
            );

            // 7. Dynamic --scroll-circle-accent Section Hue Shift
            const accentStops = [
                { selector: '#top-hero', color: '#50B000' },
                { selector: '#problem', color: '#16A34A' },
                { selector: '#features', color: '#059669' },
                { selector: '#admin-panel', color: '#0D9488' },
                { selector: '#workflow', color: '#10B981' },
                { selector: '#industries', color: '#65A30D' },
                { selector: '#final-cta', color: '#50B000' },
            ];

            accentStops.forEach(({ selector, color }) => {
                const sectionEl = document.querySelector(selector);
                if (!sectionEl) return;
                ScrollTrigger.create({
                    trigger: sectionEl,
                    start: 'top 55%',
                    end: 'bottom 55%',
                    onEnter: () => document.documentElement.style.setProperty('--scroll-circle-accent', color),
                    onEnterBack: () => document.documentElement.style.setProperty('--scroll-circle-accent', color),
                });
            });
        }, rootRef);

        return () => {
            document.documentElement.style.setProperty('--scroll-circle-accent', '#50B000');
            ctx.revert();
        };
    }, []);

    const problemIcons = [FolderKanban, MapPin, PhoneCall, Truck, ClipboardList, Camera, Layers, AlertTriangle, BarChart3];
    const problems = t.problems.items.map((item, idx) => ({
        ...item,
        icon: problemIcons[idx] || FolderKanban,
    }));

    const featureIcons = [FolderKanban, Map, Navigation, Users, Car, ClipboardList, Camera, ShieldCheck, Globe];
    const coreFeatures = t.features.items.map((item, idx) => ({
        ...item,
        icon: featureIcons[idx] || FolderKanban,
    }));

    const workflowIcons = [FolderKanban, Users, Compass, MapPin, Camera, FileText];
    const workflowSteps = t.workflow.steps.map((item, idx) => ({
        ...item,
        icon: workflowIcons[idx] || FolderKanban,
    }));

    const industryIcons = [Compass, Map, Building2, Navigation, Workflow, Globe, Wrench, Layers, MapPin];
    const industries = t.industries.list.map((name, idx) => ({
        name,
        icon: industryIcons[idx] || Compass,
    }));

    const whyTrackMySurvey = t.why.list;

    const heroTileIcons = [FolderKanban, MapPin, Truck, ShieldCheck];
    const heroTiles = t.hero.tiles.map((tile, idx) => ({
        ...tile,
        icon: heroTileIcons[idx] || FolderKanban,
    }));

    return (
        <>
        <Head title={pageTitle}>
            <meta head-key="description" name="description" content={pageDescription} />
            <meta head-key="robots" name="robots" content="index, follow" />
            <link head-key="canonical" rel="canonical" href={canonical} />
            {alternates.en && <link head-key="hreflang-en" rel="alternate" hrefLang="en" href={alternates.en} />}
            {alternates.hi && <link head-key="hreflang-hi" rel="alternate" hrefLang="hi" href={alternates.hi} />}
            {alternates['x-default'] && <link head-key="hreflang-x-default" rel="alternate" hrefLang="x-default" href={alternates['x-default']} />}
            <meta head-key="og:type" property="og:type" content="website" />
            <meta head-key="og:locale" property="og:locale" content={ogLocale} />
            <meta head-key="og:locale:alternate" property="og:locale:alternate" content={ogLocaleAlt} />
            <meta head-key="og:title" property="og:title" content={pageTitle} />
            <meta head-key="og:description" property="og:description" content={pageDescription} />
            <meta head-key="og:url" property="og:url" content={canonical} />
            <meta head-key="og:image" property="og:image" content={ogImage} />
            <meta head-key="twitter:card" name="twitter:card" content="summary_large_image" />
            <meta head-key="twitter:title" name="twitter:title" content={pageTitle} />
            <meta head-key="twitter:description" name="twitter:description" content={pageDescription} />
            <meta head-key="twitter:image" name="twitter:image" content={ogImage} />
            <script type="application/ld+json" head-key="jsonld-0">
                {serializeJsonLd(buildHomepageSchema(origin, locale))}
            </script>
        </Head>
        <div ref={rootRef} className={isDark ? 'bg-[#04120D] text-white' : 'bg-[#F8FAF9] text-[#06281E]'}>
            {/* ============================================================== */}
            {/* 1. HERO SECTION                                                */}
            {/* ============================================================== */}
            <section
                id="top-hero"
                className={`relative overflow-hidden pt-28 pb-20 lg:pt-36 lg:pb-28 ${
                    isDark
                        ? 'bg-gradient-to-br from-[#04120D] via-[#08241C] to-[#061A13]'
                        : 'bg-gradient-to-br from-[#F8FAF9] via-[#EEF7F1] to-white'
                }`}
            >
                {/* Topographic contour glow & DrawSVG elevation lines */}
                <div className="pointer-events-none absolute inset-0 overflow-hidden">
                    <div className="absolute -top-24 -right-24 h-96 w-96 rounded-full bg-[#50B000]/15 blur-3xl" />
                    <div className="absolute bottom-0 -left-24 h-80 w-80 rounded-full bg-emerald-500/15 blur-3xl" />
                    <svg
                        viewBox="0 0 1200 640"
                        fill="none"
                        className="h-full w-full opacity-25 dark:opacity-20"
                        preserveAspectRatio="xMidYMid slice"
                    >
                        <path
                            className="hero-topo-path"
                            d="M-40 520 C 180 420, 340 560, 560 440 C 780 320, 960 480, 1240 330"
                            stroke="#50B000"
                            strokeWidth="1.35"
                            strokeOpacity="0.45"
                        />
                        <path
                            className="hero-topo-path"
                            d="M-60 420 C 190 310, 390 470, 620 340 C 850 210, 990 360, 1260 220"
                            stroke="#10B981"
                            strokeWidth="1.15"
                            strokeOpacity="0.35"
                        />
                        <path
                            className="hero-topo-path"
                            d="M40 160 C 260 60, 490 220, 740 120 C 960 35, 1080 140, 1260 70"
                            stroke="#50B000"
                            strokeWidth="1"
                            strokeDasharray="6 6"
                            strokeOpacity="0.32"
                        />
                    </svg>
                </div>

                <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="grid items-center gap-12 lg:grid-cols-12">
                        {/* Left Column */}
                        <div className="lg:col-span-7">
                            <div
                                className={`hero-stagger inline-flex flex-wrap items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-bold uppercase tracking-wider ${
                                    isDark
                                        ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                        : 'border-emerald-200 bg-white text-[#3A8400] shadow-sm'
                                }`}
                            >
                                <Sparkles size={14} className="text-[#50B000] dark:text-emerald-400" />
                                {isHindi ? (
                                    <span>{t.hero.badgeBrand}</span>
                                ) : (
                                    <ScrambleText text={t.hero.badgeBrand} trigger="mount" duration={0.7} />
                                )}
                                <span className="opacity-40">|</span>
                                <span className="normal-case font-semibold">
                                    {t.hero.badgeTagline}
                                </span>
                            </div>

                            <SplitHeading
                                as="h1"
                                variant="lines"
                                immediate
                                stagger={0.1}
                                duration={0.9}
                                aria-label={t.hero.h1Aria}
                                className="mt-6 text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl lg:text-6xl"
                            >
                                {t.hero.h1Start}{' '}
                                <span className="bg-gradient-to-r from-[#50B000] via-emerald-500 to-[#80D000] bg-clip-text text-transparent">
                                    {t.hero.h1Highlight}
                                </span>{' '}
                                {t.hero.h1End}
                            </SplitHeading>

                            <p
                                className={`hero-stagger mt-6 text-base leading-relaxed sm:text-lg ${
                                    isDark ? 'text-slate-200' : 'text-[#314A3F]'
                                }`}
                            >
                                {t.hero.p1}
                            </p>

                            <p
                                className={`hero-stagger mt-4 text-sm leading-relaxed sm:text-base ${
                                    isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                }`}
                            >
                                {t.hero.p2}
                            </p>

                            <p
                                className={`hero-stagger mt-4 inline-flex items-center gap-2 text-sm font-semibold sm:text-base ${
                                    isDark ? 'text-emerald-300' : 'text-[#3A8400]'
                                }`}
                            >
                                <CheckCircle2 size={18} className="text-[#50B000] shrink-0" />
                                {t.hero.trustLine}
                            </p>

                            <div className="hero-stagger mt-8 flex flex-wrap items-center gap-4">
                                <div className="animated-funnel-border rounded-2xl p-[1.5px] shadow-xl shadow-emerald-600/20">
                                    <button
                                        type="button"
                                        onClick={openDemo}
                                        className="group sr-cta-sheen inline-flex items-center gap-2.5 rounded-[14px] bg-gradient-to-r from-[#50B000] to-emerald-600 px-7 py-3.5 text-sm font-bold text-white transition-all hover:from-[#439600] hover:to-emerald-500 sm:text-base"
                                    >
                                        <RollButtonContent>
                                            <CalendarCheck size={18} />
                                            <span>{t.hero.primaryCta}</span>
                                        </RollButtonContent>
                                    </button>
                                </div>
                                <a
                                    href="#features"
                                    className={`group sr-cta-sheen inline-flex items-center gap-2 rounded-xl border px-7 py-3.5 text-sm font-bold transition-all sm:text-base ${
                                        isDark
                                            ? 'border-emerald-500/35 bg-white/5 text-white hover:bg-emerald-500/15'
                                            : 'border-emerald-200 bg-white text-[#06281E] shadow-sm hover:border-[#50B000] hover:bg-emerald-50'
                                    }`}
                                >
                                    <span>{t.hero.secondaryCta}</span>
                                    <ArrowRight size={17} className="transition-transform duration-300 group-hover:translate-x-1" />
                                </a>
                            </div>
                        </div>

                        {/* Right Column: Field Operations Control Overview Card */}
                        <div className="lg:col-span-5">
                            <div className="hero-float-card">
                                <Tilt3DCard
                                    maxTilt={5.5}
                                    scaleOnHover={1.012}
                                    glowColor={isDark ? 'rgba(128, 208, 0, 0.16)' : 'rgba(80, 176, 0, 0.14)'}
                                    className={`rounded-3xl border p-6 shadow-2xl ${
                                        isDark
                                            ? 'border-emerald-500/25 bg-[#0A1F17]/95 shadow-black/50'
                                            : 'border-emerald-200 bg-white/95 shadow-emerald-950/10'
                                    }`}
                                >
                                    <div className="flex items-center justify-between border-b pb-4 border-emerald-500/15">
                                        <PublicBrandMark isDark={isDark} size="sm" subtitle={t.hero.cardSubtitle} />
                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-3 py-1 text-xs font-semibold text-[#50B000] dark:text-emerald-300">
                                            <span className="h-2 w-2 rounded-full bg-[#50B000] animate-pulse" />
                                            {isHindi ? t.hero.syncBadge : <ScrambleText text={t.hero.syncBadge} trigger="mount" duration={0.95} />}
                                        </span>
                                    </div>

                                    {/* Mini GPS Route Telemetry Strip */}
                                    <div
                                        className={`mt-4 flex items-center justify-between gap-3 rounded-2xl border px-3.5 py-2.5 ${
                                            isDark
                                                ? 'border-emerald-500/20 bg-[#05150F]'
                                                : 'border-emerald-100 bg-emerald-50/50'
                                        }`}
                                    >
                                        <div className="min-w-0">
                                            <p className="text-[10px] font-bold uppercase tracking-[0.18em] text-[#50B000] dark:text-emerald-400">
                                                {t.hero.coordLabel}
                                            </p>
                                            <ScrambleText
                                                text="28.6139° N • 77.2090° E"
                                                trigger="hover"
                                                className={`block truncate font-mono text-[11px] font-semibold ${
                                                    isDark ? 'text-slate-200' : 'text-[#06281E]'
                                                }`}
                                            />
                                        </div>
                                        <svg viewBox="0 0 120 28" className="h-7 w-28 shrink-0" fill="none" aria-hidden="true">
                                            <path
                                                className="hero-mini-route"
                                                d="M6 21 C 28 6, 48 24, 68 11 C 84 2, 100 18, 114 8"
                                                stroke="#50B000"
                                                strokeWidth="2"
                                                strokeLinecap="round"
                                            />
                                            <circle cx="6" cy="21" r="3" fill="#50B000" />
                                            <circle cx="68" cy="11" r="3" fill="#10B981" />
                                            <circle cx="114" cy="8" r="3.5" fill="#80D000" />
                                        </svg>
                                    </div>

                                    <div className="mt-4 grid grid-cols-2 gap-3">
                                        {heroTiles.map((stat) => (
                                            <div
                                                key={stat.label}
                                                className={`hero-tile rounded-2xl border p-3.5 transition-colors ${
                                                    isDark
                                                        ? 'border-emerald-500/15 bg-[#061711] hover:border-emerald-400/35'
                                                        : 'border-emerald-100 bg-[#F8FAF9] hover:border-[#50B000]/35'
                                                }`}
                                            >
                                                <stat.icon size={18} className="text-[#50B000] dark:text-emerald-400" />
                                                <div className="mt-2 text-xs font-semibold uppercase tracking-wide opacity-70">
                                                    {stat.label}
                                                </div>
                                                <div className="mt-0.5 text-sm font-bold">{stat.value}</div>
                                            </div>
                                        ))}
                                    </div>

                                    <div
                                        className={`mt-5 rounded-2xl border p-4 ${
                                            isDark
                                                ? 'border-emerald-500/20 bg-emerald-950/40'
                                                : 'border-emerald-200 bg-emerald-50/70'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between gap-3">
                                            <div>
                                                <p className="text-xs font-bold uppercase tracking-wider text-[#50B000] dark:text-emerald-400">
                                                    {t.hero.stripTitle}
                                                </p>
                                                <p className={`mt-1 text-xs ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                                                    {t.hero.stripText}
                                                </p>
                                            </div>
                                            <a
                                                href="#admin-panel"
                                                className="group shrink-0 inline-flex items-center gap-1 rounded-xl bg-[#50B000] px-3 py-2 text-xs font-bold text-white transition-colors hover:bg-[#439600]"
                                            >
                                                <span>{t.hero.inspectBtn}</span>
                                                <ArrowRight size={13} className="transition-transform duration-200 group-hover:translate-x-0.5" />
                                            </a>
                                        </div>
                                    </div>
                                </Tilt3DCard>
                            </div>
                        </div>
                    </div>

                    {/* Subtle Scroll Cue Drop */}
                    <div aria-hidden="true" className="mt-10 hidden sm:flex justify-center">
                        <a
                            href="#problem"
                            className="flex flex-col items-center gap-2 text-[10px] font-bold uppercase tracking-[0.26em] opacity-60 transition-opacity hover:opacity-100"
                        >
                            <span>{t.hero.scrollLabel}</span>
                            <span className="relative h-8 w-[2px] overflow-hidden rounded-full bg-emerald-500/20">
                                <span className="sr-scroll-line-inner absolute inset-x-0 top-0 h-full bg-gradient-to-b from-transparent via-[#50B000] to-emerald-400" />
                            </span>
                        </a>
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 2. THE PROBLEM WE SOLVE                                        */}
            {/* ============================================================== */}
            <section
                id="problem"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#061A13]' : 'border-emerald-100 bg-white'
                }`}
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-3xl text-center">
                        <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                            {t.problems.badge}
                        </span>
                        <SplitHeading as="h2" variant="lines" className="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">
                            {t.problems.heading}
                        </SplitHeading>
                        <PixelBarPrimitive className="mt-4" widthClass="w-28" />
                        <p className={`mt-4 text-base leading-relaxed ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                            {t.problems.intro}
                        </p>
                        <p className="mt-4 text-sm font-bold uppercase tracking-wider text-[#50B000] dark:text-emerald-400">
                            {t.problems.subIntro}
                        </p>
                    </div>

                    <div id="problem-grid" className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {problems.map((problem) => (
                            <div key={problem.title} className="problem-card h-full">
                                <Tilt3DCard
                                    maxTilt={4}
                                    scaleOnHover={1.012}
                                    className={`group flex h-full flex-col rounded-2xl border p-6 transition-colors ${
                                        isDark
                                            ? 'border-emerald-500/20 bg-[#0A1F17] hover:border-emerald-400/45'
                                            : 'border-emerald-100 bg-[#F8FAF9] hover:border-[#50B000]/45 hover:bg-white hover:shadow-md'
                                    }`}
                                >
                                    <div className="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-[#50B000]/15 text-[#50B000] transition-transform duration-300 group-hover:scale-110 group-hover:-rotate-3 dark:bg-emerald-500/15 dark:text-emerald-400">
                                        <problem.icon size={21} />
                                    </div>
                                    <h3 className="mt-4 text-base font-bold">{problem.title}</h3>
                                    <p className={`mt-2 text-sm leading-relaxed ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                                        {problem.description}
                                    </p>
                                </Tilt3DCard>
                            </div>
                        ))}
                    </div>

                    <div className="mt-10 text-center">
                        <div
                            className={`problem-summary-pill inline-flex items-center gap-2 rounded-full border px-6 py-2.5 text-sm font-bold ${
                                isDark
                                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                    : 'border-emerald-200 bg-emerald-50 text-[#3A8400]'
                            }`}
                        >
                            <CheckCircle2 size={16} />
                            {t.problems.pill}
                        </div>
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 3. CORE FEATURES (9 MODULES)                                   */}
            {/* ============================================================== */}
            <section
                id="features"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#04120D]' : 'border-emerald-100 bg-[#F8FAF9]'
                }`}
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-3xl text-center">
                        <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                            {t.features.badge}
                        </span>
                        <SplitHeading as="h2" variant="lines" className="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">
                            {t.features.heading}
                        </SplitHeading>
                        <PixelBarPrimitive className="mt-4" widthClass="w-32" />
                    </div>

                    <div id="features-grid" className="mt-14 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                        {coreFeatures.map((feature) => (
                            <div key={feature.number} className="feature-card-item h-full">
                                <Tilt3DCard
                                    maxTilt={4.5}
                                    scaleOnHover={1.012}
                                    className={`group relative flex h-full flex-col overflow-hidden rounded-2xl border p-6 transition-colors ${
                                        isDark
                                            ? 'border-emerald-500/20 bg-[#0A1F17]/90 hover:border-emerald-400/45'
                                            : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/45 hover:shadow-md'
                                    }`}
                                >
                                    <span
                                        aria-hidden="true"
                                        className="sr-outline-num absolute right-4 top-2 text-5xl font-black leading-none tracking-tighter"
                                    >
                                        0{feature.number}
                                    </span>

                                    <div className="relative z-10 flex items-center justify-between gap-3">
                                        <div className="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/20 transition-transform duration-300 group-hover:scale-110 group-hover:rotate-3">
                                            <feature.icon size={21} />
                                        </div>
                                        <span
                                            className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold ${
                                                isDark
                                                    ? 'bg-emerald-500/15 text-emerald-300'
                                                    : 'bg-emerald-50 text-[#3A8400]'
                                            }`}
                                        >
                                            {(feature.number === '2' || feature.number === '3') && (
                                                <span className="h-1.5 w-1.5 rounded-full bg-[#50B000] animate-ping" />
                                            )}
                                            Feature 0{feature.number}
                                        </span>
                                    </div>

                                    <h3 className="relative z-10 mt-5 text-lg font-bold leading-snug">
                                        {feature.number}. {feature.title}
                                    </h3>
                                    <p className={`relative z-10 mt-1.5 text-sm font-medium ${isDark ? 'text-emerald-300' : 'text-[#3A8400]'}`}>
                                        {feature.subtitle}
                                    </p>

                                    <ul className="relative z-10 mt-4 space-y-2 text-sm flex-1">
                                        {feature.bullets.map((bullet) => (
                                            <li
                                                key={bullet}
                                                className={`flex items-start gap-2.5 ${
                                                    isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                }`}
                                            >
                                                <CheckCircle2
                                                    size={15}
                                                    className="mt-0.5 shrink-0 text-[#50B000] dark:text-emerald-400"
                                                />
                                                <span>{bullet}</span>
                                            </li>
                                        ))}
                                    </ul>

                                    {feature.note && (
                                        <p
                                            className={`relative z-10 mt-4 rounded-xl border p-3 text-xs leading-relaxed ${
                                                isDark
                                                    ? 'border-amber-500/25 bg-amber-500/10 text-amber-200'
                                                    : 'border-amber-200 bg-amber-50 text-amber-900'
                                            }`}
                                        >
                                            {feature.note}
                                        </p>
                                    )}
                                </Tilt3DCard>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 4. ADMIN PANEL PURPOSE & LIVE MODULES SHOWCASE                 */}
            {/* ============================================================== */}
            <AdminControlShowcase onOpenDemo={openDemo} />

            {/* ============================================================== */}
            {/* 5. HOW TRACK MY SURVEY WORKS                                   */}
            {/* ============================================================== */}
            <section
                id="workflow"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#04120D]' : 'border-emerald-100 bg-[#F8FAF9]'
                }`}
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-3xl text-center">
                        <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                            {t.workflow.badge}
                        </span>
                        <SplitHeading as="h2" variant="lines" className="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">
                            {t.workflow.heading}
                        </SplitHeading>
                        <PixelBarPrimitive className="mt-4" widthClass="w-28" />
                    </div>

                    <div id="workflow-grid" className="relative mt-14">
                        {/* Desktop Animated Survey Expedition Route Overlay */}
                        <svg
                            viewBox="0 0 1200 420"
                            fill="none"
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-0 hidden h-full w-full lg:block"
                            preserveAspectRatio="none"
                        >
                            <path
                                id="workflow-route-path"
                                d="M 190 95 L 600 95 L 1010 95 C 1095 95, 1095 315, 1010 315 L 600 315 L 190 315"
                                stroke="#50B000"
                                strokeOpacity="0.32"
                                strokeWidth="2.5"
                                strokeDasharray="8 8"
                            />
                            <g id="workflow-rover-pin">
                                <circle r="11" fill="#50B000" fillOpacity="0.24" />
                                <circle r="5.5" fill="#50B000" stroke="#ffffff" strokeWidth="2" />
                            </g>
                        </svg>

                        <div className="relative z-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            {workflowSteps.map((item, idx) => (
                                <div key={item.step} className="workflow-step-card h-full">
                                    <Tilt3DCard
                                        maxTilt={4}
                                        scaleOnHover={1.012}
                                        className={`group relative flex h-full flex-col overflow-hidden rounded-2xl border p-6 transition-colors ${
                                            isDark
                                                ? 'border-emerald-500/20 bg-[#0A1F17] hover:border-emerald-400/45'
                                                : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/45 hover:shadow-md'
                                        }`}
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="sr-outline-num absolute right-4 bottom-2 text-6xl font-black leading-none"
                                        >
                                            0{idx + 1}
                                        </span>
                                        <div className="relative z-10 flex items-center justify-between">
                                            <span className="rounded-lg bg-gradient-to-r from-[#50B000] to-emerald-600 px-3 py-1 text-xs font-extrabold tracking-wider text-white shadow-sm">
                                                {item.step}
                                            </span>
                                            <item.icon
                                                size={20}
                                                className="text-[#50B000] transition-transform duration-300 group-hover:scale-110 group-hover:rotate-6 dark:text-emerald-400"
                                            />
                                        </div>
                                        <h3 className="relative z-10 mt-4 text-lg font-bold">{item.title}</h3>
                                        <p className={`relative z-10 mt-2 text-sm leading-relaxed ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                                            {item.description}
                                        </p>
                                    </Tilt3DCard>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 6. BUILT FOR SURVEYING PROFESSIONALS                           */}
            {/* ============================================================== */}
            <section
                id="industries"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#061A13]' : 'border-emerald-100 bg-white'
                }`}
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-12 lg:grid-cols-12 lg:items-start">
                        {/* Built For Surveying Professionals */}
                        <div className="lg:col-span-7">
                            <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                                {t.industries.badge}
                            </span>
                            <SplitHeading as="h2" variant="lines" className="mt-3 text-3xl font-extrabold tracking-tight">
                                {t.industries.heading}
                            </SplitHeading>
                            <PixelBarPrimitive align="left" className="mt-4" widthClass="w-24" />

                            <div id="industries-grid" className="mt-8 grid gap-3.5 sm:grid-cols-2">
                                {industries.map((industry) => (
                                    <div
                                        key={industry.name}
                                        className={`industry-tile group flex items-center gap-3 rounded-xl border p-4 transition-all hover:-translate-y-0.5 ${
                                            isDark
                                                ? 'border-emerald-500/20 bg-[#0A1F17] hover:border-emerald-400/45'
                                                : 'border-emerald-100 bg-[#F8FAF9] hover:border-[#50B000]/45 hover:bg-white hover:shadow-sm'
                                        }`}
                                    >
                                        <div className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#50B000]/15 text-[#50B000] transition-transform duration-300 group-hover:scale-110 group-hover:rotate-6 dark:bg-emerald-500/15 dark:text-emerald-400">
                                            <industry.icon size={18} />
                                        </div>
                                        <span className="text-sm font-semibold">{industry.name}</span>
                                    </div>
                                ))}
                            </div>
                        </div>

                        {/* Why Track My Survey? */}
                        <div className="why-card-panel lg:col-span-5">
                            <Tilt3DCard
                                maxTilt={4}
                                scaleOnHover={1.008}
                                className={`rounded-3xl border p-7 ${
                                    isDark
                                        ? 'border-emerald-500/25 bg-[#0A1F17]'
                                        : 'border-emerald-200 bg-gradient-to-br from-emerald-50/80 to-white shadow-sm'
                                }`}
                            >
                                <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                                    {t.why.badge}
                                </span>
                                <h2 className="mt-2 text-2xl font-extrabold leading-snug">
                                    {t.why.heading}
                                </h2>
                                <PixelBarPrimitive align="left" className="mt-3" widthClass="w-20" />

                                <ul className="mt-6 space-y-2">
                                    {whyTrackMySurvey.map((reason) => (
                                        <li
                                            key={reason}
                                            className={`why-reason-item sr-spec-row flex items-start gap-3 rounded-xl px-2.5 py-2 text-sm font-medium ${
                                                isDark ? 'text-slate-200' : 'text-[#06281E]'
                                            }`}
                                        >
                                            <span
                                                aria-hidden="true"
                                                className="sr-spec-wipe bg-gradient-to-t from-[#50B000]/15 to-emerald-400/5"
                                            />
                                            <CheckCircle2
                                                size={17}
                                                className="relative z-10 mt-0.5 shrink-0 text-[#50B000] dark:text-emerald-400"
                                            />
                                            <span className="relative z-10">{reason}</span>
                                        </li>
                                    ))}
                                </ul>
                            </Tilt3DCard>
                        </div>
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 6B. PLATFORM FAQ & AI-SEARCH DIRECT ANSWERS                    */}
            {/* ============================================================== */}
            <section
                id="platform-faq"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#04120D]' : 'border-emerald-100 bg-[#F8FAF9]'
                }`}
            >
                <div className="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-3xl text-center">
                        <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                            {t.faq.badge}
                        </span>
                        <h2 className="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">
                            {t.faq.heading}
                        </h2>
                        <p className={`mt-3 text-sm sm:text-base ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                            {t.faq.intro}
                        </p>
                    </div>

                    <div className="mt-10 grid gap-6 md:grid-cols-3">
                        {t.faq.items.map((item) => (
                            <article
                                key={item.q}
                                className={`rounded-2xl border p-6 ${
                                    isDark
                                        ? 'border-emerald-500/20 bg-[#0A1F17]/90'
                                        : 'border-emerald-100 bg-white shadow-sm'
                                }`}
                            >
                                <h3 className="text-lg font-bold">{item.q}</h3>
                                <p className={`mt-2.5 text-sm leading-relaxed ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                                    {item.a}
                                </p>
                            </article>
                        ))}
                    </div>

                    <div className="mt-8 flex flex-wrap items-center justify-center gap-4 text-sm font-semibold">
                        {t.faq.links.map((link) => (
                            <Link
                                key={link.path}
                                href={localizedPath(link.path)}
                                className="text-[#3A8400] hover:underline dark:text-emerald-300"
                            >
                                {link.label} →
                            </Link>
                        ))}
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 7. FINAL CALL TO ACTION                                        */}
            {/* ============================================================== */}
            <section
                id="final-cta"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#04120D]' : 'border-emerald-100 bg-[#F8FAF9]'
                }`}
            >
                <div className="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                    <div
                        className={`final-cta-card relative overflow-hidden rounded-3xl border p-8 text-center sm:p-14 ${
                            isDark
                                ? 'border-emerald-500/30 bg-gradient-to-br from-[#08241C] via-[#0A1F17] to-[#04120D]'
                                : 'border-emerald-200 bg-gradient-to-br from-[#06281E] via-[#08241C] to-[#04120D] text-white shadow-2xl shadow-emerald-950/20'
                        }`}
                    >
                        <div className="final-cta-halo pointer-events-none absolute -top-20 right-0 h-64 w-64 rounded-full bg-[#50B000]/25 blur-3xl" />

                        <span className="relative inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/15 px-4 py-1 text-xs font-bold uppercase tracking-widest text-emerald-300">
                            {t.finalCta.badge}
                        </span>

                        <SplitHeading
                            as="h2"
                            variant="scrub-words"
                            start="top 88%"
                            end="top 46%"
                            className="relative mt-5 text-3xl font-extrabold leading-tight text-white sm:text-4xl"
                        >
                            {t.finalCta.heading}
                        </SplitHeading>

                        <p className="relative mx-auto mt-4 max-w-2xl text-base text-slate-200">
                            {t.finalCta.p1}
                        </p>
                        <p className="relative mx-auto mt-2 max-w-2xl text-base font-semibold text-emerald-300">
                            {t.finalCta.p2}
                        </p>

                        <div className="relative mt-8 flex flex-wrap items-center justify-center gap-4">
                            <div className="animated-funnel-border rounded-2xl p-[1.5px] shadow-xl shadow-emerald-600/25">
                                <button
                                    type="button"
                                    onClick={openDemo}
                                    className="group sr-cta-sheen inline-flex items-center gap-2.5 rounded-[14px] bg-gradient-to-r from-[#50B000] to-emerald-500 px-8 py-4 text-base font-bold text-white transition-all hover:from-[#439600] hover:to-emerald-400"
                                >
                                    <RollButtonContent>
                                        <CalendarCheck size={19} />
                                        <span>{t.finalCta.primaryCta}</span>
                                    </RollButtonContent>
                                </button>
                            </div>
                            <a
                                href="#admin-panel"
                                className="group sr-cta-sheen inline-flex items-center gap-2 rounded-xl border border-emerald-400/35 bg-white/10 px-7 py-4 text-base font-semibold text-white transition-all hover:bg-white/15"
                            >
                                <span>{t.finalCta.secondaryCta}</span>
                                <ArrowRight size={17} className="transition-transform duration-300 group-hover:translate-x-1" />
                            </a>
                        </div>

                        <div className="relative mt-10 border-t border-white/15 pt-8">
                            <div className="flex flex-col items-center justify-center gap-2">
                                <span className="text-xs font-bold uppercase tracking-[0.25em] text-[#80D000]">
                                    {t.finalCta.taglineBrand}
                                </span>
                                <p className="text-lg font-bold text-white">
                                    {t.finalCta.tagline}
                                </p>
                            </div>

                            <div className="mt-5 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs text-slate-300">
                                <Link href={localizedPath('/privacy-policy')} className="hover:text-emerald-300 transition-colors">
                                    {t.finalCta.privacy}
                                </Link>
                                <Link href={localizedPath('/terms-and-conditions')} className="hover:text-emerald-300 transition-colors">
                                    {t.finalCta.terms}
                                </Link>
                                <Link href={localizedPath('/jobs')} className="hover:text-emerald-300 transition-colors">
                                    {t.finalCta.jobs}
                                </Link>
                                <Link href={localizedPath('/about')} className="hover:text-emerald-300 transition-colors">
                                    {t.finalCta.about}
                                </Link>
                                <Link href={localizedPath('/contact')} className="hover:text-emerald-300 transition-colors">
                                    {t.finalCta.contact}
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
        </>
    );
}

/**
 * Public Homepage displaying Track My Survey surveying business features, workflow,
 * industries, demo booking triggers, and Admin Control Panel capabilities.
 */
export default function Homepage() {
    return (
        <ThemeProvider>
            <LanguageProvider>
                <HomepageLayout>
                    <HomepageContent />
                </HomepageLayout>
            </LanguageProvider>
        </ThemeProvider>
    );
}
