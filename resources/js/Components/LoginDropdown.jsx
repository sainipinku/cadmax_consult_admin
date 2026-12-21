import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ShieldCheck,
    UserCheck,
    Users,
    Compass,
    Truck,
    PenTool,
    PhoneCall,
    ChevronDown,
    LogIn,
} from 'lucide-react';

import { useLanguage } from '@/Contexts/LanguageContext';

export default function LoginDropdown({ isDark = true }) {
    const [isOpen, setIsOpen] = useState(false);
    const { copy } = useLanguage();
    const t = copy.loginDropdown;

    const roleMeta = {
        superadmin: { href: route('login'), icon: ShieldCheck, color: 'from-amber-500 to-orange-600' },
        admin: { href: route('admin.login'), icon: UserCheck, color: 'from-indigo-500 to-violet-600' },
        member: { href: route('doer.login'), icon: Users, color: 'from-emerald-500 to-teal-600' },
        surveyor: { href: route('surveyor.login'), icon: Compass, color: 'from-sky-500 to-blue-600' },
        driver: { href: route('driver.login'), icon: Truck, color: 'from-orange-500 to-amber-600' },
        draftman: { href: route('draftman.login'), icon: PenTool, color: 'from-purple-500 to-pink-600' },
        callingteam: { href: route('callingteam.login'), icon: PhoneCall, color: 'from-rose-500 to-red-600' },
    };

    const loginRoles = t.roles.map((r) => ({
        ...r,
        ...(roleMeta[r.key] || roleMeta.member),
    }));

    return (
        <div
            className="relative group inline-block"
            onMouseEnter={() => setIsOpen(true)}
            onMouseLeave={() => setIsOpen(false)}
        >
            {/* Trigger Button */}
            <button
                type="button"
                className={`inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-xl transition-all duration-200 ${
                    isDark
                        ? 'text-slate-200 hover:text-white hover:bg-emerald-500/10'
                        : 'text-slate-700 hover:text-[#3A8400] hover:bg-emerald-50'
                }`}
            >
                <LogIn className="w-4 h-4 text-[#50B000] dark:text-emerald-400" />
                <span>{t.signIn}</span>
                <ChevronDown className="w-3.5 h-3.5 opacity-70 transition-transform duration-200 group-hover:rotate-180" />
            </button>

            {/* Dropdown Menu */}
            <AnimatePresence>
                {isOpen && (
                    <motion.div
                        initial={{ opacity: 0, y: -8, scale: 0.97 }}
                        animate={{ opacity: 1, y: 0, scale: 1 }}
                        exit={{ opacity: 0, y: -6, scale: 0.97 }}
                        transition={{ duration: 0.2, ease: [0.22, 1, 0.36, 1] }}
                        className="absolute right-0 top-full pt-2 w-72 z-[9999] origin-top-right"
                    >
                        <div
                            className={`rounded-2xl p-2.5 shadow-2xl backdrop-blur-xl border font-sans ${
                                isDark
                                    ? 'bg-[#071A13]/95 border-emerald-500/30 text-white shadow-emerald-950/50'
                                    : 'bg-white/95 border-emerald-200 text-slate-900 shadow-slate-300/50'
                            }`}
                        >
                            <div className={`px-3 py-2 border-b mb-1 ${isDark ? 'border-emerald-500/15' : 'border-emerald-100'}`}>
                                <p className="text-[11px] font-bold uppercase tracking-wider text-[#50B000] dark:text-emerald-400">
                                    {t.selectPortal}
                                </p>
                            </div>

                            <div className="space-y-1 max-h-[380px] overflow-y-auto custom-scrollbar">
                                {loginRoles.map((role, idx) => {
                                    const IconComponent = role.icon;
                                    return (
                                        <motion.div
                                            key={role.name}
                                            initial={{ opacity: 0, x: -6 }}
                                            animate={{ opacity: 1, x: 0 }}
                                            transition={{ duration: 0.18, delay: idx * 0.025 }}
                                        >
                                            <Link
                                                href={role.href}
                                                className={`flex items-center gap-3 p-2.5 rounded-xl transition-all group/item ${
                                                    isDark
                                                        ? 'hover:bg-white/10 text-slate-200 hover:text-white'
                                                        : 'hover:bg-slate-100 text-slate-700 hover:text-slate-900'
                                                }`}
                                            >
                                                <div
                                                    className={`w-8 h-8 rounded-lg bg-gradient-to-br ${role.color} flex items-center justify-center text-white shadow-md transition-transform duration-200 group-hover/item:scale-110 group-hover/item:rotate-3`}
                                                >
                                                    <IconComponent className="w-4 h-4" />
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <div className="text-xs font-bold leading-tight flex items-center justify-between">
                                                        <span>{role.name}</span>
                                                    </div>
                                                    <p className="text-[10px] text-slate-400 truncate mt-0.5">
                                                        {role.desc}
                                                    </p>
                                                </div>
                                            </Link>
                                        </motion.div>
                                    );
                                })}
                            </div>
                        </div>
                    </motion.div>
                )}
            </AnimatePresence>
        </div>
    );
}
