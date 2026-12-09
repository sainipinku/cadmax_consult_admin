import { createContext, useContext, useEffect, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { useTheme } from '@/Contexts/ThemeContext';
import { AnimatePresence, motion } from 'framer-motion';
import {
    AlertTriangle,
    CalendarCheck,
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
export default function HomepageLayout({ children }) {
    const { toggleTheme, isDark } = useTheme();
    const [isScrolled, setIsScrolled] = useState(false);
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [demoModalOpen, setDemoModalOpen] = useState(false);
    const { auth } = usePage().props;
    const isAuthenticated = !!auth?.user;

    const openDemo = () => {
        setMobileMenuOpen(false);
        setDemoModalOpen(true);
    };

    const closeDemo = () => setDemoModalOpen(false);

    useEffect(() => {
        const onScroll = () => setIsScrolled(window.scrollY > 20);
        window.addEventListener('scroll', onScroll);
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    const navLinks = [
        { name: 'Home', href: route('homepage'), icon: Home },
        { name: 'Problems', href: `${route('homepage')}#problem`, icon: AlertTriangle },
        { name: 'Core Features', href: `${route('homepage')}#features`, icon: Layers },
        { name: 'Admin Panel', href: `${route('homepage')}#admin-panel`, icon: ShieldCheck },
        { name: 'How It Works', href: `${route('homepage')}#workflow`, icon: Workflow },
        { name: 'Contact', href: route('contact.show'), icon: Mail },
    ];

    const dashboardRouteName = isAuthenticated
        ? ({ superadmin: 'super.dashboard', admin: 'admin.dashboard', member: 'member.dashboard' })[auth?.guard] ?? 'home'
        : null;

    if (dashboardRouteName) {
        navLinks.push({ name: 'Dashboard', href: route(dashboardRouteName), icon: LayoutDashboard });
    }

    return (
        <BookDemoContext.Provider value={{ openDemo, closeDemo }}>
            <div className={`min-h-screen transition-colors duration-300 ${isDark ? 'bg-[#04120D]' : 'bg-[#F8FAF9]'}`}>
                {/* Navbar */}
                <nav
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
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="flex h-20 items-center justify-between gap-4">
                            {/* Brand */}
                            <Link href={route('homepage')} className="inline-flex items-center shrink-0">
                                <PublicBrandMark
                                    isDark={isDark}
                                    subtitle="Field Operations & ERP"
                                    hideTextOnMobile
                                />
                            </Link>

                            {/* Desktop Navigation */}
                            <div className="hidden items-center gap-1 xl:flex">
                                {navLinks.map((link) => (
                                    <a
                                        key={link.name}
                                        href={link.href}
                                        className={`relative rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
                                            isDark
                                                ? 'text-slate-200 hover:bg-emerald-500/10 hover:text-emerald-300'
                                                : 'text-slate-700 hover:bg-emerald-50 hover:text-[#3A8400]'
                                        }`}
                                    >
                                        {link.name}
                                    </a>
                                ))}
                            </div>

                            {/* Action Controls */}
                            <div className="flex items-center gap-2.5 sm:gap-3">
                                <button
                                    type="button"
                                    onClick={toggleTheme}
                                    className={`flex h-10 w-10 items-center justify-center rounded-full transition-all duration-300 ${
                                        isDark
                                            ? 'bg-white/10 text-amber-300 hover:bg-white/20'
                                            : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                    }`}
                                    aria-label="Toggle theme"
                                >
                                    {isDark ? <Sun size={18} /> : <Moon size={18} />}
                                </button>

                                {dashboardRouteName ? (
                                    <Link
                                        href={route(dashboardRouteName)}
                                        className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500"
                                    >
                                        <LayoutDashboard size={16} />
                                        Dashboard
                                    </Link>
                                ) : (
                                    <div className="flex items-center gap-2.5">
                                        <LoginDropdown isDark={isDark} />
                                        <button
                                            type="button"
                                            onClick={openDemo}
                                            className="hidden sm:inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500"
                                        >
                                            <CalendarCheck size={15} />
                                            Get a Demo
                                        </button>
                                    </div>
                                )}

                                {/* Mobile Menu Toggle */}
                                <button
                                    type="button"
                                    onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
                                    className={`flex h-10 w-10 items-center justify-center rounded-xl xl:hidden ${
                                        isDark ? 'bg-white/10 text-white hover:bg-white/15' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                                    }`}
                                    aria-label="Toggle menu"
                                >
                                    {mobileMenuOpen ? <X size={20} /> : <Menu size={20} />}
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
                                    {navLinks.map((link) => (
                                        <a
                                            key={link.name}
                                            href={link.href}
                                            onClick={() => setMobileMenuOpen(false)}
                                            className={`flex items-center gap-3 rounded-xl px-4 py-2.5 text-sm font-medium transition-colors ${
                                                isDark
                                                    ? 'text-slate-200 hover:bg-emerald-500/10 hover:text-emerald-300'
                                                    : 'text-slate-700 hover:bg-emerald-50 hover:text-[#3A8400]'
                                            }`}
                                        >
                                            <link.icon className="h-4 w-4 text-[#50B000] dark:text-emerald-400" />
                                            {link.name}
                                        </a>
                                    ))}
                                    <div className={`space-y-2 border-t pt-3 ${isDark ? 'border-emerald-500/15' : 'border-slate-200'}`}>
                                        {dashboardRouteName ? (
                                            <Link
                                                href={route(dashboardRouteName)}
                                                onClick={() => setMobileMenuOpen(false)}
                                                className="flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-4 py-3 text-sm font-semibold text-white"
                                            >
                                                <LayoutDashboard size={16} />
                                                Dashboard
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
                                                    Sign In to Portal
                                                </Link>
                                                <button
                                                    type="button"
                                                    onClick={openDemo}
                                                    className="flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-emerald-600/20"
                                                >
                                                    <CalendarCheck size={16} />
                                                    Get a Demo
                                                </button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            </motion.div>
                        )}
                    </AnimatePresence>
                </nav>

                {/* Main Content */}
                <main>{children}</main>

                {/* Global Demo Modal */}
                <BookDemoModal show={demoModalOpen} onClose={closeDemo} />
            </div>
        </BookDemoContext.Provider>
    );
}
