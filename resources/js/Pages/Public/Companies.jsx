import { useEffect, useRef, useState } from 'react';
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
import { ArrowRight, Building2 } from 'lucide-react';

function CompaniesContent({ companies }) {
    const { isDark } = useTheme();
    const { locale, copy, localizedPath } = useLanguage();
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

    useEffect(() => {
        if (!rootRef.current || prefersReducedMotion()) return undefined;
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
            className={`relative min-h-[75vh] overflow-hidden pt-28 pb-20 transition-colors duration-300 ${
                isDark
                    ? 'bg-gradient-to-b from-[#04120D] via-[#061A13] to-[#04120D] text-white'
                    : 'bg-gradient-to-b from-[#F8FAF9] via-white to-[#F2F7F4] text-[#06281E]'
            }`}
        >
            <div className="pointer-events-none absolute -top-24 -right-24 h-80 w-80 rounded-full bg-[#50B000]/15 blur-3xl" />

            <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-end justify-between gap-4 border-b border-emerald-500/15 pb-8">
                    <div>
                        <span
                            className={`inline-flex items-center gap-2 rounded-full border px-3.5 py-1 text-xs font-bold uppercase tracking-wider ${
                                isDark
                                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                    : 'border-emerald-200 bg-emerald-50 text-[#3A8400]'
                            }`}
                        >
                            <Building2 size={14} />
                            {t.badge} (<CountUpMetric value={(companies ?? []).length} trigger="mount" duration={0.7} />)
                        </span>
                        <SplitHeading as="h1" variant="lines" immediate className="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">
                            {t.h1}
                        </SplitHeading>
                        <PixelBarPrimitive align="left" className="mt-3" widthClass="w-20" />
                        <p className={`mt-3 max-w-2xl text-sm sm:text-base ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                            {t.intro}
                        </p>
                    </div>
                    <Link
                        href={localizedPath('/jobs')}
                        className="group sr-cta-sheen inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-emerald-600/20 transition hover:from-[#439600] hover:to-emerald-500"
                    >
                        <RollButtonContent>
                            <span>{t.browseJobs}</span>
                            <ArrowRight size={15} />
                        </RollButtonContent>
                    </Link>
                </div>

                <div id="companies-grid" className="mt-10 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    {(companies ?? []).map((company) => {
                        const params = new URLSearchParams();
                        params.set('search', company.company);
                        const jobsHref = `${localizedPath('/jobs')}?${params.toString()}`;

                        return (
                            <div key={company.company} className="company-card-item h-full">
                                <Tilt3DCard
                                    maxTilt={4.5}
                                    scaleOnHover={1.014}
                                    className={`group flex h-full flex-col justify-between rounded-2xl border p-6 transition-colors ${
                                        isDark
                                            ? 'border-emerald-500/20 bg-[#0A1F17] hover:border-emerald-400/45'
                                            : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/45 hover:shadow-md'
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
                                            <div className={`text-sm ${isDark ? 'text-emerald-300' : 'text-[#3A8400]'}`}>
                                                <CountUpMetric value={company.jobs_count} duration={0.7} /> {Number(company.jobs_count) === 1 ? t.openRole : t.openRoles}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="mt-5 flex items-center justify-end">
                                        <Link
                                            href={jobsHref}
                                            className={`inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-sm font-semibold transition-colors ${
                                                isDark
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

                {(!companies || companies.length === 0) && (
                    <div
                        className={`mt-10 rounded-2xl border p-10 text-center animate-fadeUp ${
                            isDark
                                ? 'border-emerald-500/20 bg-[#0A1F17]'
                                : 'border-emerald-100 bg-white'
                        }`}
                    >
                        <h2 className="text-lg font-bold">{t.emptyTitle}</h2>
                        <div className={`mt-2 ${isDark ? 'text-slate-400' : 'text-[#4B6358]'}`}>
                            {t.emptyBody}
                        </div>
                    </div>
                )}
            </div>
        </div>
        </>
    );
}

export default function Companies({ companies }) {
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
