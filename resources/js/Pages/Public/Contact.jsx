import { useEffect, useRef } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import { ThemeProvider, useTheme } from '@/Contexts/ThemeContext';
import { LanguageProvider, useLanguage } from '@/Contexts/LanguageContext';
import HomepageLayout, { useBookDemo } from '@/Layouts/HomepageLayout';
import {
    buildContactSchema,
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
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';
import {
    CalendarCheck,
    CheckCircle2,
    Clock,
    Globe,
    Mail,
    MapPin,
    Send,
    ShieldCheck,
} from 'lucide-react';

function ContactContent() {
    const { isDark } = useTheme();
    const { openDemo } = useBookDemo();
    const { locale, isHindi, copy, localizedPath } = useLanguage();
    const { flash, seo } = usePage().props;
    const t = copy.contact;
    const origin = resolveSeoOrigin(seo);
    const pageTitle = t.seo.title;
    const pageDescription = t.seo.description;
    const canonical = `${origin}${localizedPath('/contact')}`;
    const ogImage = `${origin}/images/Logo_1.jpeg`;
    const alternates = seo?.alternates || {};
    const ogLocale = seo?.og_locale || (locale === 'hi' ? 'hi_IN' : 'en_US');
    const ogLocaleAlt = seo?.og_locale_alternate || (locale === 'hi' ? 'en_US' : 'hi_IN');
    const rootRef = useRef(null);
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        subject: '',
        message: '',
    });

    useEffect(() => {
        if (!rootRef.current || prefersReducedMotion()) return undefined;
        registerPublicGsapPlugins();

        const ctx = gsap.context(() => {
            gsap.from('.contact-info-panel', {
                x: -24,
                opacity: 0,
                duration: 0.65,
                delay: 0.1,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
            });
            gsap.from('.contact-form-panel', {
                x: 24,
                opacity: 0,
                duration: 0.65,
                delay: 0.16,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
            });
        }, rootRef);

        return () => ctx.revert();
    }, []);

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('contact.submit'), {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    const inputClasses = `mt-2 w-full rounded-xl border px-4 py-3 text-sm transition focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 ${
        isDark
            ? 'border-emerald-500/25 bg-[#04120D] text-white placeholder:text-slate-500 focus:border-[#50B000]'
            : 'border-slate-200 bg-[#F8FAF9] text-[#06281E] placeholder:text-slate-400 focus:border-[#50B000] focus:bg-white'
    }`;

    const infoIcons = { email: Mail, portal: Globe, response: Clock, coverage: MapPin };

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
                {serializeJsonLd(buildContactSchema(origin, pageTitle, pageDescription, locale))}
            </script>
        </Head>
        <div
            ref={rootRef}
            className={`relative overflow-hidden pt-28 pb-20 transition-colors duration-300 ${
                isDark
                    ? 'bg-gradient-to-b from-[#04120D] via-[#061A13] to-[#04120D] text-white'
                    : 'bg-gradient-to-b from-[#F8FAF9] via-white to-[#F2F7F4] text-[#06281E]'
            }`}
        >
            <div className="pointer-events-none absolute -top-24 -right-24 h-80 w-80 rounded-full bg-[#50B000]/15 blur-3xl" />
            <div className="pointer-events-none absolute bottom-12 -left-24 h-72 w-72 rounded-full bg-emerald-500/15 blur-3xl" />

            <div className="relative mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                {/* Header */}
                <div className="mx-auto max-w-3xl text-center">
                    <span
                        className={`inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-bold uppercase tracking-wider ${
                            isDark
                                ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                : 'border-emerald-200 bg-emerald-50 text-[#3A8400]'
                        }`}
                    >
                        <Mail size={14} />
                        {t.badge}
                    </span>
                    <SplitHeading as="h1" variant="lines" immediate className="mt-4 text-3xl font-extrabold tracking-tight sm:text-5xl">
                        {t.h1}
                    </SplitHeading>
                    <PixelBarPrimitive className="mt-4" widthClass="w-28" />
                    <p className={`mt-4 text-base ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                        {t.intro}
                    </p>
                </div>

                {/* Split Info + Form */}
                <div className="mt-12 grid gap-8 lg:grid-cols-12 lg:items-start">
                    {/* Left Telemetry Support Card */}
                    <div className="contact-info-panel lg:col-span-5">
                        <Tilt3DCard
                            maxTilt={4.5}
                            scaleOnHover={1.008}
                            glowColor="rgba(128, 208, 0, 0.14)"
                            className="rounded-3xl border border-emerald-500/25 bg-gradient-to-br from-[#04120D] via-[#08241C] to-[#0D3526] p-7 text-white shadow-2xl"
                        >
                            <span className="inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-[#80D000]">
                                <span className="h-2 w-2 rounded-full bg-[#80D000] animate-pulse" />
                                {isHindi ? t.supportBadge : <ScrambleText text={t.supportBadge} trigger="mount" duration={0.75} />}
                            </span>

                            <h2 className="mt-4 text-2xl font-extrabold leading-snug">
                                {t.supportHeading}
                            </h2>
                            <p className="mt-2.5 text-sm leading-relaxed text-slate-300">
                                {t.supportBody}
                            </p>

                            <div className="mt-6 space-y-3">
                                {t.infoItems.map((item) => {
                                    const ItemIcon = infoIcons[item.key] || Mail;
                                    return (
                                        <div
                                            key={item.key}
                                            className="sr-spec-row flex items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-4 py-3"
                                        >
                                            <span aria-hidden="true" className="sr-spec-wipe bg-emerald-400/10" />
                                            <ItemIcon size={17} className="relative z-10 shrink-0 text-[#80D000]" />
                                            <div className="relative z-10 min-w-0 flex-1">
                                                <div className="text-[11px] uppercase tracking-wider text-slate-400">{item.label}</div>
                                                {item.key === 'email' ? (
                                                    <a
                                                        href={`mailto:${item.value}`}
                                                        className="block truncate text-sm font-semibold text-white hover:text-[#80D000]"
                                                    >
                                                        {item.value}
                                                    </a>
                                                ) : (
                                                    <div className="truncate text-sm font-semibold text-white">{item.value}</div>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            <div className="mt-6 rounded-2xl border border-emerald-400/25 bg-emerald-500/10 p-4">
                                <h3 className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[#80D000]">
                                    <ShieldCheck size={15} />
                                    {t.walkthroughTitle}
                                </h3>
                                <p className="mt-1.5 text-xs text-slate-300">
                                    {t.walkthroughBody}
                                </p>
                                <button
                                    type="button"
                                    onClick={openDemo}
                                    className="group sr-cta-sheen mt-3 inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2 text-xs font-bold text-[#08241C] transition hover:bg-emerald-50"
                                >
                                    <RollButtonContent>
                                        <CalendarCheck size={14} />
                                        <span>{t.walkthroughCta}</span>
                                    </RollButtonContent>
                                </button>
                            </div>
                        </Tilt3DCard>
                    </div>

                    {/* Right Form Panel */}
                    <div className="contact-form-panel lg:col-span-7">
                        <AnimatePresence>
                            {flash?.success && (
                                <motion.div
                                    initial={{ opacity: 0, y: -10, scale: 0.96 }}
                                    animate={{ opacity: 1, y: 0, scale: 1 }}
                                    exit={{ opacity: 0, y: -8 }}
                                    transition={{ duration: 0.3, ease: [0.22, 1, 0.36, 1] }}
                                    className={`mb-6 flex items-center gap-3 rounded-2xl border px-5 py-4 text-sm font-semibold ${
                                        isDark
                                            ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-200'
                                            : 'border-emerald-200 bg-emerald-50 text-[#2E6B00]'
                                    }`}
                                >
                                    <CheckCircle2 size={20} className="shrink-0 text-[#50B000]" />
                                    <span>{flash.success}</span>
                                </motion.div>
                            )}
                        </AnimatePresence>

                        <form
                            onSubmit={handleSubmit}
                            className={`rounded-3xl border p-6 shadow-xl sm:p-8 space-y-5 ${
                                isDark
                                    ? 'border-emerald-500/20 bg-[#0A1F17] shadow-black/40'
                                    : 'border-emerald-100 bg-white shadow-emerald-950/5'
                            }`}
                        >
                            <div>
                                <h2 className="text-xl font-bold">{t.formHeading}</h2>
                                <p className={`mt-1 text-xs ${isDark ? 'text-slate-400' : 'text-[#4B6358]'}`}>
                                    {t.formIntro}
                                </p>
                            </div>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label htmlFor="contact-name" className="block text-xs font-bold uppercase tracking-wider opacity-80">
                                        {t.nameLabel}
                                    </label>
                                    <input
                                        id="contact-name"
                                        value={data.name}
                                        onChange={(e) => setData('name', e.target.value)}
                                        placeholder={t.namePlaceholder}
                                        className={inputClasses}
                                    />
                                    {errors.name && <div className="mt-1 text-xs font-medium text-rose-500">{errors.name}</div>}
                                </div>
                                <div>
                                    <label htmlFor="contact-email" className="block text-xs font-bold uppercase tracking-wider opacity-80">
                                        {t.emailLabel}
                                    </label>
                                    <input
                                        id="contact-email"
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        placeholder={t.emailPlaceholder}
                                        className={inputClasses}
                                    />
                                    {errors.email && <div className="mt-1 text-xs font-medium text-rose-500">{errors.email}</div>}
                                </div>
                            </div>

                            <div>
                                <label htmlFor="contact-subject" className="block text-xs font-bold uppercase tracking-wider opacity-80">
                                    {t.subjectLabel}
                                </label>
                                <input
                                    id="contact-subject"
                                    value={data.subject}
                                    onChange={(e) => setData('subject', e.target.value)}
                                    placeholder={t.subjectPlaceholder}
                                    className={inputClasses}
                                />
                                {errors.subject && <div className="mt-1 text-xs font-medium text-rose-500">{errors.subject}</div>}
                            </div>

                            <div>
                                <label htmlFor="contact-message" className="block text-xs font-bold uppercase tracking-wider opacity-80">
                                    {t.messageLabel}
                                </label>
                                <textarea
                                    id="contact-message"
                                    rows={6}
                                    value={data.message}
                                    onChange={(e) => setData('message', e.target.value)}
                                    placeholder={t.messagePlaceholder}
                                    className={inputClasses}
                                />
                                {errors.message && <div className="mt-1 text-xs font-medium text-rose-500">{errors.message}</div>}
                            </div>

                            <div className="flex justify-end pt-2">
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="group sr-cta-sheen inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-7 py-3.5 text-sm font-bold text-white shadow-lg shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500 disabled:opacity-60"
                                >
                                    <RollButtonContent>
                                        <Send size={15} />
                                        <span>{processing ? t.submitting : t.submit}</span>
                                    </RollButtonContent>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        </>
    );
}

export default function Contact() {
    return (
        <ThemeProvider>
            <LanguageProvider>
                <HomepageLayout>
                    <ContactContent />
                </HomepageLayout>
            </LanguageProvider>
        </ThemeProvider>
    );
}

