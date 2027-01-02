import { createContext, useContext, useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { useTheme } from '@/Contexts/ThemeContext';
import { useLanguage } from '@/Contexts/LanguageContext';
import { AnimatePresence, motion } from 'framer-motion';
import {
    CalendarCheck,
    Compass,
    Globe,
    Home,
    Layers,
    LayoutDashboard,
    Mail,
    Menu,
    Moon,
    ShieldCheck,
    Sun,
    Workflow,
    X,
} from 'lucide-react';
import LoginDropdown from '@/Components/LoginDropdown';
import PublicBrandMark from '@/Components/PublicBrandMark';
import BookDemoModal from '@/Components/Homepage/BookDemoModal';
import LanguageSelectorModal from '@/Components/Homepage/LanguageSelectorModal';
import Footer from '@/Components/Homepage/Footer';
import NewYearCelebrationLayer from '@/Components/Homepage/NewYearCelebrationLayer';
import SnowDriftLayer from '@/Components/Homepage/SnowDriftLayer';
import {
    RollButtonContent,
    ScrollProgressCircle,
    WidescreenSurveyRails,
} from '@/Components/PublicMotion';
import { useLenisGsap } from '@/lib/useLenisGsap';

const BookDemoContext = createContext({
    openDemo: () => {},
    closeDemo: () => {},
});

/**
 * Allows nested public pages and sections to open the global Track My Survey demo booking modal.
 */
export function useBookDemo() {
    return useContext(BookDemoContext);
}

/**
 * Primary public website layout featuring Geo-Survey Pro evergreen navigation, theme toggle,
 * multi-role sign-in dropdown, and the integrated Book Demo modal.
 */
export default function HomepageLayout({ children, showFooter = true }) {
    const { toggleTheme, isDark } = useTheme();
    const {
        locale,
        copy,
        localizedPath,
        switchLocale,
        showLanguagePrompt,
        selectInitialLocale,
        dismissLanguagePrompt,
    } = useLanguage();
    const t = copy.nav;
    const [isScrolled, setIsScrolled] = useState(false);
    const [isNavigating, setIsNavigating] = useState(false);
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [demoModalOpen, setDemoModalOpen] = useState(false);
    const progressBarRef = useRef(null);
    const { url, props } = usePage();
    const { auth } = props;
    const isAuthenticated = !!auth?.user;
    const currentPath = (url || '/').split('#')[0].split('?')[0].replace(/\/+$/, '') || '/';

    useLenisGsap({ disabled: demoModalOpen || mobileMenuOpen || showLanguagePrompt });

    const openDemo = () => {
        setMobileMenuOpen(false);
        setDemoModalOpen(true);
    };

    const closeDemo = () => setDemoModalOpen(false);

    useEffect(() => {
        let rafId = null;

        const updateScrollIndicators = () => {
            rafId = null;
            const top = window.scrollY || document.documentElement.scrollTop || 0;
            const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
            const ratio = maxScroll > 0 ? Math.min(1, Math.max(0, top / maxScroll)) : 0;
            const nextScrolled = top > 20;

            setIsScrolled((prev) => (prev !== nextScrolled ? nextScrolled : prev));
            if (progressBarRef.current && !isNavigating) {
                progressBarRef.current.style.transform = `scaleX(${ratio})`;
            }
        };

        const onScroll = () => {
            if (rafId === null) {
                rafId = window.requestAnimationFrame(updateScrollIndicators);
            }
        };

        updateScrollIndicators();
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', onScroll, { passive: true });
        return () => {
            if (rafId !== null) {
                window.cancelAnimationFrame(rafId);
            }
            window.removeEventListener('scroll', onScroll);
            window.removeEventListener('resize', onScroll);
        };
    }, [isNavigating]);

    useEffect(() => {
        const unbindStart = router.on('start', () => setIsNavigating(true));
        const unbindFinish = router.on('finish', () => setIsNavigating(false));
        const unbindError = router.on('error', () => setIsNavigating(false));

        return () => {
            unbindStart?.();
            unbindFinish?.();
            unbindError?.();
        };
    }, []);

    const homePath = localizedPath('/homepage');
    const navLinks = [
        { name: t.home, href: homePath, icon: Home, isRoute: true },
        { name: t.features, href: `${homePath}#features`, icon: Layers, isRoute: false },
        { name: t.adminPanel, href: `${homePath}#admin-panel`, icon: ShieldCheck, isRoute: false },
        { name: t.howItWorks, href: `${homePath}#workflow`, icon: Workflow, isRoute: false },
        { name: t.about, href: localizedPath('/about'), icon: Compass, isRoute: true },
        { name: t.contact, href: localizedPath('/contact'), icon: Mail, isRoute: true },
    ];

    const dashboardRouteName = isAuthenticated
        ? ({ superadmin: 'super.dashboard', admin: 'admin.dashboard', member: 'member.dashboard' })[auth?.guard] ?? 'home'
        : null;

    if (dashboardRouteName) {
        navLinks.push({ name: t.dashboard, href: route(dashboardRouteName), icon: LayoutDashboard, isRoute: true });
    }

    return (
        <BookDemoContext.Provider value={{ openDemo, closeDemo }}>
            <div className={`min-h-screen transition-colors duration-300 ${isDark ? 'bg-[#04120D]' : 'bg-[#F8FAF9]'}`}>
                <a
                    href="#main-content"
                    className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[80] focus:rounded-lg focus:bg-[#50B000] focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white"
                >
                    {t.skipToContent}
                </a>

                {/* Global Scroll Depth & Inertia Navigation Progress Bar */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none fixed left-0 right-0 top-0 z-[70] h-[2.5px] bg-transparent"
                >
                    <div
                        ref={progressBarRef}
                        style={{
                            transform: isNavigating ? 'scaleX(0.72)' : 'scaleX(0)',
                            backgroundColor: 'var(--scroll-circle-accent, #50B000)',
                        }}
                        className={`h-full w-full origin-left bg-gradient-to-r from-[#50B000] via-emerald-400 to-[#80D000] transition-transform ${
                            isNavigating ? 'duration-300 animate-pulse' : 'duration-75 ease-out'
                        }`}
                    />
                </div>

                <header>
                {/* Navbar */}
                <nav
                    aria-label={t.primaryNavLabel}
                    className={`fixed left-0 right-0 top-0 z-50 transition-all duration-300 ${
                        isScrolled
                            ? isDark
                                ? 'border-b border-emerald-500/20 bg-[#04120D]/90 shadow-lg shadow-black/25 backdrop-blur-xl'
                                : 'border-b border-emerald-200/70 bg-white/95 shadow-sm backdrop-blur-xl'
                            : isDark
                                ? 'border-b border-white/5 bg-[#04120D]/60 backdrop-blur-md'
                                : 'border-b border-slate-200/70 bg-white/85 backdrop-blur-md'
                    }`}
                >
                    <div className="mx-auto max-w-[1400px] px-4 sm:px-6 lg:px-8">
                        <div className="flex h-[76px] items-center justify-between gap-3">
                            {/* Brand */}
                            <Link href={homePath} className="inline-flex shrink-0 items-center">
                                <PublicBrandMark
                                    isDark={isDark}
                                    subtitle={t.brandSubtitle}
                                    hideTextOnMobile
                                />
                            </Link>

                            {/* Desktop Navigation — Sleek Center Pill Track */}
                            <div
                                className={`hidden items-center gap-0.5 rounded-full border p-1 xl:flex 2xl:gap-1 ${
                                    isDark
                                        ? 'border-emerald-500/20 bg-white/[0.04]'
                                        : 'border-emerald-200/75 bg-emerald-50/45'
                                }`}
                            >
                                {navLinks.map((link) => {
                                    const linkPath = link.isRoute
                                        ? link.href.split('#')[0].split('?')[0].replace(/\/+$/, '') || '/'
                                        : null;
                                    const isActiveRoute =
                                        link.isRoute &&
                                        (linkPath === currentPath ||
                                            (linkPath === homePath && currentPath === '/'));
                                    const linkClasses = `relative shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-[13px] font-semibold transition-all duration-200 2xl:px-3.5 2xl:text-sm ${
                                        isActiveRoute
                                            ? isDark
                                                ? 'bg-emerald-500/20 text-emerald-300 shadow-sm'
                                                : 'bg-white text-[#3A8400] shadow-sm'
                                            : isDark
                                                ? 'text-slate-200 hover:bg-emerald-500/15 hover:text-emerald-300'
                                                : 'text-slate-700 hover:bg-white/80 hover:text-[#3A8400]'
                                    }`;
                                    return link.isRoute ? (
                                        <Link
                                            key={link.name}
                                            href={link.href}
                                            aria-current={isActiveRoute ? 'page' : undefined}
                                            className={linkClasses}
                                        >
                                            {link.name}
                                        </Link>
                                    ) : (
                                        <a key={link.name} href={link.href} className={linkClasses}>
                                            {link.name}
                                        </a>
                                    );
                                })}
                            </div>

                            {/* Action Controls */}
                            <div className="flex shrink-0 items-center gap-2">
                                <div
                                    role="group"
                                    aria-label={t.langSwitchLabel}
                                    className={`hidden sm:inline-flex shrink-0 items-center rounded-full border p-0.5 text-[11px] font-bold ${
                                        isDark
                                            ? 'border-emerald-500/30 bg-white/5 text-slate-300'
                                            : 'border-emerald-200 bg-emerald-50/70 text-slate-700'
                                    }`}
                                >
                                    <button
                                        type="button"
                                        onClick={() => switchLocale('en')}
                                        aria-pressed={locale === 'en'}
                                        className={`whitespace-nowrap rounded-full px-2.5 py-1 transition ${
                                            locale === 'en'
                                                ? 'bg-[#50B000] text-white shadow-sm'
                                                : 'hover:text-[#50B000] dark:hover:text-emerald-300'
                                        }`}
                                    >
                                        EN
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => switchLocale('hi')}
                                        aria-pressed={locale === 'hi'}
                                        className={`whitespace-nowrap rounded-full px-2.5 py-1 transition ${
                                            locale === 'hi'
                                                ? 'bg-[#50B000] text-white shadow-sm'
                                                : 'hover:text-[#50B000] dark:hover:text-emerald-300'
                                        }`}
                                    >
                                        हिंदी
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    onClick={toggleTheme}
                                    className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full transition-all duration-300 ${
                                        isDark
                                            ? 'bg-white/10 text-amber-300 hover:bg-white/20'
                                            : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                    }`}
                                    aria-label={t.toggleTheme}
                                >
                                    {isDark ? <Sun size={17} /> : <Moon size={17} />}
                                </button>

                                <span
                                    aria-hidden="true"
                                    className={`hidden h-5 w-px sm:block ${
                                        isDark ? 'bg-emerald-500/20' : 'bg-slate-200/90'
                                    }`}
                                />

                                {dashboardRouteName ? (
                                    <Link
                                        href={route(dashboardRouteName)}
                                        className="inline-flex shrink-0 whitespace-nowrap items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-4 py-2 text-[13px] font-bold text-white shadow-md shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500 2xl:text-sm"
                                    >
                                        <LayoutDashboard size={15} />
                                        {t.dashboard}
                                    </Link>
                                ) : (
                                    <div className="flex shrink-0 items-center gap-1.5">
                                        <LoginDropdown isDark={isDark} />
                                        <button
                                            type="button"
                                            onClick={openDemo}
                                            className="group sr-cta-sheen hidden sm:inline-flex shrink-0 whitespace-nowrap items-center gap-1.5 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-4 py-2 text-[13px] font-bold text-white shadow-md shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500 2xl:text-sm"
                                        >
                                            <RollButtonContent>
                                                <CalendarCheck size={15} />
                                                <span>{t.getDemo}</span>
                                            </RollButtonContent>
                                        </button>
                                    </div>
                                )}

                                {/* Mobile Menu Toggle */}
                                <button
                                    type="button"
                                    onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
                                    className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl xl:hidden ${
                                        isDark ? 'bg-white/10 text-white hover:bg-white/15' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                                    }`}
                                    aria-label={t.toggleMenu}
                                >
                                    {mobileMenuOpen ? <X size={19} /> : <Menu size={19} />}
                                </button>
                            </div>
                        </div>
                    </div>

                    {/* Mobile Navigation Drawer */}
                    <AnimatePresence>
                        {mobileMenuOpen && (
                            <motion.div
                                initial={{ opacity: 0, height: 0 }}
                                animate={{ opacity: 1, height: 'auto' }}
                                exit={{ opacity: 0, height: 0 }}
                                transition={{ duration: 0.25 }}
                                className={`overflow-hidden border-t xl:hidden ${
                                    isDark
                                        ? 'border-emerald-500/20 bg-[#04120D]/95 backdrop-blur-xl'
                                        : 'border-emerald-100 bg-white/95 backdrop-blur-xl'
                                }`}
                            >
                                <div className="space-y-1.5 px-4 py-4">
                                    {navLinks.map((link) => {
                                        const mobileClass = `flex items-center gap-3 rounded-xl px-4 py-2.5 text-sm font-medium transition-colors ${
                                            isDark
                                                ? 'text-slate-200 hover:bg-emerald-500/10 hover:text-emerald-300'
                                                : 'text-slate-700 hover:bg-emerald-50 hover:text-[#3A8400]'
                                        }`;
                                        return link.isRoute ? (
                                            <Link
                                                key={link.name}
                                                href={link.href}
                                                onClick={() => setMobileMenuOpen(false)}
                                                className={mobileClass}
                                            >
                                                <link.icon className="h-4 w-4 text-[#50B000] dark:text-emerald-400" />
                                                {link.name}
                                            </Link>
                                        ) : (
                                            <a
                                                key={link.name}
                                                href={link.href}
                                                onClick={() => setMobileMenuOpen(false)}
                                                className={mobileClass}
                                            >
                                                <link.icon className="h-4 w-4 text-[#50B000] dark:text-emerald-400" />
                                                {link.name}
                                            </a>
                                        );
                                    })}
                                    <div className={`space-y-2 border-t pt-3 ${isDark ? 'border-emerald-500/15' : 'border-slate-200'}`}>
                                        <div
                                            role="group"
                                            aria-label={t.langSwitchLabel}
                                            className="flex items-center justify-between rounded-xl border border-emerald-500/20 px-3 py-2"
                                        >
                                            <span className={`inline-flex items-center gap-2 text-xs font-semibold ${isDark ? 'text-slate-300' : 'text-slate-700'}`}>
                                                <Globe size={14} className="text-[#50B000] dark:text-emerald-400" />
                                                {t.langSwitchLabel}
                                            </span>
                                            <div className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 p-0.5 text-xs font-bold">
                                                <button
                                                    type="button"
                                                    onClick={() => { setMobileMenuOpen(false); switchLocale('en'); }}
                                                    aria-pressed={locale === 'en'}
                                                    className={`rounded-full px-3 py-1 transition ${
                                                        locale === 'en' ? 'bg-[#50B000] text-white' : isDark ? 'text-slate-300' : 'text-slate-700'
                                                    }`}
                                                >
                                                    EN
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => { setMobileMenuOpen(false); switchLocale('hi'); }}
                                                    aria-pressed={locale === 'hi'}
                                                    className={`rounded-full px-3 py-1 transition ${
                                                        locale === 'hi' ? 'bg-[#50B000] text-white' : isDark ? 'text-slate-300' : 'text-slate-700'
                                                    }`}
                                                >
                                                    हिंदी
                                                </button>
                                            </div>
                                        </div>

                                        {dashboardRouteName ? (
                                            <Link
                                                href={route(dashboardRouteName)}
                                                onClick={() => setMobileMenuOpen(false)}
                                                className="flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-4 py-3 text-sm font-semibold text-white"
                                            >
                                                <LayoutDashboard size={16} />
                                                {t.dashboard}
                                            </Link>
                                        ) : (
                                            <>
                                                <Link
                                                    href={route('login')}
                                                    onClick={() => setMobileMenuOpen(false)}
                                                    className={`block w-full rounded-xl border px-4 py-2.5 text-center text-sm font-medium ${
                                                        isDark
                                                            ? 'border-emerald-500/20 text-slate-200 hover:bg-emerald-500/10'
                                                            : 'border-slate-200 text-slate-700 hover:bg-slate-50'
                                                    }`}
                                                >
                                                    {t.signInPortal}
                                                </Link>
                                                <button
                                                    type="button"
                                                    onClick={openDemo}
                                                    className="flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-emerald-600/20"
                                                >
                                                    <CalendarCheck size={16} />
                                                    {t.getDemo}
                                                </button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            </motion.div>
                        )}
                    </AnimatePresence>
                </nav>
                </header>

                {/* Architectural Widescreen Survey Rails (>= 1380px): eliminates empty side margins */}
                <WidescreenSurveyRails isDark={isDark} currentPath={currentPath} />

                {/* Main Content */}
                <main id="main-content" tabIndex={-1}>{children}</main>

                {showFooter && <Footer />}

                {/* Global Demo Modal */}
                <BookDemoModal show={demoModalOpen} onClose={closeDemo} />

                {/* First-Visit Language Selector Modal */}
                <LanguageSelectorModal
                    show={showLanguagePrompt && !demoModalOpen}
                    currentLocale={locale}
                    onSelect={selectInitialLocale}
                    onClose={dismissLanguagePrompt}
                />

                {/* Floating Scroll Progress Ring */}
                <ScrollProgressCircle />

                {/* Seasonal Overlays: Christmas (Dec 15 - Dec 26) & New Year (Dec 27 - Jan 7) */}
                <SnowDriftLayer isDark={isDark} />
                <NewYearCelebrationLayer isDark={isDark} />
            </div>
        </BookDemoContext.Provider>
    );
}
