import { useEffect, useRef } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { ThemeProvider, useTheme } from '@/Contexts/ThemeContext';
import { LanguageProvider, useLanguage } from '@/Contexts/LanguageContext';
import HomepageLayout, { useBookDemo } from '@/Layouts/HomepageLayout';
import {
    buildAboutSchema,
    resolveSeoOrigin,
    serializeJsonLd,
} from '@/lib/seoSchema';
import {
    LivingPhotoStage,
    OpticalDepthFrame,
    PixelBarPrimitive,
    RollButtonContent,
    SplitHeading,
    Tilt3DCard,
} from '@/Components/PublicMotion';
import {
    gsap,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';
import {
    ArrowRight,
    Building2,
    CalendarCheck,
    Compass,
    MapPin,
    ShieldCheck,
    Truck,
} from 'lucide-react';

function AboutContent() {
    const { isDark } = useTheme();
    const { openDemo } = useBookDemo();
    const { locale, isHindi, copy, localizedPath } = useLanguage();
    const { seo } = usePage().props;
    const t = copy.about;
    const origin = resolveSeoOrigin(seo);
    const pageTitle = t.seo.title;
    const pageDescription = t.seo.description;
    const canonical = `${origin}${localizedPath('/about')}`;
    const ogImage = `${origin}/images/Logo_1.jpeg`;
    const alternates = seo?.alternates || {};
    const ogLocale = seo?.og_locale || (locale === 'hi' ? 'hi_IN' : 'en_US');
    const ogLocaleAlt = seo?.og_locale_alternate || (locale === 'hi' ? 'en_US' : 'hi_IN');
    const rootRef = useRef(null);

    useEffect(() => {
        if (!rootRef.current || prefersReducedMotion()) return undefined;
        registerPublicGsapPlugins();

        const ctx = gsap.context(() => {
            gsap.fromTo(
                '.about-topo-line',
                { drawSVG: '0%', opacity: 0.2 },
                { drawSVG: '100%', opacity: 1, duration: 1.4, stagger: 0.16, ease: 'power2.out' }
            );
            gsap.from('.about-hero-stagger', {
                y: 18,
                opacity: 0,
                duration: 0.6,
                stagger: 0.08,
                delay: 0.12,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
            });
            gsap.from('.about-pillar-card', {
                y: 26,
                scale: 0.96,
                opacity: 0,
                duration: 0.62,
                stagger: 0.1,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '#about-pillars-grid',
                    start: 'top 85%',
                    once: true,
                },
            });
            gsap.from('.about-summary-card', {
                y: 24,
                opacity: 0,
                duration: 0.7,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '.about-summary-card',
                    start: 'top 86%',
                    once: true,
                },
            });
        }, rootRef);

        return () => ctx.revert();
    }, []);

    const pillarIcons = [Compass, Truck, ShieldCheck];
    const pillars = t.pillars.map((item, idx) => ({
        ...item,
        icon: pillarIcons[idx] || Compass,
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
                    {serializeJsonLd(buildAboutSchema(origin, pageTitle, pageDescription, locale))}
                </script>
            </Head>
            <div
                ref={rootRef}
                className={`relative overflow-hidden pt-28 pb-20 transition-colors duration-300 ${isDark
                    ? 'bg-gradient-to-b from-[#04120D] via-[#061A13] to-[#04120D] text-white'
                    : 'bg-gradient-to-b from-[#F8FAF9] via-white to-[#F2F7F4] text-slate-900'
                    }`}
            >
                <div className="pointer-events-none absolute inset-x-0 top-0 h-80 overflow-hidden opacity-25 dark:opacity-20">
                    <svg viewBox="0 0 1200 320" fill="none" className="h-full w-full" preserveAspectRatio="none">
                        <path className="about-topo-line" d="M-40 240 C 260 140, 520 290, 820 170 C 1020 90, 1140 160, 1260 110" stroke="#50B000" strokeWidth="1.25" />
                        <path className="about-topo-line" d="M-20 170 C 240 80, 540 210, 840 100 C 1020 40, 1130 95, 1240 50" stroke="#10B981" strokeWidth="1" strokeDasharray="5 5" />
                    </svg>
                </div>

                <div className="relative mx-auto max-w-[1400px] px-4 sm:px-6 lg:px-8">
                    {/* Phase 2A: Asymmetric Editorial Mission Hero + Low-Key Living Optics */}
                    <section id="about-hero" className="mb-16 grid items-center gap-10 lg:grid-cols-12">
                        <div className="lg:col-span-6">
                            <span
                                className={`about-hero-stagger inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-semibold uppercase tracking-wider ${isDark
                                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                    : 'border-emerald-200 bg-emerald-50 text-[#3A8400]'
                                    }`}
                            >
                                <Building2 size={14} />
                                {t.badge}
                            </span>
                            <SplitHeading
                                as="h1"
                                variant="lines"
                                immediate
                                stagger={0.09}
                                className="mt-5 text-3xl font-extrabold tracking-tight sm:text-5xl lg:leading-[1.08]"
                            >
                                {t.h1}
                            </SplitHeading>
                            <PixelBarPrimitive className="mt-5" widthClass="w-28" align="left" />
                            <p
                                className={`about-hero-stagger mt-5 max-w-xl text-base leading-relaxed sm:text-lg ${isDark ? 'text-slate-300' : 'text-slate-600'
                                    }`}
                            >
                                {t.intro}
                            </p>

                            <div className="about-hero-stagger mt-7 flex flex-wrap items-center gap-3">
                                <button
                                    type="button"
                                    onClick={openDemo}
                                    className="group sr-cta-sheen inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500"
                                >
                                    <RollButtonContent>
                                        <CalendarCheck size={16} />
                                        <span>{t.primaryCta}</span>
                                    </RollButtonContent>
                                </button>
                                <Link
                                    href={localizedPath('/contact')}
                                    className={`inline-flex items-center gap-2 rounded-xl border px-5 py-3 text-sm font-semibold transition-all ${isDark
                                        ? 'border-emerald-500/30 bg-white/5 text-white hover:bg-emerald-500/10'
                                        : 'border-emerald-200 bg-white text-[#06281E] hover:bg-emerald-50'
                                        }`}
                                >
                                    <span>{t.contactLink}</span>
                                    <ArrowRight size={15} />
                                </Link>
                            </div>
                        </div>

                        <div className="lg:col-span-6">
                            <OpticalDepthFrame
                                tone="lowkey"
                                badge={isHindi ? 'फील्ड ऑप्टिक्स · लिविंग फोटो' : 'FIELD OPTICS · LIVING PHOTO'}
                                coordinates="RTK GNSS · SITE TO OFFICE"
                                caption={
                                    isHindi
                                        ? 'हर सर्वेक्षण टीम, उपकरण और CAD अनुमोदन एक विश्वसनीय प्लेटफ़ॉर्म पर'
                                        : 'Built around real field hardware, GPS routes, and CAD review cycles'
                                }
                                scaleLabel="2.5D DEPTH"
                            >
                                <div className="relative aspect-[16/10] w-full">
                                    <LivingPhotoStage
                                        src="/images/cinematic/field-team-living.jpg"
                                        depthSrc="/images/cinematic/field-team-living-depth.jpg"
                                        alt="Low-key twilight GNSS RTK survey rover pole beside a rugged topographic contour tablet in the field"
                                        preset="field-rover"
                                        intensity={0.8}
                                        priority
                                        className="h-full w-full"
                                    >
                                        <div className="flex h-full flex-col justify-between bg-gradient-to-t from-[#030B08]/85 via-transparent to-[#030B08]/25 p-5">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/35 bg-[#04120D]/80 px-3 py-1 font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-300 backdrop-blur-md">
                                                    <span className="h-1.5 w-1.5 rounded-full bg-[#80D000] animate-pulse" />
                                                    FIELD VERIFIED
                                                </span>
                                                <span className="rounded-full border border-white/15 bg-[#04120D]/75 px-2.5 py-1 font-mono text-[10px] text-slate-200 backdrop-blur-md tabular-nums">
                                                    LOW-KEY STAGE
                                                </span>
                                            </div>
                                            <p className="max-w-md text-xs font-medium text-emerald-100/95 sm:text-sm">
                                                {t.summaryBadge}
                                            </p>
                                        </div>
                                    </LivingPhotoStage>
                                </div>
                            </OpticalDepthFrame>
                        </div>
                    </section>

                    {/* Phase 2B: Numbered Operational Pillars */}
                    <section id="about-pillars" aria-label={t.badge}>
                        <div id="about-pillars-grid" className="grid gap-6 md:grid-cols-3">
                            {pillars.map((item, idx) => (
                                <div key={item.title} className="about-pillar-card h-full">
                                    <Tilt3DCard
                                        maxTilt={4.5}
                                        scaleOnHover={1.012}
                                        className={`group flex h-full flex-col rounded-2xl border p-6 transition-colors ${isDark
                                            ? 'border-emerald-500/20 bg-[#0A1F17]/90 hover:border-emerald-400/45'
                                            : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/45 hover:shadow-md'
                                            }`}
                                    >
                                        <div className="mb-5 flex items-center justify-between">
                                            <div className="inline-flex h-12 w-12 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/20 transition-transform duration-300 group-hover:scale-110 group-hover:rotate-3">
                                                <item.icon size={22} />
                                            </div>
                                            <span className="font-mono text-xs font-bold tracking-[0.18em] text-[#50B000]/75 dark:text-emerald-400/75 tabular-nums">
                                                0{idx + 1}
                                            </span>
                                        </div>
                                        <h2 className="text-lg font-bold">{item.title}</h2>
                                        <p className={`mt-2.5 text-sm leading-relaxed ${isDark ? 'text-slate-300' : 'text-slate-600'}`}>
                                            {item.body}
                                        </p>
                                    </Tilt3DCard>
                                </div>
                            ))}
                        </div>
                    </section>

                    {/* Phase 2C: Low-Key Chiaroscuro Connected Workflow Studio Band */}
                    <section id="about-platform" className="about-summary-card mt-14">
                        <OpticalDepthFrame
                            tone="lowkey"
                            badge={t.summaryBadge}
                            coordinates="FIELD -> FLEET -> CAD -> CLOSURE"
                        >
                            <div className="relative overflow-hidden p-8 sm:p-11">
                                <div aria-hidden="true" className="pointer-events-none absolute inset-0 opacity-24">
                                    <LivingPhotoStage
                                        src="/images/cinematic/cad-studio-exploded.jpg"
                                        depthSrc="/images/cinematic/cad-studio-exploded-depth.jpg"
                                        alt=""
                                        preset="cad-glass"
                                        intensity={0.5}
                                        interactive={false}
                                        showFilmGrain={false}
                                        className="h-full w-full"
                                    />
                                    <div className="absolute inset-0 bg-gradient-to-r from-[#030B08] via-[#04120D]/88 to-[#030B08]/75" />
                                </div>

                                <div className="relative z-10 grid items-center gap-8 lg:grid-cols-3">
                                    <div className="lg:col-span-2">
                                        <div className="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[#80D000]">
                                            <MapPin size={14} />
                                            {t.summaryBadge}
                                        </div>
                                        <h2 className="mt-2.5 text-2xl font-bold text-white sm:text-3xl">
                                            {t.summaryHeading}
                                        </h2>
                                        <p className="mt-3 max-w-2xl text-sm leading-relaxed text-slate-300 sm:text-base">
                                            {t.summaryBody}
                                        </p>
                                    </div>

                                    <div className="flex flex-col gap-3 sm:flex-row lg:flex-col">
                                        <button
                                            type="button"
                                            onClick={openDemo}
                                            className="group sr-cta-sheen inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500"
                                        >
                                            <RollButtonContent>
                                                <CalendarCheck size={16} />
                                                <span>{t.primaryCta}</span>
                                            </RollButtonContent>
                                        </button>
                                        <Link
                                            href={`${localizedPath('/homepage')}#features`}
                                            className="inline-flex items-center justify-center gap-2 rounded-xl border border-emerald-400/30 bg-white/10 px-6 py-3 text-sm font-semibold text-white transition-all hover:bg-emerald-500/20"
                                        >
                                            {t.secondaryCta}
                                            <ArrowRight size={15} />
                                        </Link>
                                        <Link
                                            href={localizedPath('/contact')}
                                            className="inline-flex items-center justify-center gap-2 rounded-xl px-6 py-2 text-sm font-medium text-emerald-300 transition-colors hover:text-white"
                                        >
                                            {t.contactLink}
                                        </Link>
                                    </div>
                                </div>
                            </div>
                        </OpticalDepthFrame>
                    </section>

                    {/* Phase 2D: GEO Entity & Role Ecosystem Summary */}
                    <section id="about-answers" className="mt-12 grid gap-6 md:grid-cols-2">
                        <article
                            className={`rounded-2xl border p-7 ${isDark ? 'border-emerald-500/20 bg-[#0A1F17]/90' : 'border-emerald-100 bg-white shadow-sm'
                                }`}
                        >
                            <span className="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-[#50B000] dark:text-emerald-400">
                                E-E-A-T · PLATFORM SCOPE
                            </span>
                            <h2 className="mt-2 text-xl font-bold">{t.geo1Title}</h2>
                            <p className={`mt-2.5 text-sm leading-relaxed ${isDark ? 'text-slate-300' : 'text-slate-600'}`}>
                                {t.geo1Body}
                            </p>
                        </article>

                        <article
                            className={`rounded-2xl border p-7 ${isDark ? 'border-emerald-500/20 bg-[#0A1F17]/90' : 'border-emerald-100 bg-white shadow-sm'
                                }`}
                        >
                            <span className="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-[#50B000] dark:text-emerald-400">
                                ECOSYSTEM · ROLES & NETWORK
                            </span>
                            <h2 className="mt-2 text-xl font-bold">{t.geo2Title}</h2>
                            <p className={`mt-2.5 text-sm leading-relaxed ${isDark ? 'text-slate-300' : 'text-slate-600'}`}>
                                {t.geo2Body}
                            </p>
                            <div className="mt-5 flex flex-wrap gap-4 border-t border-emerald-500/15 pt-4 text-xs font-semibold">
                                <Link href={localizedPath('/jobs')} className="inline-flex items-center gap-1 text-[#3A8400] hover:underline dark:text-emerald-300">
                                    <span>{t.jobsLink}</span>
                                    <ArrowRight size={13} />
                                </Link>
                                <Link href={localizedPath('/companies')} className="inline-flex items-center gap-1 text-[#3A8400] hover:underline dark:text-emerald-300">
                                    <span>{t.companiesLink}</span>
                                    <ArrowRight size={13} />
                                </Link>
                            </div>
                        </article>
                    </section>
                </div>
            </div>
        </>
    );
}

/**
 * Public About Us page for the Track My Survey (TrackMySurvey) field operations platform.
 */
export default function About() {
    return (
        <ThemeProvider>
            <LanguageProvider>
                <HomepageLayout>
                    <AboutContent />
                </HomepageLayout>
            </LanguageProvider>
        </ThemeProvider>
    );
}
