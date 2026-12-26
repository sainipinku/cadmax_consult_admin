import { useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ArrowRight,
    ChevronDown,
    Compass,
    Lock,
    LogIn,
    PenTool,
    PhoneCall,
    ShieldCheck,
    Truck,
    UserCheck,
    Users,
} from 'lucide-react';
import { useLanguage } from '@/Contexts/LanguageContext';

const ROLE_META = {
    superadmin: {
        routeName: 'login',
        icon: ShieldCheck,
        color: 'from-amber-500 to-orange-600',
        group: 'management',
    },
    admin: {
        routeName: 'admin.login',
        icon: UserCheck,
        color: 'from-indigo-500 to-violet-600',
        group: 'management',
    },
    member: {
        routeName: 'doer.login',
        icon: Users,
        color: 'from-emerald-500 to-teal-600',
        group: 'operations',
    },
    surveyor: {
        routeName: 'surveyor.login',
        icon: Compass,
        color: 'from-sky-500 to-blue-600',
        group: 'operations',
    },
    driver: {
        routeName: 'driver.login',
        icon: Truck,
        color: 'from-orange-500 to-amber-600',
        group: 'operations',
    },
    draftman: {
        routeName: 'draftman.login',
        icon: PenTool,
        color: 'from-purple-500 to-pink-600',
        group: 'operations',
    },
    callingteam: {
        routeName: 'callingteam.login',
        icon: PhoneCall,
        color: 'from-rose-500 to-red-600',
        group: 'operations',
    },
};

/**
 * Compact, zero-scrollbar 2-column animated portal launcher dropdown.
 * Supports hover-intent, click-to-toggle, outside-click dismissal, and Escape key.
 */
export default function LoginDropdown({ isDark = true }) {
    const [isOpen, setIsOpen] = useState(false);
    const containerRef = useRef(null);
    const closeTimerRef = useRef(null);
    const { copy } = useLanguage();
    const t = copy.loginDropdown;

    const loginRoles = t.roles.map((r) => {
        const meta = ROLE_META[r.key] || ROLE_META.member;
        return {
            ...r,
            ...meta,
            href: route(meta.routeName),
        };
    });

    const managementRoles = loginRoles.filter((r) => r.group === 'management');
    const operationRoles = loginRoles.filter((r) => r.group === 'operations');

    const clearCloseTimer = () => {
        if (closeTimerRef.current !== null) {
            window.clearTimeout(closeTimerRef.current);
            closeTimerRef.current = null;
        }
    };

    const handleMouseEnter = () => {
        clearCloseTimer();
        setIsOpen(true);
    };

    const handleMouseLeave = () => {
        clearCloseTimer();
        closeTimerRef.current = window.setTimeout(() => {
            setIsOpen(false);
        }, 140);
    };

    useEffect(() => clearCloseTimer, []);

    useEffect(() => {
        if (!isOpen) return undefined;

        const handlePointerDown = (event) => {
            if (containerRef.current && !containerRef.current.contains(event.target)) {
                setIsOpen(false);
            }
        };

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                setIsOpen(false);
            }
        };

        document.addEventListener('pointerdown', handlePointerDown);
        document.addEventListener('keydown', handleKeyDown);
        return () => {
            document.removeEventListener('pointerdown', handlePointerDown);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [isOpen]);

    const renderPortalCard = (role, idx, spanFull = false) => {
        const IconComponent = role.icon;
        return (
            <motion.div
                key={role.key}
                initial={{ opacity: 0, y: 6 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{
                    duration: 0.2,
                    delay: idx * 0.025,
                    ease: [0.22, 1, 0.36, 1],
                }}
                className={spanFull ? 'sm:col-span-2' : ''}
            >
                <Link
                    href={role.href}
                    role="menuitem"
                    onClick={() => setIsOpen(false)}
                    className={`group/item flex h-full items-center gap-3 rounded-xl border p-2.5 transition-all duration-200 hover:-translate-y-0.5 ${
                        isDark
                            ? 'border-emerald-500/15 bg-white/[0.03] text-slate-200 hover:border-emerald-400/45 hover:bg-emerald-500/12 hover:text-white'
                            : 'border-slate-200/80 bg-[#F8FAF9] text-slate-700 hover:border-[#50B000]/45 hover:bg-emerald-50/75 hover:text-[#06281E] hover:shadow-sm'
                    }`}
                >
                    <span
                        className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br ${role.color} text-white shadow-md transition-transform duration-200 group-hover/item:scale-110 group-hover/item:-rotate-3`}
                    >
                        <IconComponent className="h-4 w-4" />
                    </span>

                    <div className="min-w-0 flex-1">
                        <div className="truncate text-xs font-bold leading-tight">
                            {role.name}
                        </div>
                        <p
                            className={`mt-0.5 truncate text-[10px] font-medium ${
                                isDark ? 'text-slate-400' : 'text-slate-500'
                            }`}
                        >
                            {role.desc}
                        </p>
                    </div>

                    <ArrowRight
                        size={13}
                        className="shrink-0 text-[#50B000] opacity-0 -translate-x-1 transition-all duration-200 group-hover/item:translate-x-0 group-hover/item:opacity-100 dark:text-emerald-300"
                    />
                </Link>
            </motion.div>
        );
    };

    return (
        <div
            ref={containerRef}
            className="relative inline-block"
            onMouseEnter={handleMouseEnter}
            onMouseLeave={handleMouseLeave}
        >
            {/* Trigger Button */}
            <button
                type="button"
                aria-expanded={isOpen}
                aria-haspopup="menu"
                onClick={() => setIsOpen((prev) => !prev)}
                className={`inline-flex shrink-0 whitespace-nowrap items-center gap-1.5 rounded-xl border px-3 py-2 text-[13px] font-semibold transition-all duration-200 2xl:text-sm ${
                    isOpen
                        ? isDark
                            ? 'border-emerald-400/45 bg-emerald-500/15 text-emerald-200'
                            : 'border-[#50B000]/45 bg-emerald-50 text-[#3A8400]'
                        : isDark
                            ? 'border-transparent text-slate-200 hover:border-emerald-500/25 hover:bg-emerald-500/10 hover:text-white'
                            : 'border-transparent text-slate-700 hover:border-emerald-200/80 hover:bg-emerald-50 hover:text-[#3A8400]'
                }`}
            >
                <LogIn className="h-4 w-4 shrink-0 text-[#50B000] dark:text-emerald-400" />
                <span>{t.signIn}</span>
                <ChevronDown
                    className={`h-3.5 w-3.5 shrink-0 opacity-75 transition-transform duration-200 ${
                        isOpen ? 'rotate-180' : ''
                    }`}
                />
            </button>

            {/* 2-Column Zero-Scrollbar Portal Launcher */}
            <AnimatePresence>
                {isOpen && (
                    <motion.div
                        role="menu"
                        aria-label={t.selectPortal}
                        initial={{ opacity: 0, y: -10, scale: 0.96 }}
                        animate={{ opacity: 1, y: 0, scale: 1 }}
                        exit={{ opacity: 0, y: -8, scale: 0.97 }}
                        transition={{ type: 'spring', stiffness: 420, damping: 30 }}
                        className="absolute right-0 top-full z-[9999] w-[min(92vw,520px)] origin-top-right pt-2.5"
                    >
                        <div
                            className={`relative overflow-hidden rounded-2xl border font-sans backdrop-blur-xl ${
                                isDark
                                    ? 'border-emerald-500/30 bg-[#071A13]/95 text-white shadow-2xl shadow-black/60'
                                    : 'border-emerald-200/90 bg-white/95 text-slate-900 shadow-2xl shadow-emerald-950/15'
                            }`}
                        >
                            {/* Top Animated Emerald Hairline */}
                            <span
                                aria-hidden="true"
                                className="admin-progress-sweep block h-[2.5px] w-full"
                            />

                            {/* Header Strip */}
                            <div
                                className={`flex items-center justify-between gap-2 border-b px-4 py-3 ${
                                    isDark ? 'border-emerald-500/15' : 'border-emerald-100'
                                }`}
                            >
                                <span className="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.16em] text-[#3A8400] dark:text-emerald-300">
                                    <span
                                        aria-hidden="true"
                                        className="h-2 w-2 rounded-full bg-[#50B000] animate-pulse"
                                    />
                                    {t.selectPortal}
                                </span>
                                {t.portalCount && (
                                    <span className="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-[#3A8400] dark:text-emerald-300">
                                        {t.portalCount}
                                    </span>
                                )}
                            </div>

                            {/* Grouped Portal Grid */}
                            <div className="space-y-3.5 p-3.5">
                                {/* Group 1: Office & Admin */}
                                <div>
                                    {t.managementGroup && (
                                        <p
                                            className={`mb-2 px-1 text-[10px] font-bold uppercase tracking-[0.16em] ${
                                                isDark ? 'text-slate-400' : 'text-slate-500'
                                            }`}
                                        >
                                            {t.managementGroup}
                                        </p>
                                    )}
                                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                        {managementRoles.map((role, idx) =>
                                            renderPortalCard(role, idx, false)
                                        )}
                                    </div>
                                </div>

                                {/* Group 2: Field & Specialist Teams */}
                                <div>
                                    {t.operationsGroup && (
                                        <p
                                            className={`mb-2 px-1 text-[10px] font-bold uppercase tracking-[0.16em] ${
                                                isDark ? 'text-slate-400' : 'text-slate-500'
                                            }`}
                                        >
                                            {t.operationsGroup}
                                        </p>
                                    )}
                                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                        {operationRoles.map((role, idx) =>
                                            renderPortalCard(
                                                role,
                                                managementRoles.length + idx,
                                                operationRoles.length % 2 === 1 &&
                                                    idx === operationRoles.length - 1
                                            )
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* Reassuring Footer Strip */}
                            {t.footerNote && (
                                <div
                                    className={`flex items-center justify-center gap-1.5 border-t px-4 py-2.5 text-[10px] font-semibold ${
                                        isDark
                                            ? 'border-emerald-500/15 bg-black/20 text-emerald-200/80'
                                            : 'border-emerald-100 bg-emerald-50/55 text-[#3A5A4B]'
                                    }`}
                                >
                                    <Lock size={11} className="shrink-0 text-[#50B000]" />
                                    <span>{t.footerNote}</span>
                                </div>
                            )}
                        </div>
                    </motion.div>
                )}
            </AnimatePresence>
        </div>
    );
}
