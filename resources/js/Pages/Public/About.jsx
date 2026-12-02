import { Head, Link } from '@inertiajs/react';
import { ThemeProvider, useTheme } from '@/Contexts/ThemeContext';
import HomepageLayout, { useBookDemo } from '@/Layouts/HomepageLayout';
import Footer from '@/Components/Homepage/Footer';
import {
    ArrowRight,
    Building2,
    CalendarCheck,
    Compass,
    MapPin,
    ShieldCheck,
    Truck,
} from 'lucide-react';

function AboutContent() {
    const { isDark } = useTheme();
    const { openDemo } = useBookDemo();

    const pillars = [
        {
            icon: Compass,
            title: 'For Surveying Firms',
            body: 'Centralize every land, topographic, highway, metro, and engineering survey project inside one structured workspace—replacing scattered spreadsheets, calls, and informal messaging.',
        },
        {
            icon: Truck,
            title: 'For Field Teams & Drivers',
            body: 'Equip surveyors, draft persons, drivers, and vehicle crews with daily route tracking, site check-ins, field photograph uploads, and continuous multi-day work logs.',
        },
        {
            icon: ShieldCheck,
            title: 'For Supervisors & Admins',
            body: 'Govern every project from one Admin Panel with live Google Maps visibility, dynamic checklists, CAD drafting approval workflows, RBAC access controls, and billing oversight.',
        },
    ];

    return (
        <div
            className={`pt-28 pb-20 transition-colors duration-300 ${
                isDark
                    ? 'bg-gradient-to-b from-[#04120D] via-[#061A13] to-[#04120D] text-white'
                    : 'bg-gradient-to-b from-[#F8FAF9] via-white to-[#F2F7F4] text-slate-900'
            }`}
        >
            <div className="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                {/* Header */}
                <div className="mb-14 text-center">
                    <span
                        className={`inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-semibold uppercase tracking-wider ${
                            isDark
                                ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                : 'border-emerald-200 bg-emerald-50 text-[#3A8400]'
                        }`}
                    >
                        <Building2 size={14} />
                        About Track My Survey
                    </span>
                    <h1 className="mt-5 text-3xl font-extrabold tracking-tight sm:text-5xl">
                        Connecting Every Survey Site With Office Control
                    </h1>
                    <p
                        className={`mx-auto mt-5 max-w-3xl text-base leading-relaxed sm:text-lg ${
                            isDark ? 'text-slate-300' : 'text-slate-600'
                        }`}
                    >
                        Track My Survey is an integrated Surveying Business Management & Field Operations Software platform
                        built specifically for land surveying companies, infrastructure surveyors, GIS specialists, and
                        engineering consultancy firms.
                    </p>
                </div>

                {/* Operational Pillars */}
                <div className="grid gap-6 md:grid-cols-3">
                    {pillars.map((item) => (
                        <div
                            key={item.title}
                            className={`rounded-2xl border p-6 transition-all ${
                                isDark
                                    ? 'border-emerald-500/20 bg-[#0A1F17]/90 hover:border-emerald-400/40'
                                    : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/40 hover:shadow-md'
                            }`}
                        >
                            <div className="mb-4 inline-flex h-12 w-12 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/20">
                                <item.icon size={22} />
                            </div>
                            <h2 className="text-lg font-bold">{item.title}</h2>
                            <p className={`mt-2.5 text-sm leading-relaxed ${isDark ? 'text-slate-300' : 'text-slate-600'}`}>
                                {item.body}
                            </p>
                        </div>
                    ))}
                </div>

                {/* Connected Workflow Summary */}
                <div
                    className={`mt-12 rounded-3xl border p-8 sm:p-10 ${
                        isDark
                            ? 'border-emerald-500/25 bg-gradient-to-br from-[#08241C] to-[#0A1F17]'
                            : 'border-emerald-200 bg-gradient-to-br from-emerald-50/70 to-white'
                    }`}
                >
                    <div className="grid items-center gap-8 lg:grid-cols-3">
                        <div className="lg:col-span-2">
                            <div className="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[#50B000] dark:text-emerald-400">
                                <MapPin size={14} />
                                Built Around Real Surveying Workflows
                            </div>
                            <h2 className="mt-2 text-2xl font-bold sm:text-3xl">
                                Every Project. Every Team. Every Field Operation. Connected.
                            </h2>
                            <p className={`mt-3 text-sm leading-relaxed sm:text-base ${isDark ? 'text-slate-300' : 'text-slate-600'}`}>
                                From client onboarding and resource allocation to live Google Maps location monitoring, daily
                                site photographs, equipment & vehicle tracking, CAD drafting approval, and billing closure —
                                Track My Survey eliminates operational blind spots across multi-location surveying operations.
                            </p>
                        </div>

                        <div className="flex flex-col gap-3 sm:flex-row lg:flex-col">
                            <button
                                type="button"
                                onClick={openDemo}
                                className="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500"
                            >
                                <CalendarCheck size={16} />
                                Book a Free Demo
                            </button>
                            <Link
                                href={`${route('homepage')}#features`}
                                className={`inline-flex items-center justify-center gap-2 rounded-xl border px-6 py-3 text-sm font-semibold transition-all ${
                                    isDark
                                        ? 'border-emerald-500/30 bg-white/5 text-white hover:bg-emerald-500/10'
                                        : 'border-emerald-200 bg-white text-[#06281E] hover:bg-emerald-50'
                                }`}
                            >
                                Explore Features
                                <ArrowRight size={15} />
                            </Link>
                            <Link
                                href={route('contact.show')}
                                className={`inline-flex items-center justify-center gap-2 rounded-xl px-6 py-2.5 text-sm font-medium transition-colors ${
                                    isDark ? 'text-emerald-300 hover:text-white' : 'text-emerald-700 hover:text-[#3A8400]'
                                }`}
                            >
                                Contact Us
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}

/**
 * Public About Us page for the Track My Survey (TrackMySurvey) field operations platform.
 */
export default function About() {
    return (
        <ThemeProvider>
            <Head title="About Us | Track My Survey" />
            <HomepageLayout>
                <AboutContent />
                <Footer />
            </HomepageLayout>
        </ThemeProvider>
    );
}
