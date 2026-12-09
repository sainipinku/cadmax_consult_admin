import { Head, Link } from '@inertiajs/react';
import { ThemeProvider, useTheme } from '@/Contexts/ThemeContext';
import HomepageLayout, { useBookDemo } from '@/Layouts/HomepageLayout';
import AdminControlShowcase from '@/Components/Homepage/AdminControlShowcase';
import Footer from '@/Components/Homepage/Footer';
import PublicBrandMark from '@/Components/PublicBrandMark';
import { motion } from 'framer-motion';
import {
    AlertTriangle,
    ArrowRight,
    BarChart3,
    Building2,
    CalendarCheck,
    Camera,
    Car,
    CheckCircle2,
    ClipboardList,
    Compass,
    FileText,
    FolderKanban,
    Globe,
    Layers,
    Map,
    MapPin,
    Navigation,
    PhoneCall,
    ShieldCheck,
    Sparkles,
    Truck,
    Users,
    Workflow,
    Wrench,
} from 'lucide-react';

function HomepageContent() {
    const { isDark } = useTheme();
    const { openDemo } = useBookDemo();

    const problems = [
        {
            icon: FolderKanban,
            title: 'Unorganized Project Management',
            description: 'Difficulty managing multiple active projects and their assignments.',
        },
        {
            icon: MapPin,
            title: 'No Field Visibility',
            description: 'Managers struggle to know where survey teams are working.',
        },
        {
            icon: PhoneCall,
            title: 'Manual Team Coordination',
            description: 'Repeated phone calls to coordinate surveyors and field activities.',
        },
        {
            icon: Truck,
            title: 'Vehicle & Driver Management',
            description: 'Difficulty organizing drivers, vehicles and team assignments.',
        },
        {
            icon: ClipboardList,
            title: 'No Daily Work Records',
            description: 'Field progress and daily activities are not properly documented.',
        },
        {
            icon: Camera,
            title: 'Scattered Photographs',
            description: 'Site photographs and updates get lost across WhatsApp and personal devices.',
        },
        {
            icon: Layers,
            title: 'Multi-Day Survey Management',
            description: 'Difficult to maintain continuous records of long-duration surveys.',
        },
        {
            icon: AlertTriangle,
            title: 'Delayed Reporting',
            description: 'Supervisors spend time collecting updates and following up with field teams.',
        },
        {
            icon: BarChart3,
            title: 'Limited Project Accountability',
            description: 'Difficult to understand field movement, work progress and resource utilization.',
        },
    ];

    const coreFeatures = [
        {
            number: '1',
            icon: FolderKanban,
            title: 'Centralized Project Management',
            subtitle: 'Manage all your surveying projects from a single dashboard.',
            bullets: [
                'Create and organize projects.',
                'Maintain project details and site information.',
                'Assign teams to individual projects.',
                'Monitor active and completed assignments.',
                'Keep project-related records organized.',
                'Manage multiple projects simultaneously.',
            ],
        },
        {
            number: '2',
            icon: Map,
            title: 'Live Team Location Tracking on Google Maps',
            subtitle: 'Know where your survey teams are operating.',
            bullets: [
                'View multiple survey teams on a single Google Maps interface.',
                'Monitor recorded team locations.',
                'Identify the locations of different field assignments.',
                'View team and project information alongside map locations.',
                'Get a centralized geographical view of field operations.',
            ],
        },
        {
            number: '3',
            icon: Navigation,
            title: 'Daily Route & Movement Tracking',
            subtitle: 'Understand the movement of field teams throughout the working day.',
            bullets: [
                'View recorded team movement on Google Maps.',
                'Visualize the route travelled during the day.',
                'Review recorded location history.',
                'Understand field movement between different locations.',
                'Improve field visibility and operational accountability.',
            ],
            note: 'Location tracking and route history depend on device permissions, connectivity and enabled tracking functionality.',
        },
        {
            number: '4',
            icon: Users,
            title: 'Survey Team Management',
            subtitle: 'Organize your workforce and field assignments.',
            bullets: [
                'Create and manage survey teams.',
                'Assign surveyors to projects.',
                'Manage team responsibilities.',
                'View team assignments.',
                'Organize field deployment.',
            ],
        },
        {
            number: '5',
            icon: Car,
            title: 'Driver & Vehicle Management',
            subtitle: 'Manage transportation and field resources in one place.',
            bullets: [
                'Maintain driver information.',
                'Organize vehicle details.',
                'Assign drivers and vehicles to projects or teams.',
                'Connect transportation resources with field assignments.',
            ],
        },
        {
            number: '6',
            icon: ClipboardList,
            title: 'Daily Survey Activity & Progress Tracking',
            subtitle: 'Maintain a continuous record of field operations.',
            bullets: [
                'Record daily survey activities.',
                'Maintain Day 1, Day 2 and subsequent work records.',
                'Monitor project progress through field updates.',
                'Keep daily activities connected to the relevant project.',
                'Organize records for long-duration surveys.',
            ],
        },
        {
            number: '7',
            icon: Camera,
            title: 'Field Photographs & Documentation',
            subtitle: 'Keep project-related field information organized.',
            bullets: [
                'Upload site photographs.',
                'Maintain field documentation.',
                'Associate photographs with relevant projects.',
                'Record site updates and observations.',
                'Keep field information accessible to the office.',
            ],
        },
        {
            number: '8',
            icon: ShieldCheck,
            title: 'Supervisor & Admin Dashboard',
            subtitle: 'Bring office management and field operations together.',
            bullets: [
                'View project assignments.',
                'Review team activities and submissions.',
                'Monitor available field updates.',
                'Follow ongoing project status.',
                'Improve coordination between supervisors and surveyors.',
            ],
        },
        {
            number: '9',
            icon: Globe,
            title: 'Multi-Location Survey Management',
            subtitle: 'Manage projects spread across different geographical locations.',
            bullets: [
                'Organize multiple site assignments.',
                'View field operations geographically.',
                'Coordinate different survey teams.',
                'Maintain project-wise field records.',
                'Manage operations across cities, districts and regions.',
            ],
        },
    ];

    const workflowSteps = [
        {
            step: 'STEP 01',
            title: 'Create Project',
            description: 'The administrator creates a project and enters the relevant project information.',
            icon: FolderKanban,
        },
        {
            step: 'STEP 02',
            title: 'Assign Resources',
            description: 'The supervisor assigns surveyors, field teams, drivers and vehicles.',
            icon: Users,
        },
        {
            step: 'STEP 03',
            title: 'Start Field Operations',
            description: 'The assigned team proceeds to the site and carries out its surveying activities.',
            icon: Compass,
        },
        {
            step: 'STEP 04',
            title: 'Monitor on Google Maps',
            description: 'Management gets a geographical view of team locations and recorded movement, where tracking is enabled.',
            icon: MapPin,
        },
        {
            step: 'STEP 05',
            title: 'Record Daily Progress',
            description: 'Surveyors maintain daily activities, photographs and field updates against the project.',
            icon: Camera,
        },
        {
            step: 'STEP 06',
            title: 'Review Project Updates',
            description: 'The office and supervisor can review submitted field information and follow project progress.',
            icon: FileText,
        },
    ];

    const industries = [
        { name: 'Land Surveying Companies', icon: Compass },
        { name: 'Topographical Surveying Firms', icon: Map },
        { name: 'Infrastructure Surveying Companies', icon: Building2 },
        { name: 'Highway & Road Survey Teams', icon: Navigation },
        { name: 'Metro & Railway Survey Projects', icon: Workflow },
        { name: 'GIS & Mapping Companies', icon: Globe },
        { name: 'Engineering Consultancy Firms', icon: Wrench },
        { name: 'Construction Surveying Teams', icon: Layers },
        { name: 'Urban Planning & Development Consultants', icon: MapPin },
    ];

    const whyTrackMySurvey = [
        'One centralized platform for surveying operations.',
        'Better visibility of multiple field teams.',
        'Google Maps-based geographical monitoring.',
        'Organized project and team assignments.',
        'Daily field activity records.',
        'Connected driver and vehicle management.',
        'Organized field photographs and updates.',
        'Better coordination between office and site.',
    ];

    return (
        <div className={isDark ? 'bg-[#04120D] text-white' : 'bg-[#F8FAF9] text-[#06281E]'}>
            {/* ============================================================== */}
            {/* 1. HERO SECTION                                                */}
            {/* ============================================================== */}
            <section
                className={`relative overflow-hidden pt-28 pb-20 lg:pt-36 lg:pb-28 ${
                    isDark
                        ? 'bg-gradient-to-br from-[#04120D] via-[#08241C] to-[#061A13]'
                        : 'bg-gradient-to-br from-[#F8FAF9] via-[#EEF7F1] to-white'
                }`}
            >
                {/* Topographic contour glow */}
                <div className="pointer-events-none absolute inset-0 overflow-hidden">
                    <div className="absolute -top-24 -right-24 h-96 w-96 rounded-full bg-[#50B000]/15 blur-3xl" />
                    <div className="absolute bottom-0 -left-24 h-80 w-80 rounded-full bg-emerald-500/15 blur-3xl" />
                </div>

                <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="grid items-center gap-12 lg:grid-cols-12">
                        {/* Left Column */}
                        <motion.div
                            initial={{ opacity: 0, y: 20 }}
                            animate={{ opacity: 1, y: 0 }}
                            transition={{ duration: 0.55 }}
                            className="lg:col-span-7"
                        >
                            <div
                                className={`inline-flex flex-wrap items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-bold uppercase tracking-wider ${
                                    isDark
                                        ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                        : 'border-emerald-200 bg-white text-[#3A8400] shadow-sm'
                                }`}
                            >
                                <Sparkles size={14} className="text-[#50B000] dark:text-emerald-400" />
                                <span>TRACK MY SURVEY</span>
                                <span className="opacity-40">|</span>
                                <span className="normal-case font-semibold">
                                    Surveying Business Management & Field Operations Software
                                </span>
                            </div>

                            <h1
                                aria-label="Manage Your Projects. Track Your Teams. Control Your Field Operations."
                                className="mt-6 text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl lg:text-6xl"
                            >
                                Manage Your Projects.{' '}
                                <span className="bg-gradient-to-r from-[#50B000] via-emerald-500 to-[#80D000] bg-clip-text text-transparent">
                                    Track Your Teams.
                                </span>{' '}
                                Control Your Field Operations.
                            </h1>

                            <p
                                className={`mt-6 text-base leading-relaxed sm:text-lg ${
                                    isDark ? 'text-slate-200' : 'text-[#314A3F]'
                                }`}
                            >
                                Track My Survey is an integrated business management platform designed specifically for
                                land surveying companies, infrastructure surveyors and engineering firms.
                            </p>

                            <p
                                className={`mt-4 text-sm leading-relaxed sm:text-base ${
                                    isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                }`}
                            >
                                Manage projects, assign survey teams, organize drivers and vehicles, monitor field
                                activities, track team movement on Google Maps and maintain daily project records —
                                all from one centralized platform.
                            </p>

                            <p
                                className={`mt-4 inline-flex items-center gap-2 text-sm font-semibold sm:text-base ${
                                    isDark ? 'text-emerald-300' : 'text-[#3A8400]'
                                }`}
                            >
                                <CheckCircle2 size={18} className="text-[#50B000] shrink-0" />
                                Your entire surveying operation, connected in one place.
                            </p>

                            <div className="mt-8 flex flex-wrap items-center gap-4">
                                <button
                                    type="button"
                                    onClick={openDemo}
                                    className="inline-flex items-center gap-2.5 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-7 py-3.5 text-sm font-bold text-white shadow-xl shadow-emerald-600/25 transition-all hover:scale-[1.01] hover:from-[#439600] hover:to-emerald-500 sm:text-base"
                                >
                                    <CalendarCheck size={18} />
                                    Get a Demo
                                </button>
                                <a
                                    href="#features"
                                    className={`inline-flex items-center gap-2 rounded-xl border px-7 py-3.5 text-sm font-bold transition-all sm:text-base ${
                                        isDark
                                            ? 'border-emerald-500/35 bg-white/5 text-white hover:bg-emerald-500/15'
                                            : 'border-emerald-200 bg-white text-[#06281E] shadow-sm hover:border-[#50B000] hover:bg-emerald-50'
                                    }`}
                                >
                                    Explore Features
                                    <ArrowRight size={17} />
                                </a>
                            </div>
                        </motion.div>

                        {/* Right Column: Field Operations Control Overview Card */}
                        <motion.div
                            initial={{ opacity: 0, y: 24 }}
                            animate={{ opacity: 1, y: 0 }}
                            transition={{ duration: 0.65, delay: 0.1 }}
                            className="lg:col-span-5"
                        >
                            <div
                                className={`rounded-3xl border p-6 shadow-2xl ${
                                    isDark
                                        ? 'border-emerald-500/25 bg-[#0A1F17]/95 shadow-black/50'
                                        : 'border-emerald-200 bg-white/95 shadow-emerald-950/10'
                                }`}
                            >
                                <div className="flex items-center justify-between border-b pb-4 border-emerald-500/15">
                                    <PublicBrandMark isDark={isDark} size="sm" subtitle="Field & Admin Command" />
                                    <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-3 py-1 text-xs font-semibold text-[#50B000] dark:text-emerald-300">
                                        <span className="h-2 w-2 rounded-full bg-[#50B000] animate-pulse" />
                                        Google Maps Sync
                                    </span>
                                </div>

                                <div className="mt-5 grid grid-cols-2 gap-3">
                                    {[
                                        { label: 'Project Control', value: 'Projects & Budget', icon: FolderKanban },
                                        { label: 'Live Map View', value: 'Teams & Routes', icon: MapPin },
                                        { label: 'Fleet & Gear', value: 'Vehicles, Fuel & Kits', icon: Truck },
                                        { label: 'Office Sign-Off', value: 'CAD & Closure', icon: ShieldCheck },
                                    ].map((stat) => (
                                        <div
                                            key={stat.label}
                                            className={`rounded-2xl border p-3.5 ${
                                                isDark
                                                    ? 'border-emerald-500/15 bg-[#061711]'
                                                    : 'border-emerald-100 bg-[#F8FAF9]'
                                            }`}
                                        >
                                            <stat.icon size={18} className="text-[#50B000] dark:text-emerald-400" />
                                            <div className="mt-2 text-xs font-semibold uppercase tracking-wide opacity-70">
                                                {stat.label}
                                            </div>
                                            <div className="mt-0.5 text-sm font-bold">{stat.value}</div>
                                        </div>
                                    ))}
                                </div>

                                <div
                                    className={`mt-5 rounded-2xl border p-4 ${
                                        isDark
                                            ? 'border-emerald-500/20 bg-emerald-950/40'
                                            : 'border-emerald-200 bg-emerald-50/70'
                                    }`}
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <div>
                                            <p className="text-xs font-bold uppercase tracking-wider text-[#50B000] dark:text-emerald-400">
                                                What the Admin Panel Runs
                                            </p>
                                            <p className={`mt-1 text-xs ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                                                ERP Dashboard, RBAC Roles, Attendance, Google Maps, Vehicles, Equipment, CAD & Billing.
                                            </p>
                                        </div>
                                        <a
                                            href="#admin-panel"
                                            className="shrink-0 inline-flex items-center gap-1 rounded-xl bg-[#50B000] px-3 py-2 text-xs font-bold text-white transition-colors hover:bg-[#439600]"
                                        >
                                            Inspect
                                            <ArrowRight size={13} />
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </motion.div>
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 2. THE PROBLEM WE SOLVE                                        */}
            {/* ============================================================== */}
            <section
                id="problem"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#061A13]' : 'border-emerald-100 bg-white'
                }`}
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-3xl text-center">
                        <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                            THE PROBLEM WE SOLVE
                        </span>
                        <h2 className="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">
                            Managing a Surveying Business Shouldn’t Mean Managing Hundreds of Calls.
                        </h2>
                        <p className={`mt-4 text-base leading-relaxed ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                            Surveying companies manage multiple projects, teams, vehicles and field locations every day.
                            But when operations depend on WhatsApp, phone calls, spreadsheets and manual reporting,
                            managing everything becomes difficult.
                        </p>
                        <p className="mt-4 text-sm font-bold uppercase tracking-wider text-[#50B000] dark:text-emerald-400">
                            Track My Survey helps solve these challenges:
                        </p>
                    </div>

                    <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {problems.map((problem) => (
                            <div
                                key={problem.title}
                                className={`rounded-2xl border p-6 transition-all ${
                                    isDark
                                        ? 'border-emerald-500/20 bg-[#0A1F17] hover:border-emerald-400/40'
                                        : 'border-emerald-100 bg-[#F8FAF9] hover:border-[#50B000]/40 hover:bg-white hover:shadow-md'
                                }`}
                            >
                                <div className="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-[#50B000]/15 text-[#50B000] dark:bg-emerald-500/15 dark:text-emerald-400">
                                    <problem.icon size={21} />
                                </div>
                                <h3 className="mt-4 text-base font-bold">{problem.title}</h3>
                                <p className={`mt-2 text-sm leading-relaxed ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                                    {problem.description}
                                </p>
                            </div>
                        ))}
                    </div>

                    <div className="mt-10 text-center">
                        <div
                            className={`inline-flex items-center gap-2 rounded-full border px-6 py-2.5 text-sm font-bold ${
                                isDark
                                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                                    : 'border-emerald-200 bg-emerald-50 text-[#3A8400]'
                            }`}
                        >
                            <CheckCircle2 size={16} />
                            One platform. Better visibility. More organized operations.
                        </div>
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 3. CORE FEATURES (9 MODULES)                                   */}
            {/* ============================================================== */}
            <section
                id="features"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#04120D]' : 'border-emerald-100 bg-[#F8FAF9]'
                }`}
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-3xl text-center">
                        <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                            CORE FEATURES
                        </span>
                        <h2 className="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">
                            Every Capability Built for Surveying & Field Operations
                        </h2>
                    </div>

                    <div className="mt-14 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                        {coreFeatures.map((feature) => (
                            <div
                                key={feature.number}
                                className={`flex flex-col rounded-2xl border p-6 transition-all ${
                                    isDark
                                        ? 'border-emerald-500/20 bg-[#0A1F17]/90 hover:border-emerald-400/40'
                                        : 'border-emerald-100 bg-white shadow-sm hover:border-[#50B000]/40 hover:shadow-md'
                                }`}
                            >
                                <div className="flex items-center justify-between gap-3">
                                    <div className="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-md shadow-emerald-600/20">
                                        <feature.icon size={21} />
                                    </div>
                                    <span
                                        className={`rounded-full px-3 py-1 text-xs font-bold ${
                                            isDark
                                                ? 'bg-emerald-500/15 text-emerald-300'
                                                : 'bg-emerald-50 text-[#3A8400]'
                                        }`}
                                    >
                                        Feature 0{feature.number}
                                    </span>
                                </div>

                                <h3 className="mt-5 text-lg font-bold leading-snug">
                                    {feature.number}. {feature.title}
                                </h3>
                                <p className={`mt-1.5 text-sm font-medium ${isDark ? 'text-emerald-300' : 'text-[#3A8400]'}`}>
                                    {feature.subtitle}
                                </p>

                                <ul className="mt-4 space-y-2 text-sm flex-1">
                                    {feature.bullets.map((bullet) => (
                                        <li
                                            key={bullet}
                                            className={`flex items-start gap-2.5 ${
                                                isDark ? 'text-slate-300' : 'text-[#4B6358]'
                                            }`}
                                        >
                                            <CheckCircle2
                                                size={15}
                                                className="mt-0.5 shrink-0 text-[#50B000] dark:text-emerald-400"
                                            />
                                            <span>{bullet}</span>
                                        </li>
                                    ))}
                                </ul>

                                {feature.note && (
                                    <p
                                        className={`mt-4 rounded-xl border p-3 text-xs leading-relaxed ${
                                            isDark
                                                ? 'border-amber-500/25 bg-amber-500/10 text-amber-200'
                                                : 'border-amber-200 bg-amber-50 text-amber-900'
                                        }`}
                                    >
                                        {feature.note}
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 4. ADMIN PANEL PURPOSE & LIVE MODULES SHOWCASE                 */}
            {/* ============================================================== */}
            <AdminControlShowcase onOpenDemo={openDemo} />

            {/* ============================================================== */}
            {/* 5. HOW TRACK MY SURVEY WORKS                                   */}
            {/* ============================================================== */}
            <section
                id="workflow"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#04120D]' : 'border-emerald-100 bg-[#F8FAF9]'
                }`}
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-3xl text-center">
                        <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                            HOW TRACK MY SURVEY WORKS
                        </span>
                        <h2 className="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">
                            From Project Assignment to Field Reporting
                        </h2>
                    </div>

                    <div className="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {workflowSteps.map((item) => (
                            <div
                                key={item.step}
                                className={`relative rounded-2xl border p-6 transition-all ${
                                    isDark
                                        ? 'border-emerald-500/20 bg-[#0A1F17]'
                                        : 'border-emerald-100 bg-white shadow-sm'
                                }`}
                            >
                                <div className="flex items-center justify-between">
                                    <span className="rounded-lg bg-gradient-to-r from-[#50B000] to-emerald-600 px-3 py-1 text-xs font-extrabold tracking-wider text-white">
                                        {item.step}
                                    </span>
                                    <item.icon size={20} className="text-[#50B000] dark:text-emerald-400" />
                                </div>
                                <h3 className="mt-4 text-lg font-bold">{item.title}</h3>
                                <p className={`mt-2 text-sm leading-relaxed ${isDark ? 'text-slate-300' : 'text-[#4B6358]'}`}>
                                    {item.description}
                                </p>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 6. BUILT FOR SURVEYING PROFESSIONALS                           */}
            {/* ============================================================== */}
            <section
                id="industries"
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#061A13]' : 'border-emerald-100 bg-white'
                }`}
            >
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="grid gap-12 lg:grid-cols-12 lg:items-start">
                        {/* Built For Surveying Professionals */}
                        <div className="lg:col-span-7">
                            <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                                BUILT FOR SURVEYING PROFESSIONALS
                            </span>
                            <h2 className="mt-3 text-3xl font-extrabold tracking-tight">
                                Track My Survey is designed for businesses involved in:
                            </h2>

                            <div className="mt-8 grid gap-3.5 sm:grid-cols-2">
                                {industries.map((industry) => (
                                    <div
                                        key={industry.name}
                                        className={`flex items-center gap-3 rounded-xl border p-4 ${
                                            isDark
                                                ? 'border-emerald-500/20 bg-[#0A1F17]'
                                                : 'border-emerald-100 bg-[#F8FAF9]'
                                        }`}
                                    >
                                        <div className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#50B000]/15 text-[#50B000] dark:bg-emerald-500/15 dark:text-emerald-400">
                                            <industry.icon size={18} />
                                        </div>
                                        <span className="text-sm font-semibold">{industry.name}</span>
                                    </div>
                                ))}
                            </div>
                        </div>

                        {/* Why Track My Survey? */}
                        <div
                            className={`rounded-3xl border p-7 lg:col-span-5 ${
                                isDark
                                    ? 'border-emerald-500/25 bg-[#0A1F17]'
                                    : 'border-emerald-200 bg-gradient-to-br from-emerald-50/80 to-white shadow-sm'
                            }`}
                        >
                            <span className="text-xs font-bold uppercase tracking-[0.2em] text-[#50B000] dark:text-emerald-400">
                                WHY TRACK MY SURVEY?
                            </span>
                            <h3 className="mt-2 text-2xl font-extrabold leading-snug">
                                Designed Around the Real Workflow of Surveying Companies
                            </h3>

                            <ul className="mt-6 space-y-3">
                                {whyTrackMySurvey.map((reason) => (
                                    <li
                                        key={reason}
                                        className={`flex items-start gap-3 text-sm font-medium ${
                                            isDark ? 'text-slate-200' : 'text-[#06281E]'
                                        }`}
                                    >
                                        <CheckCircle2
                                            size={17}
                                            className="mt-0.5 shrink-0 text-[#50B000] dark:text-emerald-400"
                                        />
                                        <span>{reason}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                </div>
            </section>

            {/* ============================================================== */}
            {/* 7. FINAL CALL TO ACTION                                        */}
            {/* ============================================================== */}
            <section
                className={`py-20 border-t ${
                    isDark ? 'border-emerald-500/15 bg-[#04120D]' : 'border-emerald-100 bg-[#F8FAF9]'
                }`}
            >
                <div className="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                    <div
                        className={`relative overflow-hidden rounded-3xl border p-8 text-center sm:p-14 ${
                            isDark
                                ? 'border-emerald-500/30 bg-gradient-to-br from-[#08241C] via-[#0A1F17] to-[#04120D]'
                                : 'border-emerald-200 bg-gradient-to-br from-[#06281E] via-[#08241C] to-[#04120D] text-white shadow-2xl shadow-emerald-950/20'
                        }`}
                    >
                        <div className="pointer-events-none absolute -top-20 right-0 h-64 w-64 rounded-full bg-[#50B000]/20 blur-3xl" />

                        <span className="relative inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/15 px-4 py-1 text-xs font-bold uppercase tracking-widest text-emerald-300">
                            FINAL CALL TO ACTION
                        </span>

                        <h2 className="relative mt-5 text-3xl font-extrabold leading-tight text-white sm:text-4xl">
                            Stop Managing Your Surveying Business Through Scattered Information.
                        </h2>

                        <p className="relative mx-auto mt-4 max-w-2xl text-base text-slate-200">
                            Bring your projects, survey teams, drivers, vehicles and field operations together.
                        </p>
                        <p className="relative mx-auto mt-2 max-w-2xl text-base font-semibold text-emerald-300">
                            Take control of your surveying operations with Track My Survey.
                        </p>

                        <div className="relative mt-8 flex flex-wrap items-center justify-center gap-4">
                            <button
                                type="button"
                                onClick={openDemo}
                                className="inline-flex items-center gap-2.5 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-500 px-8 py-4 text-base font-bold text-white shadow-xl shadow-emerald-600/30 transition-all hover:scale-[1.01] hover:from-[#439600] hover:to-emerald-400"
                            >
                                <CalendarCheck size={19} />
                                Book a Free Demo
                            </button>
                            <a
                                href="#admin-panel"
                                className="inline-flex items-center gap-2 rounded-xl border border-emerald-400/35 bg-white/10 px-7 py-4 text-base font-semibold text-white transition-all hover:bg-white/15"
                            >
                                Explore Admin Panel
                                <ArrowRight size={17} />
                            </a>
                        </div>

                        <div className="relative mt-10 border-t border-white/15 pt-8">
                            <div className="flex flex-col items-center justify-center gap-2">
                                <span className="text-xs font-bold uppercase tracking-[0.25em] text-[#80D000]">
                                    TRACK MY SURVEY
                                </span>
                                <p className="text-lg font-bold text-white">
                                    Every Project. Every Team. Every Field Operation. Connected.
                                </p>
                            </div>

                            <div className="mt-5 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs text-slate-300">
                                <Link href="/privacy-policy" className="hover:text-emerald-300 transition-colors">
                                    Privacy Policy
                                </Link>
                                <Link href="/terms-and-conditions" className="hover:text-emerald-300 transition-colors">
                                    Terms &amp; Conditions
                                </Link>
                                <Link href={route('about')} className="hover:text-emerald-300 transition-colors">
                                    About Track My Survey
                                </Link>
                                <Link href={route('contact.show')} className="hover:text-emerald-300 transition-colors">
                                    Contact Support
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Footer */}
            <Footer />
        </div>
    );
}

/**
 * Public Homepage displaying Track My Survey surveying business features, workflow,
 * industries, demo booking triggers, and Admin Control Panel capabilities.
 */
export default function Homepage() {
    return (
        <ThemeProvider>
            <Head title="Track My Survey — Surveying Business Management & Field Operations Software" />
            <HomepageLayout>
                <HomepageContent />
            </HomepageLayout>
        </ThemeProvider>
    );
}
