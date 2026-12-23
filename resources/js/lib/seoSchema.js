/**
 * Verified bilingual (English `en` & Hindi `hi`) Schema.org JSON-LD builders
 * for Track My Survey public pages. All nodes reflect verified application
 * capabilities and live props only.
 */

export const BRAND_NAME = 'Track My Survey';
export const BRAND_ALT_NAME = 'TrackMySurvey';
export const SUPPORT_EMAIL = 'support@trackmysurvey.com';
export const DEFAULT_OG_IMAGE_PATH = '/images/Logo_1.jpeg';

const LOCALIZED_META = {
    en: {
        homeLabel: 'Home',
        aboutLabel: 'About Us',
        contactLabel: 'Contact Us',
        companiesLabel: 'Companies',
        jobsLabel: 'Browse Jobs',
        companiesListName: 'Hiring Companies on Track My Survey',
        jobsListName: 'Active Surveying & Engineering Openings',
        slogan: 'Every Project. Every Team. Every Field Operation. Connected.',
        orgDescription:
            'Track My Survey is a simple business management platform built for land surveying companies, infrastructure surveyors, and engineering firms.',
        siteDescription: 'Simple Surveying Business Management & Field Operations Software',
        softwareDescription:
            'Manage land survey projects, live Google Maps team tracking, GPS attendance, vehicles, fuel, CAD approvals, and billing in one simple platform.',
        featureList: [
            'All Projects in One Dashboard',
            'Live Team Location on Google Maps',
            'Daily Route & Movement Tracking',
            'Survey Team Management',
            'Driver & Vehicle Management',
            'Daily Work & Progress Logs',
            'Site Photos & Documents',
            'Supervisor & Admin Dashboard',
            'Multi-Location Survey Control',
        ],
    },
    hi: {
        homeLabel: 'होम',
        aboutLabel: 'हमारे बारे में',
        contactLabel: 'संपर्क करें',
        companiesLabel: 'कंपनियां',
        jobsLabel: 'जॉब्स देखें',
        companiesListName: 'Track My Survey पर हायरिंग कंपनियां',
        jobsListName: 'सर्वे और इंजीनियरिंग की सक्रिय नौकरियां',
        slogan: 'हर प्रोजेक्ट. हर टीम. हर फील्ड काम. एक जगह जुड़ा हुआ।',
        orgDescription:
            'Track My Survey लैंड सर्वेइंग कंपनियों, इंफ्रास्ट्रक्चर सर्वेयर और इंजीनियरिंग फर्मों के लिए बना एक आसान बिजनेस मैनेजमेंट सॉफ्टवेयर है।',
        siteDescription: 'सर्वे बिजनेस मैनेजमेंट और फील्ड काम का आसान सॉफ्टवेयर',
        softwareDescription:
            'लैंड सर्वे प्रोजेक्ट, Google Maps लाइव टीम ट्रैकिंग, GPS हाजिरी, गाड़ी, फ्यूल, CAD ड्राइंग अप्रूवल और बिलिंग को एक आसान प्लेटफॉर्म में मैनेज करें।',
        featureList: [
            'सभी प्रोजेक्ट एक ही डैशबोर्ड पर',
            'Google Maps पर लाइव टीम लोकेशन',
            'रोज़ का रूट और मूवमेंट ट्रैकिंग',
            'सर्वे टीम मैनेजमेंट',
            'ड्राइवर और गाड़ी मैनेजमेंट',
            'रोज़ के काम और प्रोग्रेस का रिकॉर्ड',
            'साइट फोटो और जरूरी दस्तावेज़',
            'सुपरवाइजर और एडमिन डैशबोर्ड',
            'कई शहरों और लोकेशन का मैनेजमेंट',
        ],
    },
};

function getLocaleMeta(locale) {
    const lang = locale === 'hi' ? 'hi' : 'en';
    return { lang, prefix: lang === 'hi' ? '/hi' : '', text: LOCALIZED_META[lang] };
}

export function resolveSeoOrigin(seoProp) {
    if (seoProp && typeof seoProp.origin === 'string' && seoProp.origin.trim() !== '') {
        return seoProp.origin.replace(/\/+$/, '');
    }
    if (typeof window !== 'undefined' && window.location?.origin) {
        return window.location.origin.replace(/\/+$/, '');
    }
    return 'https://trackmysurvey.com';
}

export function resolveAbsoluteUrl(origin, maybeRelative) {
    if (!maybeRelative || typeof maybeRelative !== 'string') {
        return null;
    }
    const trimmed = maybeRelative.trim();
    if (!trimmed) {
        return null;
    }
    if (trimmed.startsWith('http://') || trimmed.startsWith('https://')) {
        return trimmed;
    }
    return `${origin}/${trimmed.replace(/^\/+/, '')}`;
}

export function serializeJsonLd(schema) {
    return JSON.stringify(schema)
        .replace(/</g, '\\u003c')
        .replace(/<!--/g, '\\u003c!--');
}

function organizationNode(origin, locale = 'en') {
    const { prefix, text } = getLocaleMeta(locale);
    return {
        '@type': 'Organization',
        '@id': `${origin}${prefix}/#organization`,
        name: BRAND_NAME,
        alternateName: BRAND_ALT_NAME,
        url: `${origin}${prefix}/homepage`,
        logo: {
            '@type': 'ImageObject',
            url: `${origin}${DEFAULT_OG_IMAGE_PATH}`,
        },
        slogan: text.slogan,
        description: text.orgDescription,
        email: SUPPORT_EMAIL,
        contactPoint: {
            '@type': 'ContactPoint',
            contactType: 'customer support',
            email: SUPPORT_EMAIL,
            url: `${origin}${prefix}/contact`,
            availableLanguage: ['en', 'hi'],
        },
    };
}

function websiteNode(origin, locale = 'en') {
    const { lang, prefix, text } = getLocaleMeta(locale);
    return {
        '@type': 'WebSite',
        '@id': `${origin}${prefix}/#website`,
        url: `${origin}${prefix}/homepage`,
        name: BRAND_NAME,
        description: text.siteDescription,
        publisher: { '@id': `${origin}${prefix}/#organization` },
        inLanguage: lang,
    };
}

function breadcrumbNode(origin, canonical, label, locale = 'en') {
    const { prefix, text } = getLocaleMeta(locale);
    return {
        '@type': 'BreadcrumbList',
        '@id': `${canonical}#breadcrumb`,
        itemListElement: [
            {
                '@type': 'ListItem',
                position: 1,
                name: text.homeLabel,
                item: `${origin}${prefix}/homepage`,
            },
            {
                '@type': 'ListItem',
                position: 2,
                name: label,
                item: canonical,
            },
        ],
    };
}

export function buildHomepageSchema(origin, locale = 'en') {
    const { lang, prefix, text } = getLocaleMeta(locale);
    const canonical = `${origin}${prefix}/homepage`;
    return {
        '@context': 'https://schema.org',
        '@graph': [
            organizationNode(origin, lang),
            websiteNode(origin, lang),
            {
                '@type': 'SoftwareApplication',
                '@id': `${origin}${prefix}/#software`,
                name: BRAND_NAME,
                url: canonical,
                applicationCategory: 'BusinessApplication',
                operatingSystem: 'Web',
                inLanguage: lang,
                description: text.softwareDescription,
                featureList: text.featureList,
                provider: { '@id': `${origin}${prefix}/#organization` },
                publisher: { '@id': `${origin}${prefix}/#organization` },
            },
        ],
    };
}

export function buildAboutSchema(origin, title, description, locale = 'en') {
    const { lang, prefix, text } = getLocaleMeta(locale);
    const canonical = `${origin}${prefix}/about`;
    return {
        '@context': 'https://schema.org',
        '@graph': [
            {
                '@type': 'AboutPage',
                '@id': `${canonical}#webpage`,
                url: canonical,
                name: title,
                description,
                isPartOf: { '@id': `${origin}${prefix}/#website` },
                about: { '@id': `${origin}${prefix}/#organization` },
                mainEntity: { '@id': `${origin}${prefix}/#organization` },
                breadcrumb: { '@id': `${canonical}#breadcrumb` },
                inLanguage: lang,
            },
            organizationNode(origin, lang),
            breadcrumbNode(origin, canonical, text.aboutLabel, lang),
        ],
    };
}

export function buildContactSchema(origin, title, description, locale = 'en') {
    const { lang, prefix, text } = getLocaleMeta(locale);
    const canonical = `${origin}${prefix}/contact`;
    return {
        '@context': 'https://schema.org',
        '@graph': [
            {
                '@type': 'ContactPage',
                '@id': `${canonical}#webpage`,
                url: canonical,
                name: title,
                description,
                isPartOf: { '@id': `${origin}${prefix}/#website` },
                mainEntity: { '@id': `${origin}${prefix}/#organization` },
                breadcrumb: { '@id': `${canonical}#breadcrumb` },
                inLanguage: lang,
            },
            organizationNode(origin, lang),
            breadcrumbNode(origin, canonical, text.contactLabel, lang),
        ],
    };
}

export function buildCompaniesSchema(origin, title, description, companies = [], locale = 'en') {
    const { lang, prefix, text } = getLocaleMeta(locale);
    const canonical = `${origin}${prefix}/companies`;
    const listItems = (companies || [])
        .filter((c) => c && c.company)
        .slice(0, 50)
        .map((c, idx) => {
            const logoUrl = resolveAbsoluteUrl(origin, c.company_image);
            const item = {
                '@type': 'Organization',
                name: String(c.company),
                url: `${origin}${prefix}/jobs?search=${encodeURIComponent(String(c.company))}`,
            };
            if (logoUrl) {
                item.logo = logoUrl;
            }
            return {
                '@type': 'ListItem',
                position: idx + 1,
                item,
            };
        });

    const webpage = {
        '@type': 'CollectionPage',
        '@id': `${canonical}#webpage`,
        url: canonical,
        name: title,
        description,
        isPartOf: { '@id': `${origin}${prefix}/#website` },
        breadcrumb: { '@id': `${canonical}#breadcrumb` },
        inLanguage: lang,
    };

    const graph = [webpage];
    if (listItems.length > 0) {
        webpage.mainEntity = { '@id': `${canonical}#itemlist` };
        graph.push({
            '@type': 'ItemList',
            '@id': `${canonical}#itemlist`,
            name: text.companiesListName,
            numberOfItems: listItems.length,
            itemListElement: listItems,
        });
    }
    graph.push(breadcrumbNode(origin, canonical, text.companiesLabel, lang));

    return {
        '@context': 'https://schema.org',
        '@graph': graph,
    };
}

export function buildJobsSchema(origin, title, description, jobs = [], pagination = null, locale = 'en') {
    const { lang, prefix, text } = getLocaleMeta(locale);
    const canonical = `${origin}${prefix}/jobs`;
    const currentPage = Number(pagination?.current_page || 1);
    const perPage = Number(pagination?.per_page || 24);
    const offset = Math.max(0, currentPage - 1) * perPage;

    const listItems = (jobs || [])
        .filter((j) => j && j.title)
        .slice(0, 50)
        .map((j, idx) => ({
            '@type': 'ListItem',
            position: offset + idx + 1,
            name: String(j.title),
            url: `${canonical}?search=${encodeURIComponent(String(j.title))}`,
        }));

    const webpage = {
        '@type': 'CollectionPage',
        '@id': `${canonical}#webpage`,
        url: canonical,
        name: title,
        description,
        isPartOf: { '@id': `${origin}${prefix}/#website` },
        breadcrumb: { '@id': `${canonical}#breadcrumb` },
        inLanguage: lang,
    };

    const graph = [webpage];
    if (listItems.length > 0) {
        webpage.mainEntity = { '@id': `${canonical}#itemlist` };
        graph.push({
            '@type': 'ItemList',
            '@id': `${canonical}#itemlist`,
            name: text.jobsListName,
            itemListOrder: 'https://schema.org/ItemListOrderDescending',
            numberOfItems: Number(pagination?.total || listItems.length),
            itemListElement: listItems,
        });
    }
    graph.push(breadcrumbNode(origin, canonical, text.jobsLabel, lang));

    return {
        '@context': 'https://schema.org',
        '@graph': graph,
    };
}

export function buildLegalSchema(origin, page, title, description, locale = 'en') {
    const { lang, prefix } = getLocaleMeta(locale);
    const slug = page?.slug || 'privacy-policy';
    const canonical = `${origin}${prefix}/${slug}`;
    const displayName =
        lang === 'hi'
            ? slug === 'terms-and-conditions'
                ? 'नियम और शर्तें'
                : 'प्राइवेसी पॉलिसी'
            : page?.title || title;

    const webpage = {
        '@type': 'WebPage',
        '@id': `${canonical}#webpage`,
        url: canonical,
        name: displayName,
        description,
        isPartOf: { '@id': `${origin}${prefix}/#website` },
        publisher: { '@id': `${origin}${prefix}/#organization` },
        breadcrumb: { '@id': `${canonical}#breadcrumb` },
        inLanguage: lang,
    };

    if (page?.last_updated) {
        const parsed = new Date(String(page.last_updated).replace(' ', 'T') + 'Z');
        if (!Number.isNaN(parsed.getTime())) {
            webpage.dateModified = parsed.toISOString();
        }
    }

    return {
        '@context': 'https://schema.org',
        '@graph': [
            webpage,
            breadcrumbNode(origin, canonical, displayName, lang),
        ],
    };
}
