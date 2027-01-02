import { Head, Link, usePage } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";
import { motion } from "framer-motion";
import { ThemeProvider, useTheme } from "@/Contexts/ThemeContext";
import { LanguageProvider, useLanguage } from "@/Contexts/LanguageContext";
import HomepageLayout from "@/Layouts/HomepageLayout";
import {
    LivingPhotoStage,
    OpticalDepthFrame,
    SplitHeading,
} from "@/Components/PublicMotion";
import {
    buildLegalSchema,
    resolveSeoOrigin,
    serializeJsonLd,
} from "@/lib/seoSchema";
import {
    gsap,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from "@/lib/motionConfig";
import {
    ArrowLeft,
    BookOpen,
    CalendarClock,
    FileText,
    ShieldCheck,
    UserCheck,
} from "lucide-react";

function formatLastUpdated(value) {
    if (!value) {
        return null;
    }

    const parsed = new Date(String(value).replace(" ", "T"));
    if (Number.isNaN(parsed.getTime())) {
        return String(value);
    }

    return parsed.toLocaleDateString("en-US", {
        year: "numeric",
        month: "short",
        day: "numeric",
    });
}

function LegalPageContent({ page }) {
    const { isDark } = useTheme();
    const { locale, isHindi, copy, localizedPath } = useLanguage();
    const { seo } = usePage().props;
    const t = copy.legal;
    const origin = resolveSeoOrigin(seo);

    const pageKey = page?.key || "privacy_policy";
    const isPrivacy = pageKey === "privacy_policy";
    const pageTitle =
        page?.title ||
        (isPrivacy ? t.privacyTab : t.termsTab);
    const seoTitle = isPrivacy ? t.seoPrivacy.title : t.seoTerms.title;
    const seoDescription = isPrivacy ? t.seoPrivacy.description : t.seoTerms.description;
    const slug = page?.slug || (isPrivacy ? "privacy-policy" : "terms-and-conditions");
    const canonical = `${origin}${localizedPath(`/${slug}`)}`;
    const ogImage = `${origin}/images/Logo_1.jpeg`;
    const alternates = seo?.alternates || {};
    const ogLocale = seo?.og_locale || (locale === "hi" ? "hi_IN" : "en_US");
    const ogLocaleAlt = seo?.og_locale_alternate || (locale === "hi" ? "en_US" : "hi_IN");

    const inlineHtml = page?.sanitized_body_html || page?.content_html || "";
    const formattedDate = formatLastUpdated(page?.last_updated);

    const HeroIcon = isPrivacy ? ShieldCheck : FileText;
    const legalRootRef = useRef(null);
    const articleRef = useRef(null);
    const [tocItems, setTocItems] = useState([]);
    const [activeSectionId, setActiveSectionId] = useState("");

    useEffect(() => {
        const container = articleRef.current;
        if (!container) {
            setTocItems([]);
            return undefined;
        }

        const headings = Array.from(container.querySelectorAll("h2"));
        const extracted = headings.map((heading, idx) => {
            const text = (heading.textContent || "").trim();
            const slugId =
                heading.id ||
                `clause-${idx + 1}-${text
                    .toLowerCase()
                    .replace(/[^a-z0-9]+/g, "-")
                    .replace(/^-|-$/g, "")
                    .slice(0, 36)}`;
            heading.id = slugId;
            heading.classList.add("scroll-mt-28");
            return { id: slugId, text: text || `Section ${idx + 1}`, num: String(idx + 1).padStart(2, "0") };
        });

        setTocItems(extracted);
        setActiveSectionId(extracted[0]?.id || "");

        if (extracted.length === 0 || typeof IntersectionObserver === "undefined") {
            return undefined;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries.find((entry) => entry.isIntersecting);
                if (visible?.target?.id) {
                    setActiveSectionId(visible.target.id);
                }
            },
            { rootMargin: "-18% 0px -68% 0px", threshold: 0.05 }
        );

        headings.forEach((h) => observer.observe(h));
        return () => observer.disconnect();
    }, [inlineHtml, pageKey]);

    useEffect(() => {
        if (!legalRootRef.current || prefersReducedMotion()) return undefined;
        registerPublicGsapPlugins();

        const ctx = gsap.context(() => {
            gsap.from(".legal-meta-pill", {
                y: 12,
                opacity: 0,
                duration: 0.45,
                stagger: 0.08,
                delay: 0.16,
                ease: "power3.out",
                clearProps: "transform,opacity",
            });
            gsap.from(".legal-doc-card", {
                y: 22,
                opacity: 0,
                duration: 0.6,
                delay: 0.15,
                ease: "power3.out",
                clearProps: "transform,opacity",
            });
        }, legalRootRef);

        return () => ctx.revert();
    }, [pageKey]);

    return (
        <>
            <Head title={seoTitle}>
                <meta head-key="description" name="description" content={seoDescription} />
                <meta head-key="robots" name="robots" content="index, follow" />
                <link head-key="canonical" rel="canonical" href={canonical} />
                {alternates.en && <link head-key="hreflang-en" rel="alternate" hrefLang="en" href={alternates.en} />}
                {alternates.hi && <link head-key="hreflang-hi" rel="alternate" hrefLang="hi" href={alternates.hi} />}
                {alternates["x-default"] && <link head-key="hreflang-x-default" rel="alternate" hrefLang="x-default" href={alternates["x-default"]} />}
                <meta head-key="og:type" property="og:type" content="website" />
                <meta head-key="og:locale" property="og:locale" content={ogLocale} />
                <meta head-key="og:locale:alternate" property="og:locale:alternate" content={ogLocaleAlt} />
                <meta head-key="og:title" property="og:title" content={seoTitle} />
                <meta head-key="og:description" property="og:description" content={seoDescription} />
                <meta head-key="og:url" property="og:url" content={canonical} />
                <meta head-key="og:image" property="og:image" content={ogImage} />
                <meta head-key="twitter:card" name="twitter:card" content="summary" />
                <meta head-key="twitter:title" name="twitter:title" content={seoTitle} />
                <meta head-key="twitter:description" name="twitter:description" content={seoDescription} />
                <meta head-key="twitter:image" name="twitter:image" content={ogImage} />
                <script type="application/ld+json" head-key="jsonld-0">
                    {serializeJsonLd(buildLegalSchema(origin, page, seoTitle, seoDescription, locale))}
                </script>
            </Head>

            <HomepageLayout>
                <div ref={legalRootRef}>
                    {/* Phase 6A: Low-Key Architectural Hero with Subtle Living CAD Horizon */}
                    <section
                        id="legal-hero"
                        className="lowkey-stage relative overflow-hidden pt-32 pb-14"
                    >
                        <div aria-hidden="true" className="pointer-events-none absolute inset-0 opacity-24">
                            <LivingPhotoStage
                                src="/images/cinematic/cad-studio-exploded.jpg"
                                depthSrc="/images/cinematic/cad-studio-exploded-depth.jpg"
                                alt=""
                                preset="cad-glass"
                                intensity={0.42}
                                interactive={false}
                                priority
                                showFilmGrain={false}
                                className="h-full w-full"
                            />
                            <div className="absolute inset-0 bg-gradient-to-b from-[#030B08]/75 via-[#061A13]/82 to-[#04120D]" />
                        </div>
                        <div className="relative z-10 mx-auto max-w-[1400px] px-4 sm:px-6 lg:px-8">
                            <Link
                                href={localizedPath("/homepage")}
                                className="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-emerald-300 transition hover:text-white"
                            >
                                <ArrowLeft size={14} />
                                {t.backHome}
                            </Link>

                            <div className="mt-5 flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
                                <div>
                                    <div className="inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/15 px-3.5 py-1 text-xs font-semibold uppercase tracking-[0.2em] text-[#80D000]">
                                        <HeroIcon size={14} />
                                        {t.badge}
                                    </div>

                                    <SplitHeading
                                        as="h1"
                                        variant="lines"
                                        immediate
                                        className="mt-4 text-3xl font-extrabold tracking-tight text-white sm:text-4xl lg:text-5xl"
                                    >
                                        {pageTitle}
                                    </SplitHeading>

                                    <div className="mt-4 flex flex-wrap items-center gap-4 text-xs text-slate-300">
                                        {formattedDate && (
                                            <span className="legal-meta-pill inline-flex items-center gap-1.5 rounded-lg border border-white/10 bg-white/5 px-3 py-1.5">
                                                <CalendarClock size={14} className="text-[#80D000]" />
                                                {t.lastUpdated}: {formattedDate}
                                            </span>
                                        )}
                                        {page?.updated_by && (
                                            <span className="legal-meta-pill inline-flex items-center gap-1.5 rounded-lg border border-white/10 bg-white/5 px-3 py-1.5">
                                                <UserCheck size={14} className="text-emerald-400" />
                                                {t.updatedBy}: {page.updated_by}
                                            </span>
                                        )}
                                    </div>
                                </div>

                                {/* Legal Page Switcher */}
                                <div className="inline-flex rounded-2xl border border-white/15 bg-white/5 p-1.5 backdrop-blur-sm self-start">
                                    <Link
                                        href={localizedPath("/privacy-policy")}
                                        className={`relative inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition ${isPrivacy
                                            ? "text-white"
                                            : "text-slate-300 hover:bg-white/10 hover:text-white"
                                            }`}
                                    >
                                        {isPrivacy && (
                                            <motion.span
                                                layoutId="legalActiveTab"
                                                transition={{ type: "spring", stiffness: 360, damping: 28 }}
                                                className="absolute inset-0 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 shadow-lg shadow-emerald-600/25"
                                            />
                                        )}
                                        <ShieldCheck size={14} className="relative z-10" />
                                        <span className="relative z-10">{t.privacyTab}</span>
                                    </Link>
                                    <Link
                                        href={localizedPath("/terms-and-conditions")}
                                        className={`relative inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition ${!isPrivacy
                                            ? "text-white"
                                            : "text-slate-300 hover:bg-white/10 hover:text-white"
                                            }`}
                                    >
                                        {!isPrivacy && (
                                            <motion.span
                                                layoutId="legalActiveTab"
                                                transition={{ type: "spring", stiffness: 360, damping: 28 }}
                                                className="absolute inset-0 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 shadow-lg shadow-emerald-600/25"
                                            />
                                        )}
                                        <FileText size={14} className="relative z-10" />
                                        <span className="relative z-10">{t.termsTab}</span>
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* Phase 6B: Widescreen Two-Column Editorial Reading Room */}
                    <section
                        id="legal-body"
                        className={`py-12 transition-colors ${isDark ? "bg-[#04120D]" : "bg-[#F8FAF9]"
                            }`}
                    >
                        <div className="mx-auto max-w-[1400px] px-4 sm:px-6 lg:px-8">
                            {isHindi && t.officialDocNote && (
                                <div className="mb-6 rounded-2xl border border-emerald-500/25 bg-emerald-500/10 px-5 py-3 text-sm text-[#1E5600] dark:text-emerald-200">
                                    {t.officialDocNote}
                                </div>
                            )}
                            <div className="grid gap-8 lg:grid-cols-12 lg:items-start">
                                {/* Sticky Left Clause Index Rail (Turns wide gutters into functional legal navigation) */}
                                <aside className="lg:sticky lg:top-24 lg:col-span-4">
                                    <OpticalDepthFrame
                                        tone="lowkey"
                                        badge={isHindi ? "दस्तावेज़ अनुक्रमणिका" : "CLAUSE INDEX"}
                                        coordinates={`${tocItems.length || 1} SECTIONS`}
                                        innerClassName="p-5 text-white"
                                    >
                                        <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-emerald-300">
                                            <BookOpen size={14} className="text-[#80D000]" />
                                            <span>{pageTitle}</span>
                                        </div>

                                        {tocItems.length > 0 ? (
                                            <nav
                                                aria-label="Legal document sections"
                                                className="mt-4 max-h-[54vh] space-y-1.5 overflow-y-auto pr-1 custom-scrollbar"
                                            >
                                                {tocItems.map((item) => {
                                                    const isCurrent = activeSectionId === item.id;
                                                    return (
                                                        <a
                                                            key={item.id}
                                                            href={`#${item.id}`}
                                                            onClick={(e) => {
                                                                e.preventDefault();
                                                                const el = document.getElementById(item.id);
                                                                el?.scrollIntoView({
                                                                    behavior: prefersReducedMotion()
                                                                        ? "auto"
                                                                        : "smooth",
                                                                    block: "start",
                                                                });
                                                                setActiveSectionId(item.id);
                                                            }}
                                                            className={`flex items-start gap-2.5 rounded-xl border px-3 py-2 text-xs transition-all ${isCurrent
                                                                ? "border-emerald-400/50 bg-emerald-500/15 font-semibold text-white"
                                                                : "border-transparent text-slate-300 hover:border-white/10 hover:bg-white/5 hover:text-white"
                                                                }`}
                                                        >
                                                            <span className="font-mono text-[10px] font-bold text-[#80D000] tabular-nums">
                                                                {item.num}
                                                            </span>
                                                            <span className="leading-snug">{item.text}</span>
                                                        </a>
                                                    );
                                                })}
                                            </nav>
                                        ) : (
                                            <p className="mt-3 text-xs leading-relaxed text-slate-300">
                                                {seoDescription}
                                            </p>
                                        )}

                                        <div className="mt-5 border-t border-white/10 pt-3.5 text-[11px] text-slate-400">
                                            <Link
                                                href={localizedPath("/contact")}
                                                className="font-semibold text-emerald-300 transition hover:text-white"
                                            >
                                                {isHindi
                                                    ? "कानूनी प्रश्न? हमारी टीम से संपर्क करें →"
                                                    : "Questions about these terms? Contact our team →"}
                                            </Link>
                                        </div>
                                    </OpticalDepthFrame>
                                </aside>

                                {/* Editorial Document Prose Column (Optimal 65–74ch Reading Measure) */}
                                <div className="lg:col-span-8">
                                    <div
                                        className={`legal-doc-card overflow-hidden rounded-3xl border shadow-2xl ${isDark
                                            ? "border-emerald-500/20 bg-[#0A1F17] text-slate-200 shadow-black/40"
                                            : "border-emerald-100 bg-white text-slate-700 shadow-emerald-950/10"
                                            }`}
                                    >
                                        {inlineHtml ? (
                                            <article
                                                ref={articleRef}
                                                className="mx-auto max-w-[74ch] space-y-4 p-6 leading-7 sm:p-10 [&_h2]:mt-8 [&_h2]:border-b [&_h2]:border-emerald-500/20 [&_h2]:pb-2 [&_h2]:text-2xl [&_h2]:font-bold [&_h3]:mt-5 [&_h3]:text-lg [&_h3]:font-semibold [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:list-decimal [&_ol]:pl-6 [&_a]:text-[#3A8400] [&_a]:underline dark:[&_a]:text-emerald-300"
                                                dangerouslySetInnerHTML={{ __html: inlineHtml }}
                                            />
                                        ) : (
                                            <div className="p-8 text-center text-slate-600 dark:text-slate-300">
                                                {t.noContent}: {pageTitle}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </HomepageLayout>
        </>
    );
}

export default function LegalPage({ page }) {
    return (
        <ThemeProvider>
            <LanguageProvider>
                <LegalPageContent page={page} />
            </LanguageProvider>
        </ThemeProvider>
    );
}
