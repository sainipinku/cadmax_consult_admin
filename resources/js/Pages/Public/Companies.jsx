import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { ThemeProvider, useTheme } from '@/Contexts/ThemeContext';
import { LanguageProvider, useLanguage } from '@/Contexts/LanguageContext';
import HomepageLayout from '@/Layouts/HomepageLayout';
import {
    buildCompaniesSchema,
    resolveSeoOrigin,
    serializeJsonLd,
} from '@/lib/seoSchema';
import {
    CountUpMetric,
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
import { ArrowRight, Building2, Search, X } from 'lucide-react';

function CompaniesContent({ companies }) {
    const { isDark } = useTheme();
    const { locale, isHindi, copy, localizedPath } = useLanguage();
    const { seo } = usePage().props;
    const t = copy.companies;
    const origin = resolveSeoOrigin(seo);
    const pageTitle = t.seo.title;
    const pageDescription = t.seo.description;
    const canonical = `${origin}${localizedPath('/companies')}`;
    const ogImage = `${origin}/images/Logo_1.jpeg`;
    const alternates = seo?.alternates || {};
    const ogLocale = seo?.og_locale || (locale === 'hi' ? 'hi_IN' : 'en_US');
    const ogLocaleAlt = seo?.og_locale_alternate || (locale === 'hi' ? 'en_US' : 'hi_IN');
    const rootRef = useRef(null);
    const [brokenLogos, setBrokenLogos] = useState({});
    const [query, setQuery] = useState('');

    const filteredCompanies = useMemo(() => {
        const list = companies ?? [];
        const needle = query.trim().toLowerCase();
        if (!needle) return list;
        return list.filter((item) =>
            String(item.company || '')
                .toLowerCase()
                .includes(needle)
        );
    }, [companies, query]);

    useEffect(() => {
        if (!rootRef.current || prefersReducedMotion()) return undefined;
        if (!rootRef.current.querySelector('.company-card-item')) return undefined;
        registerPublicGsapPlugins();

        const ctx = gsap.context(() => {
            gsap.from('.company-card-item', {
                y: 26,
                scale: 0.96,
                opacity: 0,
                duration: 0.58,
                stagger: 0.055,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '#companies-grid',
                    start: 'top 86%',
                    once: true,
                },
            });
        }, rootRef);

        return () => ctx.revert();
    }, [companies]);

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
                    {serializeJsonLd(buildCompaniesSchema(origin, pageTitle, pageDescription, companies, locale))}
                </script>
            </Head>
            <div
                ref={rootRef}
                className={`relative min-h-[75vh] overflow-hidden pt-28 pb-20 transition-colors duration-300 ${isDark
                    ? 'bg-gradient-to-b from-[#04120D] via-[#061A13] to-[#04120D] text-white'
                    : 'bg-gradient-to-b from-[#F8FAF9] via-white to-[#F2F7F4] text-[#06281E]'
                    }`}
            >
                <div className="pointer-events-none absolute -top-24 -right-24 h-80 w-80 rounded-full bg-[#50B000]/15 blur-3xl" />

                <div className="relative mx-auto max-w-[1400px] px-4 sm:px-6 lg:px-8">
                    {/* Phase 4A: Low-Key Survey Firm Network Hero */}
                    <section id="companies-hero">
                        <OpticalDepthFrame
                            tone="lowkey"
                            badge={
                                isHindi
                                    ? 'सर्वेक्षण फ़र्म नेटवर्क · लिविंग रडार'
                                    : 'SURVEY FIRM NETWORK · LIVING RADAR'
                            }
                            coordinates={`${(companies ?? []).length} VERIFIED ORGANIZATIONS`}
                            caption={t.intro}
                            scaleLabel="NETWORK OPTICS"
                        >
                            <div className="relative grid items-stretch lg:grid-cols-12">
                                <div className="relative z-10 flex flex-col justify-between p-6 sm:p-9 lg:col-span-6">
                                    <div>
                                        <span className="inline-flex items-center gap-2 rounded-full border border-emerald-400/35 bg-emerald-500/15 px-3.5 py-1 text-xs font-bold uppercase tracking-wider text-emerald-300">
                                            <Building2 size={14} />
                                            {t.badge} (
                                            <CountUpMetric
                                                value={(companies ?? []).length}
                                                trigger="mount"
                                                duration={0.7}
                                            />
                                            )
                                        </span>
                                        <SplitHeading
                                            as="h1"
                                            variant="lines"
                                            immediate
                                            className="mt-4 text-3xl font-extrabold tracking-tight text-white sm:text-4xl lg:text-5xl lg:leading-[1.08]"
                                        >
                                            {t.h1}
                                        </SplitHeading>
                                        <PixelBarPrimitive align="left" className="mt-4" widthClass="w-24" />
                                        <p className="mt-4 max-w-xl text-sm leading-relaxed text-slate-300 sm:text-base">
                                            {t.intro}
                                        </p>
                                    </div>

                                    {/* Search & Browse Jobs Control Row */}
                                    <div className="mt-7 flex flex-col gap-3 sm:flex-row sm:items-center">
                                        <div className="relative flex-1">
                                            <Search
                                                size={15}
                                                className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-emerald-300/80"
                                            />
                                            <input
                                                id="companies-search"
                                                name="companies_search"
                                                type="search"
                                                value={query}
                                                onChange={(e) => setQuery(e.target.value)}
                                                aria-label={isHindi ? 'कंपनी खोजें' : 'Filter survey companies'}
                                                placeholder={
                                                    isHindi
                                                        ? 'कंपनी का नाम खोजें...'
                                                        : 'Filter hiring firms by name...'
                                                }
                                                className="w-full rounded-xl border border-emerald-400/25 bg-[#04120D]/85 py-3 pl-10 pr-9 text-sm text-white placeholder:text-slate-400 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/30"
                                            />
                                            {query && (
                                                <button
                                                    type="button"
                                                    onClick={() => setQuery('')}
                                                    aria-label={isHindi ? 'खोज साफ करें' : 'Clear search'}
                                                    className="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-lg p-1 text-slate-400 hover:bg-white/10 hover:text-white"
                                                >
                                                    <X size={14} />
                                                </button>
                                            )}
                                        </div>
                                        <Link
                                            href={localizedPath('/jobs')}
                                            className="group sr-cta-sheen inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-emerald-600/25 transition hover:from-[#439600] hover:to-emerald-500"
                                        >
                                            <RollButtonContent>
                                                <span>{t.browseJobs}</span>
                                                <ArrowRight size={15} />
                                            </RollButtonContent>
                                        </Link>
                                    </div>
                                </div>

                                {/* Right: Bespoke Low-Key Twilight Infrastructure Corridor Living Photo */}
                                <div className="relative min-h-[250px] border-t border-emerald-500/15 lg:col-span-6 lg:min-h-[360px] lg:border-l lg:border-t-0">
                                    <LivingPhotoStage
                                        src="/images/cinematic/companies-network-twilight.jpg"
                                        depthSrc="/images/cinematic/companies-network-twilight-depth.jpg"
                                        alt="Low-key twilight aerial view of an illuminated infrastructure interchange and survey engineering corridor with emerald sightlines"
                                        preset="network-radar"
                                        intensity={0.76}
                                        priority
                                        className="h-full w-full"
                                    >
                                        <div className="flex h-full flex-col justify-between bg-gradient-to-t from-[#030B08]/80 via-transparent to-[#030B08]/25 p-5">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/35 bg-[#04120D]/80 px-3 py-1 font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-300 backdrop-blur-md">
                                                    <span className="h-1.5 w-1.5 rounded-full bg-[#80D000] animate-pulse" />
                                                    ACTIVE HIRING CORRIDOR
                                                </span>
                                                <span className="rounded-full border border-white/15 bg-[#04120D]/75 px-2.5 py-1 font-mono text-[10px] text-slate-200 backdrop-blur-md tabular-nums">
                                                    {filteredCompanies.length} / {(companies ?? []).length}
                                                </span>
                                            </div>
                                            <p className="max-w-sm text-xs font-medium text-emerald-100/90">
                                                {isHindi
                                                    ? 'सत्यापित भूमि सर्वेक्षण, GIS और इंफ्रास्ट्रक्चर इंजीनियरिंग टीमें'
                                                    : 'Verified land surveying, CAD, GIS, and civil infrastructure teams'}
                                            </p>
                                        </div>
                                    </LivingPhotoStage>
                                </div>
                            </div>
                        </OpticalDepthFrame>
                    </section>

                    {/* Phase 4B: Widescreen Directory Grid */}
                    <section id="companies-directory" className="mt-10">
                        <div
                            id="companies-grid"
                            className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4"
                        >
                            {filteredCompanies.map((company) => {
                                const params = new URLSearchParams();
                                params.set('search', company.company);
                                const jobsHref = `${localizedPath('/jobs')}?${params.toString()}`;

                                return (
                                    <div key={company.company} className="company-card-item h-full">
                                        <Tilt3DCard
                                            maxTilt={4.5}
                                            scaleOnHover={1.014}
                                            className={`group flex h-full flex-col justify-between rounded-2xl border p-6 transition-all ${isDark
                                                ? 'border-emerald-500/20 bg-[#0A1F17] hover:border-emerald-400/50 hover:shadow-[0_14px_40px_rgba(0,0,0,0.45)]'
                                                : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/50 hover:shadow-md'
                                                }`}
                                        >
                                            <div className="flex items-center gap-4">
                                                <div className="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 font-bold text-white shadow-md shadow-emerald-600/20 transition-transform duration-300 group-hover:scale-105">
                                                    {company.company_image && !brokenLogos[company.company] ? (
                                                        <img
                                                            src={company.company_image}
                                                            alt={`${company.company} logo`}
                                                            width={48}
                                                            height={48}
                                                            loading="lazy"
                                                            decoding="async"
                                                            className="h-full w-full object-cover"
                                                            onError={() =>
                                                                setBrokenLogos((prev) => ({
                                                                    ...prev,
                                                                    [company.company]: true,
                                                                }))
                                                            }
                                                        />
                                                    ) : (
                                                        (company.company ?? 'C').charAt(0).toUpperCase()
                                                    )}
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <h2 className="truncate text-lg font-bold">
                                                        {company.company}
                                                    </h2>
                                                    <div className={`text-sm font-medium tabular-nums ${isDark ? 'text-emerald-300' : 'text-[#3A8400]'}`}>
                                                        <CountUpMetric value={company.jobs_count} duration={0.7} />{' '}
                                                        {Number(company.jobs_count) === 1 ? t.openRole : t.openRoles}
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="mt-5 flex items-center justify-end border-t border-emerald-500/10 pt-4">
                                                <Link
                                                    href={jobsHref}
                                                    className={`inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-sm font-semibold transition-colors ${isDark
                                                        ? 'bg-emerald-500/15 text-emerald-300 hover:bg-emerald-500/25'
                                                        : 'bg-emerald-50 text-[#3A8400] hover:bg-emerald-100'
                                                        }`}
                                                >
                                                    <span>{t.viewJobs}</span>
                                                    <ArrowRight size={14} className="transition-transform duration-200 group-hover:translate-x-0.5" />
                                                </Link>
                                            </div>
                                        </Tilt3DCard>
                                    </div>
                                );
                            })}
                        </div>

                        {filteredCompanies.length === 0 && (
                            <div
                                className={`mt-10 rounded-2xl border p-10 text-center animate-fadeUp ${isDark
                                    ? 'border-emerald-500/20 bg-[#0A1F17]'
                                    : 'border-emerald-100 bg-white'
                                    }`}
                            >
                                <h2 className="text-lg font-bold">{t.emptyTitle}</h2>
                                <div className={`mt-2 ${isDark ? 'text-slate-400' : 'text-[#4B6358]'}`}>
                                    {query
                                        ? isHindi
                                            ? `"${query}" से मेल खाने वाली कोई कंपनी नहीं मिली।`
                                            : `No listed firms match "${query}".`
                                        : t.emptyBody}
                                </div>
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
            );
}

            export default function Companies({companies}) {
    return (
            <ThemeProvider>
                <LanguageProvider>
                    <HomepageLayout>
                        <CompaniesContent companies={companies} />
                    </HomepageLayout>
                </LanguageProvider>
            </ThemeProvider>
            );
}
