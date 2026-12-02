import { useTheme } from '@/Contexts/ThemeContext';
import { Link } from '@inertiajs/react';
import { Twitter, Linkedin, Github, Instagram } from 'lucide-react';
import PublicBrandMark from '@/Components/PublicBrandMark';

export default function Footer() {
    const { isDark } = useTheme();
    const currentYear = new Date().getFullYear();

    const bgColor = isDark ? 'bg-[#04120D] border-emerald-500/20' : 'bg-[#F2F7F4] border-emerald-100';
    const textColor = isDark ? 'text-white' : 'text-[#06281E]';
    const subTextColor = isDark ? 'text-slate-400' : 'text-[#4B6358]';

    const links = [
        { name: 'Core Features', href: route('homepage') + '#features' },
        { name: 'Admin Panel', href: route('homepage') + '#admin-panel' },
        { name: 'How It Works', href: route('homepage') + '#workflow' },
        { name: 'About Us', href: route('about') },
        { name: 'Contact', href: route('contact.show') },
    ];

    const socialLinks = [
        { name: 'Twitter', icon: Twitter, href: '#' },
        { name: 'LinkedIn', icon: Linkedin, href: '#' },
        { name: 'GitHub', icon: Github, href: '#' },
        { name: 'Instagram', icon: Instagram, href: '#' },
    ];

    return (
        <footer className={`border-t ${bgColor}`}>
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
                <div className="grid md:grid-cols-4 gap-8">
                    {/* Brand */}
                    <div className="md:col-span-2">
                        <Link href={route('homepage')} className="inline-flex items-center mb-4">
                            <PublicBrandMark isDark={isDark} size="sm" subtitle="Field Operations & ERP" />
                        </Link>
                        <p className={`text-sm max-w-sm mb-4 ${subTextColor}`}>
                            Track My Survey — Every Project. Every Team. Every Field Operation. Connected.
                        </p>
                        <div className="flex items-center gap-3">
                            {socialLinks.map((social) => (
                                <a
                                    key={social.name}
                                    href={social.href}
                                    className={`p-2 rounded-lg transition-colors ${subTextColor} hover:text-[#50B000] dark:hover:text-emerald-400`}
                                    aria-label={social.name}
                                >
                                    <social.icon className="w-4 h-4" />
                                </a>
                            ))}
                        </div>
                    </div>

                    {/* Links */}
                    <div>
                        <h3 className={`font-semibold text-sm mb-4 ${textColor}`}>Quick Links</h3>
                        <ul className="space-y-2">
                            {links.map((link) => (
                                <li key={link.name}>
                                    <Link href={link.href} className={`text-sm ${subTextColor} hover:text-[#50B000] dark:hover:text-emerald-400 transition-colors`}>
                                        {link.name}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>

                    {/* Contact */}
                    <div>
                        <h3 className={`font-semibold text-sm mb-4 ${textColor}`}>Contact</h3>
                        <ul className={`space-y-2 text-sm ${subTextColor}`}>
                            <li>support@trackmysurvey.com</li>
                            <li>trackmysurvey.com</li>
                        </ul>
                    </div>
                </div>

                {/* Bottom */}
                <div className={`mt-8 pt-8 border-t ${isDark ? 'border-emerald-500/20' : 'border-emerald-100'} flex flex-col md:flex-row items-center justify-between gap-4`}>
                    <p className={`text-sm ${subTextColor}`}>
                        © {currentYear} Track My Survey. All rights reserved.
                    </p>
                    <div className="flex items-center gap-4 text-sm">
                        <Link href="/privacy-policy" className={`${subTextColor} hover:text-[#50B000] dark:hover:text-emerald-400`}>Privacy Policy</Link>
                        <Link href="/terms-and-conditions" className={`${subTextColor} hover:text-[#50B000] dark:hover:text-emerald-400`}>Terms &amp; Conditions</Link>
                    </div>
                </div>
            </div>
        </footer>
    );
}
