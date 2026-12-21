import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { PUBLIC_COPY } from '@/lib/publicTranslations';

export const LANGUAGE_PREFERENCE_STORAGE_KEY = 'tms_preferred_locale';

const LanguageContext = createContext(null);

function readStoredLocale() {
    if (typeof window === 'undefined') {
        return null;
    }
    try {
        const raw = window.localStorage.getItem(LANGUAGE_PREFERENCE_STORAGE_KEY);
        return raw === 'en' || raw === 'hi' ? raw : null;
    } catch {
        return null;
    }
}

function writeStoredLocale(nextLocale) {
    if (typeof window === 'undefined') {
        return;
    }
    try {
        window.localStorage.setItem(
            LANGUAGE_PREFERENCE_STORAGE_KEY,
            nextLocale === 'hi' ? 'hi' : 'en'
        );
    } catch {
        // Ignore storage quota or privacy-mode errors.
    }
}

function isAutomatedCrawler() {
    if (typeof navigator === 'undefined') {
        return false;
    }
    return /bot|crawler|spider|crawling|googlebot|bingbot|yandex|baiduspider|duckduckbot|slurp|lighthouse/i.test(
        navigator.userAgent || ''
    );
}

function detectLocale(seoLocale) {
    if (seoLocale === 'hi' || seoLocale === 'en') {
        return seoLocale;
    }
    if (typeof window !== 'undefined') {
        const path = window.location.pathname || '/';
        if (path === '/hi' || path.startsWith('/hi/')) {
            return 'hi';
        }
    }
    return 'en';
}

function normalizeEnPath(pathname) {
    let clean = pathname || '/homepage';
    if (clean === '/hi' || clean === '/hi/') {
        return '/homepage';
    }
    if (clean.startsWith('/hi/')) {
        clean = clean.slice(3);
    }
    if (clean === '/' || clean === '') {
        return '/homepage';
    }
    if (clean === '/privacy') {
        return '/privacy-policy';
    }
    if (clean === '/terms') {
        return '/terms-and-conditions';
    }
    return clean;
}

/**
 * Provides active public locale (`en` or `hi`), simple translated copy,
 * locale-aware internal paths, and a clean Inertia language switcher.
 */
export function LanguageProvider({ children }) {
    const pageProps = usePage().props;
    const locale = detectLocale(pageProps?.seo?.locale);
    const isHindi = locale === 'hi';
    const copy = PUBLIC_COPY[locale] || PUBLIC_COPY.en;

    const [showLanguagePrompt, setShowLanguagePrompt] = useState(false);

    useEffect(() => {
        if (typeof document !== 'undefined') {
            document.documentElement.lang = locale;
        }
    }, [locale]);

    useEffect(() => {
        if (typeof window === 'undefined' || isAutomatedCrawler()) {
            return;
        }
        if (readStoredLocale() === null) {
            setShowLanguagePrompt(true);
        }
    }, []);

    const localizedPath = useCallback(
        (rawPath) => {
            if (!rawPath || typeof rawPath !== 'string') {
                return isHindi ? '/hi/homepage' : '/homepage';
            }
            if (/^(https?:\/\/|mailto:|tel:|#)/i.test(rawPath)) {
                return rawPath;
            }
            const hashIdx = rawPath.indexOf('#');
            const hash = hashIdx >= 0 ? rawPath.slice(hashIdx) : '';
            const beforeHash = hashIdx >= 0 ? rawPath.slice(0, hashIdx) : rawPath;
            const queryIdx = beforeHash.indexOf('?');
            const query = queryIdx >= 0 ? beforeHash.slice(queryIdx) : '';
            const pathPart = queryIdx >= 0 ? beforeHash.slice(0, queryIdx) : beforeHash;

            const normalized = pathPart.startsWith('/') ? pathPart : `/${pathPart}`;
            const withoutPrefix =
                normalized === '/hi'
                    ? '/homepage'
                    : normalized.startsWith('/hi/')
                      ? normalized.slice(3)
                      : normalized;

            if (isHindi) {
                const target = withoutPrefix === '/' ? '/homepage' : withoutPrefix;
                return `/hi${target}${query}${hash}`;
            }

            return `${withoutPrefix}${query}${hash}`;
        },
        [isHindi]
    );

    const switchLocale = useCallback(
        (targetLocale) => {
            const nextLocale = targetLocale === 'hi' ? 'hi' : 'en';
            writeStoredLocale(nextLocale);
            setShowLanguagePrompt(false);

            if (typeof window === 'undefined' || nextLocale === locale) {
                return;
            }

            const enPath = normalizeEnPath(window.location.pathname);
            const search = enPath === '/jobs' ? window.location.search : '';
            const hash = window.location.hash || '';
            const destination = nextLocale === 'hi' ? `/hi${enPath}${search}${hash}` : `${enPath}${search}${hash}`;

            router.visit(destination, { preserveScroll: true });
        },
        [locale]
    );

    const selectInitialLocale = useCallback(
        (targetLocale) => {
            const nextLocale = targetLocale === 'hi' ? 'hi' : 'en';
            writeStoredLocale(nextLocale);
            setShowLanguagePrompt(false);

            if (nextLocale !== locale) {
                switchLocale(nextLocale);
            }
        },
        [locale, switchLocale]
    );

    const dismissLanguagePrompt = useCallback(() => {
        writeStoredLocale(locale);
        setShowLanguagePrompt(false);
    }, [locale]);

    const value = useMemo(
        () => ({
            locale,
            isHindi,
            copy,
            localizedPath,
            switchLocale,
            showLanguagePrompt,
            selectInitialLocale,
            dismissLanguagePrompt,
        }),
        [
            locale,
            isHindi,
            copy,
            localizedPath,
            switchLocale,
            showLanguagePrompt,
            selectInitialLocale,
            dismissLanguagePrompt,
        ]
    );

    return <LanguageContext.Provider value={value}>{children}</LanguageContext.Provider>;
}

/**
 * Returns the active public language state and translation dictionary,
 * safely defaulting to English if rendered outside LanguageProvider.
 */
export function useLanguage() {
    const ctx = useContext(LanguageContext);
    if (ctx) {
        return ctx;
    }

    return {
        locale: 'en',
        isHindi: false,
        copy: PUBLIC_COPY.en,
        localizedPath: (p) => p || '/homepage',
        switchLocale: () => {},
        showLanguagePrompt: false,
        selectInitialLocale: () => {},
        dismissLanguagePrompt: () => {},
    };
}

export default LanguageContext;
