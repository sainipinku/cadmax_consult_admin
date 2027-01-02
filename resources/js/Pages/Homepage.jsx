import { useCallback, useEffect, useRef, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { ThemeProvider, useTheme } from '@/Contexts/ThemeContext';
import { LanguageProvider, useLanguage } from '@/Contexts/LanguageContext';
import HomepageLayout, { useBookDemo } from '@/Layouts/HomepageLayout';
import AdminControlShowcase from '@/Components/Homepage/AdminControlShowcase';
import FeaturesShowcase from '@/Components/Homepage/FeaturesShowcase';
import HeroCommandCenter from '@/Components/Homepage/HeroCommandCenter';
import HeroFlowStepper from '@/Components/Homepage/HeroFlowStepper';
import IndustriesWhyShowcase from '@/Components/Homepage/IndustriesWhyShowcase';
import PlatformFaqShowcase from '@/Components/Homepage/PlatformFaqShowcase';
import ProblemsShowcase from '@/Components/Homepage/ProblemsShowcase';
import WorkflowShowcase from '@/Components/Homepage/WorkflowShowcase';
import {
    buildHomepageSchema,
    resolveSeoOrigin,
    serializeJsonLd,
} from '@/lib/seoSchema';
import {
    LivingPhotoStage,
    OpticalDepthFrame,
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

const HERO_FLOW_STEP_COUNT = 4;
const HERO_STEP_SCROLL_STOPS = [0, 0.33, 0.59, 0.88];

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
    const heroSectionRef = useRef(null);
    const activeHeroStepRef = useRef(0);
    const isAutoPlayingRef = useRef(false);
    const isProgrammaticScrollRef = useRef(false);
    const programmaticScrollTimerRef = useRef(null);

    const [activeHeroStep, setActiveHeroStep] = useState(0);
    const [scrollFlowEnabled, setScrollFlowEnabled] = useState(() => !prefersReducedMotion());
    const [isHeroAutoPlaying, setIsHeroAutoPlaying] = useState(false);
    const [isDesktopViewport, setIsDesktopViewport] = useState(() =>
        typeof window !== 'undefined' ? window.innerWidth >= 1024 : true
    );

    activeHeroStepRef.current = activeHeroStep;
    isAutoPlayingRef.current = isHeroAutoPlaying;

    useEffect(() => {
        if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
            return undefined;
        }
        const mq = window.matchMedia('(min-width: 1024px)');
        const handleChange = () => setIsDesktopViewport(mq.matches);
        handleChange();
        if (mq.addEventListener) {
            mq.addEventListener('change', handleChange);
            return () => mq.removeEventListener('change', handleChange);
        }
        mq.addListener(handleChange);
        return () => mq.removeListener(handleChange);
    }, []);

    // Sync discrete CSS progress vars when click/auto-play/mobile drives the hero flow
    useEffect(() => {
        const heroEl = heroSectionRef.current;
        if (!heroEl) return;

        const isDesktopScrubbing =
            scrollFlowEnabled && isDesktopViewport && !prefersReducedMotion() && !isHeroAutoPlaying;

        if (!isDesktopScrubbing) {
            heroEl.dataset.heroScrubbing = 'false';
            heroEl.style.setProperty(
                '--hero-flow-progress',
                String((activeHeroStep + 1) / HERO_FLOW_STEP_COUNT)
            );
            for (let i = 0; i < HERO_FLOW_STEP_COUNT; i += 1) {
                heroEl.style.setProperty(`--hero-step-${i}-fill`, i <= activeHeroStep ? '1' : '0');
            }
        }
    }, [activeHeroStep, scrollFlowEnabled, isDesktopViewport, isHeroAutoPlaying]);

    // Auto-play timer when user triggers Auto Play
    useEffect(() => {
        if (!isHeroAutoPlaying || prefersReducedMotion()) return undefined;
        const timer = window.setInterval(() => {
            setActiveHeroStep((prev) => (prev + 1) % HERO_FLOW_STEP_COUNT);
        }, 3200);
        return () => window.clearInterval(timer);
    }, [isHeroAutoPlaying]);

    // Desktop sticky scroll-scrubbed step animation via GSAP ScrollTrigger
    useEffect(() => {
        const heroEl = heroSectionRef.current;
        if (!heroEl || typeof window === 'undefined') return undefined;

        const refreshId = window.requestAnimationFrame(() => {
            ScrollTrigger.refresh();
        });

        if (!scrollFlowEnabled || prefersReducedMotion()) {
            return () => window.cancelAnimationFrame(refreshId);
        }

        registerPublicGsapPlugins();

        const mm = gsap.matchMedia();
        mm.add('(min-width: 1024px)', () => {
            const applyScrubProgress = (progress) => {
                const clamped = Math.max(0, Math.min(1, progress));
                heroEl.dataset.heroScrubbing = 'true';
                heroEl.style.setProperty('--hero-flow-progress', String(Math.max(0.08, clamped)));
                for (let i = 0; i < HERO_FLOW_STEP_COUNT; i += 1) {
                    const rawFill = clamped * HERO_FLOW_STEP_COUNT - i;
                    const fill =
                        i === 0
                            ? Math.max(0.12, Math.min(1, rawFill))
                            : Math.max(0, Math.min(1, rawFill));
                    heroEl.style.setProperty(`--hero-step-${i}-fill`, String(fill));
                }
            };

            const trigger = ScrollTrigger.create({
                trigger: heroEl,
                start: 'top top',
                end: 'bottom bottom',
                scrub: true,
                invalidateOnRefresh: true,
                onUpdate: (self) => {
                    if (
                        isAutoPlayingRef.current &&
                        !isProgrammaticScrollRef.current &&
                        Math.abs(self.getVelocity()) > 15
                    ) {
                        isAutoPlayingRef.current = false;
                        setIsHeroAutoPlaying(false);
                    }

                    if (isAutoPlayingRef.current) return;

                    applyScrubProgress(self.progress);

                    const nextIdx = Math.min(
                        HERO_FLOW_STEP_COUNT - 1,
                        Math.floor(self.progress * HERO_FLOW_STEP_COUNT)
                    );
                    if (!isProgrammaticScrollRef.current && nextIdx !== activeHeroStepRef.current) {
                        activeHeroStepRef.current = nextIdx;
                        setActiveHeroStep(nextIdx);
                    }
                },
            });

            if (!isAutoPlayingRef.current) {
                applyScrubProgress(trigger.progress);
            }

            return () => {
                trigger.kill();
            };
        });

        return () => {
            window.cancelAnimationFrame(refreshId);
            mm.revert();
            window.requestAnimationFrame(() => {
                ScrollTrigger.refresh();
            });
        };
    }, [scrollFlowEnabled]);

    useEffect(() => {
        return () => {
            if (programmaticScrollTimerRef.current) {
                window.clearTimeout(programmaticScrollTimerRef.current);
            }
        };
    }, []);

    const handleSelectHeroStep = useCallback(
        (idx) => {
            const safeIdx = Math.max(0, Math.min(HERO_FLOW_STEP_COUNT - 1, idx));
            setIsHeroAutoPlaying(false);
            activeHeroStepRef.current = safeIdx;
            setActiveHeroStep(safeIdx);

            const heroEl = heroSectionRef.current;
            if (
                scrollFlowEnabled &&
                isDesktopViewport &&
                !prefersReducedMotion() &&
                heroEl
            ) {
                const heroTop = heroEl.getBoundingClientRect().top + window.scrollY;
                const runway = Math.max(0, heroEl.offsetHeight - window.innerHeight);
                if (runway > 40) {
                    const targetY =
                        safeIdx === 0
                            ? heroTop
                            : heroTop + runway * (HERO_STEP_SCROLL_STOPS[safeIdx] ?? 0);

                    isProgrammaticScrollRef.current = true;
                    if (programmaticScrollTimerRef.current) {
                        window.clearTimeout(programmaticScrollTimerRef.current);
                    }
                    programmaticScrollTimerRef.current = window.setTimeout(() => {
                        isProgrammaticScrollRef.current = false;
                    }, 820);

                    if (window.__tmsLenis) {
                        window.__tmsLenis.scrollTo(targetY, { duration: 0.72 });
                    } else {
                        window.scrollTo({ top: targetY, behavior: 'smooth' });
                    }
                }
            }
        },
        [scrollFlowEnabled, isDesktopViewport]
    );

    const handleMoveHeroStep = useCallback(
        (delta) => {
            const nextIdx =
                (activeHeroStepRef.current + delta + HERO_FLOW_STEP_COUNT) %
                HERO_FLOW_STEP_COUNT;
            handleSelectHeroStep(nextIdx);
        },
        [handleSelectHeroStep]
    );

    const handleToggleScrollFlow = useCallback(() => {
        setIsHeroAutoPlaying(false);
        setScrollFlowEnabled((prev) => {
            const next = !prev;
            // If disabling while scrolled inside the sticky hero runway, anchor back to hero top
            if (!next && heroSectionRef.current) {
                const rect = heroSectionRef.current.getBoundingClientRect();
                if (window.scrollY > 0 && rect.bottom > window.innerHeight * 0.4) {
                    if (window.__tmsLenis) {
                        window.__tmsLenis.scrollTo(0, { immediate: true });
                    } else {
                        window.scrollTo({ top: 0, behavior: 'auto' });
                    }
                }
            }
            return next;
        });
    }, []);

    const handleToggleHeroAutoPlay = useCallback(() => {
        if (prefersReducedMotion()) return;
        setIsHeroAutoPlaying((prev) => !prev);
    }, []);

    const handleSkipHero = useCallback(() => {
        setIsHeroAutoPlaying(false);
        const problemEl = document.querySelector('#problem');
        if (!problemEl) return;
        if (window.__tmsLenis) {
            window.__tmsLenis.scrollTo(problemEl, { offset: -84, duration: 0.95 });
        } else {
            problemEl.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
        }
    }, []);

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
                y: -6,
                duration: 3.1,
                repeat: -1,
                yoyo: true,
                ease: 'sine.inOut',
            });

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
        origIdx: idx,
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
        href: idx === 3 ? '#admin-panel' : '#features',
    }));

    const roleChipIcons = [Compass, Truck, FileText, ShieldCheck];
    const heroRoleChips = (t.hero.roleChips || []).map((label, idx) => ({
        label,
        icon: roleChipIcons[idx] || Users,
    }));

    const activeStepRoles = t.hero.flow?.steps?.[activeHeroStep]?.activeRoles || [];
    const isDesktopScrollStage = scrollFlowEnabled && isDesktopViewport;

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
                {/* 1. HERO SECTION (SCROLL-DRIVEN & INTERACTIVE 4-STEP FLOW)      */}
                {/* ============================================================== */}
                <section
                    id="top-hero"
                    ref={heroSectionRef}
                    className={`relative overflow-x-clip ${scrollFlowEnabled ? 'lg:min-h-[295vh]' : ''
                        } ${isDark
                            ? 'bg-gradient-to-br from-[#04120D] via-[#08241C] to-[#061A13]'
                            : 'bg-gradient-to-br from-[#F8FAF9] via-[#EEF7F1] to-white'
                        }`}
                >
                    {/* Sticky Viewport Frame on Desktop when Scroll Flow is Enabled */}
                    <div
                        className={`relative ${scrollFlowEnabled
                            ? 'pt-28 pb-12 lg:sticky lg:top-0 lg:flex lg:min-h-screen lg:flex-col lg:justify-center lg:pt-[86px] lg:pb-6'
                            : 'pt-28 pb-16 lg:pt-32 lg:pb-20'
                            }`}
                    >
                        {/* Survey grid, topographic contour glow & DrawSVG elevation lines */}
                        <div className="pointer-events-none absolute inset-0 overflow-hidden">
                            {isDark && (
                                <div className="absolute inset-0 opacity-30">
                                    <LivingPhotoStage
                                        src="/images/cinematic/hero-survey-corridor.jpg"
                                        depthSrc="/images/cinematic/hero-survey-corridor-depth.jpg"
                                        alt=""
                                        preset="corridor-laser"
                                        intensity={0.45}
                                        interactive={false}
                                        priority
                                        showFilmGrain={false}
                                        className="h-full w-full"
                                    />
                                    <div className="absolute inset-0 bg-gradient-to-r from-[#04120D] via-[#04120D]/82 to-[#04120D]/45" />
                                </div>
                            )}
                            <div aria-hidden="true" className="hero-survey-grid absolute inset-0" />
                            <div className="absolute -top-24 -right-24 h-96 w-96 rounded-full bg-[#50B000]/16 blur-3xl" />
                            <div className="absolute bottom-0 -left-24 h-80 w-80 rounded-full bg-emerald-500/14 blur-3xl" />
                            <svg
                                viewBox="0 0 1200 640"
                                fill="none"
                                aria-hidden="true"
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

                        <div className="relative mx-auto max-w-[1400px] px-4 sm:px-6 lg:px-8">
                            <div className="grid items-center gap-10 lg:grid-cols-12 xl:gap-12">
                                {/* Left Column */}
                                <div className="min-w-0 lg:col-span-6">
                                    <div
                                        className={`hero-stagger inline-flex flex-wrap items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-bold uppercase tracking-wider ${isDark
                                            ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                            : 'border-emerald-200 bg-white/95 text-[#3A8400] shadow-sm'
                                            }`}
                                    >
                                        <span aria-hidden="true" className="h-2 w-2 rounded-full bg-[#50B000] animate-pulse" />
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
                                                className="mt-6 text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl xl:text-[3.35rem] xl:leading-[1.08]"
                                            >
                                                {t.hero.h1Start}{' '}
                                                <span className="bg-gradient-to-r from-[#50B000] via-emerald-500 to-[#80D000] bg-clip-text text-transparent">
                                                    {t.hero.h1Highlight}
                                                </span>{' '}
                                                {t.hero.h1End}
                                            </SplitHeading>

                                            <p
                                                className={`hero-stagger mt-5 max-w-xl text-base leading-relaxed sm:text-lg ${isDark ? 'text-slate-200' : 'text-[#314A3F]'
                                                    }`}
                                            >
                                                {t.hero.p1}
                                            </p>

                                            <p
                                                className={`hero-stagger mt-3.5 max-w-xl text-sm leading-relaxed sm:text-base ${isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                                    }`}
                                            >
                                                {t.hero.p2}
                                            </p>

                                            <p
                                                className={`hero-stagger mt-4 inline-flex items-center gap-2 text-sm font-semibold sm:text-base ${isDark ? 'text-emerald-300' : 'text-[#3A8400]'
                                                    }`}
                                            >
                                                <CheckCircle2 size={18} className="text-[#50B000] shrink-0" />
                                                {t.hero.trustLine}
                                            </p>

                                            {/* Connected Team Role Chips (highlight dynamically with active flow step) */}
                                            {heroRoleChips.length > 0 && (
                                                <div className="hero-stagger mt-4 flex flex-wrap gap-2">
                                                    {heroRoleChips.map((chip, idx) => {
                                                        const ChipIcon = chip.icon;
                                                        const isRoleActive = activeStepRoles.includes(idx);
                                                        return (
                                                            <span
                                                                key={chip.label}
                                                                className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition-all duration-300 ${isRoleActive
                                                                    ? isDark
                                                                        ? 'border-emerald-400/75 bg-emerald-500/20 text-white ring-1 ring-[#50B000]/45 shadow-sm shadow-emerald-900/40'
                                                                        : 'border-[#50B000] bg-emerald-50 text-[#1F4E00] ring-1 ring-[#50B000]/25 shadow-sm'
                                                                    : isDark
                                                                        ? 'border-emerald-500/20 bg-white/5 text-slate-300 opacity-75'
                                                                        : 'border-emerald-200/80 bg-white/85 text-[#223F33] opacity-80 shadow-sm'
                                                                    }`}
                                                            >
                                                                <ChipIcon
                                                                    size={12}
                                                                    className={`shrink-0 transition-colors ${isRoleActive
                                                                        ? 'text-[#50B000] dark:text-emerald-300'
                                                                        : 'text-[#50B000]/75 dark:text-emerald-400/75'
                                                                        }`}
                                                                />
                                                                <span>{chip.label}</span>
                                                                {isRoleActive && (
                                                                    <span
                                                                        aria-hidden="true"
                                                                        className="h-1.5 w-1.5 rounded-full bg-[#50B000] animate-pulse"
                                                                    />
                                                                )}
                                                            </span>
                                                        );
                                                    })}
                                                </div>
                                            )}

                                            <div className="hero-stagger mt-7 flex flex-wrap items-center gap-4">
                                                <div className="animated-funnel-border rounded-2xl p-[1.5px] shadow-xl shadow-emerald-600/20">
                                                    <button
                                                        type="button"
                                                        onClick={openDemo}
                                                        className="group sr-cta-sheen whitespace-nowrap inline-flex items-center gap-2.5 rounded-[14px] bg-gradient-to-r from-[#50B000] to-emerald-600 px-7 py-3.5 text-sm font-bold text-white transition-all hover:from-[#439600] hover:to-emerald-500 sm:text-base"
                                                    >
                                                        <RollButtonContent>
                                                            <CalendarCheck size={18} />
                                                            <span>{t.hero.primaryCta}</span>
                                                        </RollButtonContent>
                                                    </button>
                                                </div>
                                                <a
                                                    href="#features"
                                                    className={`group sr-cta-sheen whitespace-nowrap inline-flex items-center gap-2 rounded-xl border px-7 py-3.5 text-sm font-bold transition-all sm:text-base ${isDark
                                                        ? 'border-emerald-500/35 bg-white/5 text-white hover:bg-emerald-500/15'
                                                        : 'border-emerald-200 bg-white text-[#06281E] shadow-sm hover:border-[#50B000] hover:bg-emerald-50'
                                                        }`}
                                                >
                                                    <span>{t.hero.secondaryCta}</span>
                                                    <ArrowRight size={17} className="transition-transform duration-300 group-hover:translate-x-1" />
                                                </a>
                                            </div>
                                        </div>

                                    {/* Right Column: Low-Key Optical Studio Bay + Interactive 4-Step Command Center */}
                                    <div className="min-w-0 lg:col-span-6">
                                        <OpticalDepthFrame
                                            tone="lowkey"
                                            badge={
                                                isHindi
                                                    ? 'लाइव कॉरिडोर ऑप्टिक्स · लो-की स्टूडियो'
                                                    : 'LIVE CORRIDOR OPTICS · LOW-KEY STUDIO'
                                            }
                                            coordinates={`STEP 0${activeHeroStep + 1} / 04 · EDM ACTIVE`}
                                            className="hero-float-card"
                                            innerClassName="relative"
                                        >
                                            {/* Living Photo Cinemagraph Header Strip (Total Station EDM Laser Corridor) */}
                                            <div className="relative h-40 w-full overflow-hidden border-b border-emerald-500/20 sm:h-48">
                                                <LivingPhotoStage
                                                    src="/images/cinematic/hero-survey-corridor.jpg"
                                                    depthSrc="/images/cinematic/hero-survey-corridor-depth.jpg"
                                                    alt="Low-key twilight highway corridor surveyed by a robotic total station emitting an emerald laser beam"
                                                    preset="corridor-laser"
                                                    intensity={0.78}
                                                    priority
                                                    className="h-full w-full"
                                                >
                                                    <div className="flex h-full flex-col justify-between bg-gradient-to-t from-[#030B08] via-transparent to-[#030B08]/35 p-4">
                                                        <div className="flex items-center justify-between gap-2">
                                                            <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/35 bg-[#04120D]/80 px-2.5 py-1 font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-300 backdrop-blur-md">
                                                                <span className="h-1.5 w-1.5 rounded-full bg-[#80D000] animate-pulse" />
                                                                {isHindi ? 'लिविंग ऑप्टिक्स' : 'LIVING PHOTO'}
                                                            </span>
                                                            <span className="rounded-full border border-white/15 bg-[#04120D]/75 px-2.5 py-1 font-mono text-[10px] font-semibold text-slate-200 backdrop-blur-md tabular-nums">
                                                                EDM · ±1.5mm
                                                            </span>
                                                        </div>
                                                        <div className="flex items-end justify-between gap-3">
                                                            <p className="text-xs font-semibold text-emerald-100/95 drop-shadow">
                                                                {isHindi
                                                                    ? 'टोटल स्टेशन, लाइव GPS और ऑफिस CAD — एक फ्रेम में'
                                                                    : 'Total Station corridor feed synced directly to Office Admin'}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </LivingPhotoStage>
                                            </div>

                                            {/* Command Center Nestled in the Low-Key Studio Stage */}
                                            <div className={`p-3 sm:p-4 ${isDark ? 'text-white' : 'text-[#06281E]'}`}>
                                                <HeroCommandCenter
                                                    isDark={isDark}
                                                    isHindi={isHindi}
                                                    heroCopy={t.hero}
                                                    activeStepIndex={activeHeroStep}
                                                    onSelectStep={handleSelectHeroStep}
                                                    isScrollFlowActive={isDesktopScrollStage}
                                                />
                                            </div>
                                        </OpticalDepthFrame>
                                    </div>
                                </div>

                                {/* Interactive 4-Step Flow Explainer & Scroll-Controlled Stepper Bar */}
                                <HeroFlowStepper
                                    isDark={isDark}
                                    tiles={heroTiles}
                                    flowCopy={t.hero.flow}
                                    activeStep={activeHeroStep}
                                    scrollFlowEnabled={scrollFlowEnabled}
                                    isAutoPlaying={isHeroAutoPlaying}
                                    isDesktop={isDesktopViewport}
                                    onSelectStep={handleSelectHeroStep}
                                    onMoveStep={handleMoveHeroStep}
                                    onToggleScrollFlow={handleToggleScrollFlow}
                                    onToggleAutoPlay={handleToggleHeroAutoPlay}
                                    onSkipHero={handleSkipHero}
                                />

                                {/* Subtle Scroll Cue Drop */}
                                <div className="mt-5 hidden justify-center sm:flex">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            if (isDesktopScrollStage && activeHeroStep < HERO_FLOW_STEP_COUNT - 1) {
                                                handleSelectHeroStep(activeHeroStep + 1);
                                            } else {
                                                handleSkipHero();
                                            }
                                        }}
                                        className="flex flex-col items-center gap-1.5 rounded-lg px-2 py-1 text-[10px] font-bold uppercase tracking-[0.26em] opacity-65 transition-opacity hover:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000]"
                                    >
                                        <span>{t.hero.scrollLabel}</span>
                                        <span
                                            aria-hidden="true"
                                            className="relative h-6 w-[2px] overflow-hidden rounded-full bg-emerald-500/20"
                                        >
                                            <span className="sr-scroll-line-inner absolute inset-x-0 top-0 h-full bg-gradient-to-b from-transparent via-[#50B000] to-emerald-400" />
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </section>

                            {/* ============================================================== */}
                            {/* 2. THE PROBLEM WE SOLVE                                        */}
                            {/* ============================================================== */}
                            <ProblemsShowcase
                                isDark={isDark}
                                problems={problems}
                                copy={t.problems}
                            />

                            {/* ============================================================== */}
                            {/* 3. CORE FEATURES (9 MODULES)                                   */}
                            {/* ============================================================== */}
                            <FeaturesShowcase
                                isDark={isDark}
                                features={coreFeatures}
                                copy={t.features}
                                onOpenDemo={openDemo}
                            />

                            {/* ============================================================== */}
                            {/* 4. ADMIN PANEL PURPOSE & LIVE MODULES SHOWCASE                 */}
                            {/* ============================================================== */}
                            <AdminControlShowcase onOpenDemo={openDemo} />

                            {/* ============================================================== */}
                            {/* 5. HOW TRACK MY SURVEY WORKS                                   */}
                            {/* ============================================================== */}
                            <WorkflowShowcase
                                isDark={isDark}
                                steps={workflowSteps}
                                copy={t.workflow}
                                onOpenDemo={openDemo}
                            />

                            {/* ============================================================== */}
                            {/* 6. BUILT FOR SURVEYING PROFESSIONALS                           */}
                            {/* ============================================================== */}
                            <IndustriesWhyShowcase
                                isDark={isDark}
                                industries={industries}
                                whyList={whyTrackMySurvey}
                                industriesCopy={t.industries}
                                whyCopy={t.why}
                                onOpenDemo={openDemo}
                            />

                            {/* ============================================================== */}
                            {/* 6B. PLATFORM FAQ & AI-SEARCH DIRECT ANSWERS                    */}
                            {/* ============================================================== */}
                            <PlatformFaqShowcase
                                isDark={isDark}
                                copy={t.faq}
                                localizedPath={localizedPath}
                                onOpenDemo={openDemo}
                            />

                            {/* ============================================================== */}
                            {/* 6. BUILT FOR SURVEYING PROFESSIONALS                           */}
                            {/* ============================================================== */}
                            <IndustriesWhyShowcase
                                isDark={isDark}
                                industries={industries}
                                whyList={whyTrackMySurvey}
                                industriesCopy={t.industries}
                                whyCopy={t.why}
                                onOpenDemo={openDemo}
                            />

                            {/* ============================================================== */}
                            {/* 6B. PLATFORM FAQ & AI-SEARCH DIRECT ANSWERS                    */}
                            {/* ============================================================== */}
                            <PlatformFaqShowcase
                                isDark={isDark}
                                copy={t.faq}
                                localizedPath={localizedPath}
                                onOpenDemo={openDemo}
                            />

                            {/* ============================================================== */}
                            {/* 7. FINAL CALL TO ACTION                                        */}
                            {/* ============================================================== */}
                            <section
                                id="final-cta"
                                className={`pt-6 pb-20 lg:pt-8 lg:pb-24 ${isDark ? 'bg-[#04120D]' : 'bg-[#F8FAF9]'
                                    }`}
                            >
                                <div className="mx-auto max-w-[1320px] px-4 sm:px-6 lg:px-8">
                                    <div
                                        className={`final-cta-card lowkey-stage lowkey-rim-border relative overflow-hidden rounded-3xl p-8 text-center sm:p-14 ${isDark
                                            ? ''
                                            : 'text-white shadow-2xl shadow-emerald-950/25'
                                            }`}
                                    >
                                        <div aria-hidden="true" className="pointer-events-none absolute inset-0 opacity-28">
                                            <LivingPhotoStage
                                                src="/images/cinematic/hero-survey-corridor.jpg"
                                                depthSrc="/images/cinematic/hero-survey-corridor-depth.jpg"
                                                alt=""
                                                preset="corridor-laser"
                                                intensity={0.48}
                                                interactive={false}
                                                showFilmGrain={false}
                                                className="h-full w-full"
                                            />
                                            <div className="absolute inset-0 bg-gradient-to-t from-[#030B08] via-[#04120D]/80 to-[#030B08]/75" />
                                        </div>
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
