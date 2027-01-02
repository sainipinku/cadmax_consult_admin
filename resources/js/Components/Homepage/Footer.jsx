import { useEffect, useRef } from 'react';
import { Link } from '@inertiajs/react';
import { useTheme } from '@/Contexts/ThemeContext';
import { useLanguage } from '@/Contexts/LanguageContext';
import PublicBrandMark from '@/Components/PublicBrandMark';
import {
    gsap,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';

export default function Footer() {
    const { isDark } = useTheme();
    const { copy, localizedPath } = useLanguage();
    const t = copy.footer;
    const currentYear = new Date().getFullYear();
    const footerRef = useRef(null);

    useEffect(() => {
        if (!footerRef.current || prefersReducedMotion()) return undefined;
        registerPublicGsapPlugins();

        const ctx = gsap.context(() => {
            gsap.from('.footer-stagger-col', {
                y: 22,
                opacity: 0,
                duration: 0.65,
                stagger: 0.1,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: footerRef.current,
                    start: 'top 90%',
                    once: true,
                },
            });
        }, footerRef);

        return () => ctx.revert();
    }, []);

    const bgColor = isDark ? 'bg-[#04120D] border-emerald-500/20' : 'bg-[#F2F7F4] border-emerald-100';
    const textColor = isDark ? 'text-white' : 'text-[#06281E]';
    const subTextColor = isDark ? 'text-slate-400' : 'text-[#4B6358]';

    const platformLinks = [
        { name: t.coreFeatures, href: localizedPath('/homepage') + '#features' },
        { name: t.adminPanel, href: localizedPath('/homepage') + '#admin-panel' },
        { name: t.howItWorks, href: localizedPath('/homepage') + '#workflow' },
        { name: t.aboutUs, href: localizedPath('/about') },
        { name: t.contact, href: localizedPath('/contact') },
    ];

    const careerLinks = [
        { name: t.browseJobs, href: localizedPath('/jobs') },
        { name: t.hiringCompanies, href: localizedPath('/companies') },
        { name: t.portalSignIn, href: route('login') },
    ];

    return (
        <footer ref={footerRef} className={`border-t ${bgColor}`}>
            <div className="max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8 py-12">
                <div className="grid gap-8 md:grid-cols-12">
                    {/* Brand */}
                    <div className="footer-stagger-col md:col-span-5">
                        <Link href={localizedPath('/homepage')} className="inline-flex items-center mb-4">
                            <PublicBrandMark isDark={isDark} size="sm" subtitle={copy.nav.brandSubtitle} />
                        </Link>
                        <p className={`text-sm max-w-sm mb-4 leading-relaxed ${subTextColor}`}>
                            {t.tagline}
                        </p>
                    </div>

                    {/* Platform Links */}
                    <div className="footer-stagger-col md:col-span-3">
                        <h2 className={`font-semibold text-sm mb-4 ${textColor}`}>{t.platformHeading}</h2>
                        <ul className="space-y-2">
                            {platformLinks.map((link) => (
                                <li key={link.name}>
                                    <Link href={link.href} className={`text-sm ${subTextColor} hover:text-[#50B000] dark:hover:text-emerald-400 transition-colors`}>
                                        {link.name}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>

                    {/* Careers & Contact */}
                    <div className="footer-stagger-col md:col-span-4">
                        <h2 className={`font-semibold text-sm mb-4 ${textColor}`}>{t.careersHeading}</h2>
                        <ul className="space-y-2 mb-4">
                            {careerLinks.map((link) => (
                                <li key={link.name}>
                                    <Link href={link.href} className={`text-sm ${subTextColor} hover:text-[#50B000] dark:hover:text-emerald-400 transition-colors`}>
                                        {link.name}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        <ul className={`space-y-1.5 text-sm ${subTextColor}`}>
                            <li>
                                <a
                                    href="mailto:support@trackmysurvey.com"
                                    className="hover:text-[#50B000] dark:hover:text-emerald-400 transition-colors"
                                >
                                    support@trackmysurvey.com
                                </a>
                            </li>
                            <li>trackmysurvey.com</li>
                        </ul>
                    </div>
                </div>

                {/* Bottom */}
                <div className={`mt-8 pt-8 border-t ${isDark ? 'border-emerald-500/20' : 'border-emerald-100'} flex flex-col md:flex-row items-center justify-between gap-4`}>
                    <p className={`text-sm ${subTextColor}`}>
                        © {currentYear} {t.rightsReserved}
                    </p>
                    <div className="flex items-center gap-4 text-sm">
                        <Link href={localizedPath('/privacy-policy')} className={`${subTextColor} hover:text-[#50B000] dark:hover:text-emerald-400`}>{t.privacyPolicy}</Link>
                        <Link href={localizedPath('/terms-and-conditions')} className={`${subTextColor} hover:text-[#50B000] dark:hover:text-emerald-400`}>{t.termsConditions}</Link>
                    </div>
                </div>
            </div>
        </footer>
    );
}
