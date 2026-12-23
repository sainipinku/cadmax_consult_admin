import { Dialog } from '@headlessui/react';
import { ArrowRight, CheckCircle2, Globe, X } from 'lucide-react';
import Modal from '@/Components/Modal';
import PublicBrandMark from '@/Components/PublicBrandMark';
import { useTheme } from '@/Contexts/ThemeContext';

const LANGUAGE_OPTIONS = [
    {
        code: 'en',
        badge: 'EN',
        title: 'English',
        subtitle: 'Continue in English',
        lang: 'en',
    },
    {
        code: 'hi',
        badge: 'हिं',
        title: 'हिंदी',
        subtitle: 'हिंदी में जारी रखें',
        lang: 'hi',
    },
];

/**
 * First-visit bilingual language selector modal for the public Track My Survey website.
 * Uses Dialog.Title rendered as h2 so every page keeps its single SEO h1.
 */
export default function LanguageSelectorModal({
    show = false,
    currentLocale = 'en',
    onSelect = () => {},
    onClose = () => {},
}) {
    const { isDark } = useTheme();

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="md"
            flush={true}
            zindex={70}
            className="border border-emerald-500/20 shadow-2xl shadow-emerald-950/20"
        >
            <div className="bg-white p-6 text-slate-900 dark:bg-[#071A13] dark:text-white sm:p-7">
                <div className="flex items-start justify-between gap-4 border-b border-slate-200 pb-4 dark:border-emerald-500/20">
                    <div className="flex flex-col gap-2.5">
                        <div className="flex items-center gap-2.5">
                            <PublicBrandMark size="sm" isDark={isDark} />
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-[#50B000]/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-[#3D8B00] dark:text-[#80D000]">
                                <Globe size={12} aria-hidden="true" />
                                Language / भाषा
                            </span>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Close language selector"
                        className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <X size={18} aria-hidden="true" />
                    </button>
                </div>

                <div className="mt-5 text-center sm:text-left">
                    <Dialog.Title
                        as="h2"
                        className="text-xl font-extrabold tracking-tight text-[#08241C] dark:text-white"
                    >
                        Choose Your Language
                    </Dialog.Title>
                    <p
                        lang="hi"
                        className="mt-1 text-sm font-semibold text-[#3D8B00] dark:text-[#80D000]"
                    >
                        अपनी पसंदीदा भाषा चुनें
                    </p>
                    <p className="mt-2 text-xs leading-relaxed text-slate-500 dark:text-slate-300">
                        Select how you want to view Track My Survey. You can change it anytime from the top bar.
                    </p>
                </div>

                <div className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    {LANGUAGE_OPTIONS.map((option) => {
                        const isActive = currentLocale === option.code;

                        return (
                            <button
                                key={option.code}
                                type="button"
                                lang={option.lang}
                                onClick={() => onSelect(option.code)}
                                aria-pressed={isActive}
                                className={`group relative flex flex-col items-start rounded-xl border-2 p-4 text-left transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#50B000] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-[#071A13] ${
                                    isActive
                                        ? 'border-[#50B000] bg-[#50B000]/10 shadow-sm shadow-[#50B000]/15 dark:border-[#6CD400] dark:bg-emerald-500/15'
                                        : 'border-slate-200 bg-slate-50/70 hover:border-[#50B000]/60 hover:bg-[#50B000]/5 dark:border-emerald-500/20 dark:bg-white/5 dark:hover:border-[#6CD400]/60 dark:hover:bg-emerald-500/10'
                                }`}
                            >
                                <div className="flex w-full items-center justify-between gap-2">
                                    <span
                                        className={`inline-flex h-8 min-w-8 items-center justify-center rounded-lg px-2 text-xs font-extrabold ${
                                            isActive
                                                ? 'bg-[#50B000] text-white'
                                                : 'bg-white text-[#08241C] shadow-sm dark:bg-[#0D2E22] dark:text-emerald-200'
                                        }`}
                                    >
                                        {option.badge}
                                    </span>

                                    {isActive ? (
                                        <CheckCircle2
                                            size={18}
                                            aria-hidden="true"
                                            className="text-[#3D8B00] dark:text-[#80D000]"
                                        />
                                    ) : (
                                        <ArrowRight
                                            size={16}
                                            aria-hidden="true"
                                            className="text-slate-400 transition-transform group-hover:translate-x-0.5 group-hover:text-[#3D8B00] dark:group-hover:text-[#80D000]"
                                        />
                                    )}
                                </div>

                                <span className="mt-3 text-base font-extrabold text-[#08241C] dark:text-white">
                                    {option.title}
                                </span>
                                <span className="mt-0.5 text-xs text-slate-600 dark:text-slate-300">
                                    {option.subtitle}
                                </span>
                            </button>
                        );
                    })}
                </div>

                <p className="mt-5 border-t border-slate-200 pt-3.5 text-center text-[11px] leading-relaxed text-slate-500 dark:border-emerald-500/20 dark:text-slate-400">
                    Switch anytime between EN &amp; हिं from the header. &bull;{' '}
                    <span lang="hi">ऊपर दिए गए मेनू से कभी भी भाषा बदलें।</span>
                </p>
            </div>
        </Modal>
    );
}
