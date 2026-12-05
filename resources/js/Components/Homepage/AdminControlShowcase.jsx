import { useState } from "react";
import { Link } from "@inertiajs/react";
import {
    Activity,
    ArrowRight,
    CalendarCheck,
    CheckCircle2,
    ClipboardCheck,
    Compass,
    FileCheck2,
    FolderKanban,
    Fuel,
    Handshake,
    History,
    LayoutDashboard,
    MapPin,
    Navigation,
    PenTool,
    Receipt,
    Shield,
    Truck,
    UserCheck,
    Users,
    Wrench,
} from "lucide-react";

const ADMIN_PILLARS = [
    {
        id: "overview",
        label: "Overview & Governance",
        badge: "Control Tower",
        title: "Central Office Control & Company Governance",
        purpose:
            "Manage organizational structure, company clients, staff rosters, role permissions, and full audit history without leaving one administrative dashboard.",
        modules: [
            {
                name: "ERP Dashboard",
                icon: LayoutDashboard,
                summary: "Live company overview showing active projects, team capacity, attendance metrics, and pending CAD approval alerts.",
            },
            {
                name: "Role Management",
                icon: Shield,
                summary: "Pre-configured and custom company roles (Admin, Project Admin, Surveyor, Draft Person, Driver, Site Manager) with granular permission checkboxes.",
            },
            {
                name: "Employee Management",
                icon: Users,
                summary: "Complete workforce directory with employee IDs (EMP codes), mobile logins, role badges, and company scoping.",
            },
            {
                name: "Client Registration",
                icon: UserCheck,
                summary: "Organized client profiles connected directly to projects, billing invoices, and handover deliverables.",
            },
            {
                name: "Activity & Audit Logs",
                icon: History,
                summary: "Automated chronological trail across web portals and mobile apps tracking assignments, check-ins, CAD reviews, and updates.",
            },
        ],
        previewStats: [
            { label: "Active Roles", value: "7 Portals" },
            { label: "Audit Trail", value: "Web + Mobile" },
            { label: "Tenant Scoping", value: "Company Isolated" },
        ],
    },
    {
        id: "projects",
        label: "Projects, Survey & CAD",
        badge: "Field-to-Office Flow",
        title: "Projects & Budget, Multi-Day Surveys & CAD Approval Pipeline",
        purpose:
            "Keep every survey project structured from site setup and Dynamic Checklists to Day 1 / Day 2 field uploads, CAD drafting, and Admin sign-off.",
        modules: [
            {
                name: "Projects & Budget",
                icon: FolderKanban,
                summary: "Create sites with Khasra number, site area, scope of work, lifecycle stage, budget tracking, and dedicated project team rosters.",
            },
            {
                name: "Day-Wise Survey Reviews",
                icon: Compass,
                summary: "Review Day 1, Day 2, and ongoing survey visits, coordinates, measurements, field photos, and send revision feedback.",
            },
            {
                name: "CAD Drafting & Approval Workflow",
                icon: PenTool,
                summary: "Draft Person uploads DWG/DXF, PDF, or site images, triggering automatic Admin assignment and banner review notifications.",
            },
            {
                name: "Dynamic Checklists",
                icon: ClipboardCheck,
                summary: "Track task-grouped and day-grouped inspection items inside each project with real-time completion percentages.",
            },
        ],
        previewStats: [
            { label: "Auto CAD Routing", value: "Project Admin" },
            { label: "Survey Continuity", value: "Day 1, Day 2+" },
            { label: "Checklist Sync", value: "Live Progress" },
        ],
    },
    {
        id: "field",
        label: "GPS, Attendance & Fleet",
        badge: "Live Telemetry",
        title: "Google Maps Tracking, Attendance Logs, Vehicles & Equipment",
        purpose:
            "Eliminate manual status calls by tracking team positions, daily movement routes, attendance check-ins, vehicle trips, fuel entries, and equipment utilization.",
        modules: [
            {
                name: "Location Tracking",
                icon: MapPin,
                summary: "Google Maps live team overview and daily route history with Today / Yesterday / Date Pick filters, distance, points, and duration.",
            },
            {
                name: "Attendance Logs",
                icon: CalendarCheck,
                summary: "GPS-captured mobile check-in and check-out logs tied directly to active project assignments and working-hour records.",
            },
            {
                name: "Vehicle Management & Vehicle Tracking",
                icon: Truck,
                summary: "Register fleet vehicles, assign drivers to projects, and review vehicle route pings and dispatch history.",
            },
            {
                name: "Fuel History Logs",
                icon: Fuel,
                summary: "Inspect fuel entries submitted from driver mobile screens with quantity, cost, and verification workflow.",
            },
            {
                name: "Equipment Management & Equipment Tracking",
                icon: Wrench,
                summary: "Organize surveying instruments and site equipment into categories, track active project allocations, and record daily usage and returns.",
            },
        ],
        previewStats: [
            { label: "Map Engine", value: "Google Maps" },
            { label: "Fleet & Fuel", value: "Verified Logs" },
            { label: "Attendance", value: "GPS Check-In" },
        ],
    },
    {
        id: "finance",
        label: "Finance & Closure",
        badge: "Commercial Closeout",
        title: "Accounts & Billing, Handover & Closure and Legal Compliance",
        purpose:
            "Close every project cleanly with financial visibility, verified deliverables, client handover tracking, and website policy management.",
        modules: [
            {
                name: "Accounts & Billing",
                icon: Receipt,
                summary: "Manage project invoices, client payments, expenses, advance receipts, and commercial pending balances.",
            },
            {
                name: "Handover & Closure",
                icon: Handshake,
                summary: "Complete final project handover steps, client approval state, and archive deliverables ready for submission.",
            },
            {
                name: "Dynamic Website Legal Pages",
                icon: FileCheck2,
                summary: "Database-backed Privacy Policy & Terms and Conditions pages immediately synced across public web and mobile API.",
            },
        ],
        previewStats: [
            { label: "Billing State", value: "Invoices & Receipts" },
            { label: "Project Closure", value: "Ready for Submission" },
            { label: "Legal Sync", value: "Web + Mobile API" },
        ],
    },
    {
        id: "portals",
        label: "Connected Role Portals",
        badge: "Dedicated Access",
        title: "Dedicated Login Portals & Synced Mobile Field App",
        purpose:
            "Every person in your surveying workflow logs into a role-focused portal or mobile screen with only the permissions they need.",
        modules: [
            {
                name: "Super Admin & Admin Portals",
                icon: Shield,
                summary: "Full company administration, multi-project control, CAD drawing approvals, fleet verification, and team management.",
            },
            {
                name: "Survey Man (Surveyor) Portal",
                icon: Compass,
                summary: "Site check-ins, daily survey data, measurements, and field photograph submissions from mobile and web.",
            },
            {
                name: "Draft Man Portal",
                icon: PenTool,
                summary: "Receive approved survey packets, upload DWG/PDF/image sheets, and track revision requests cleanly.",
            },
            {
                name: "Driver & Field Member Portals",
                icon: Navigation,
                summary: "Daily route logs, trip start/end reporting, fuel receipts, attendance check-in, and task updates.",
            },
        ],
        previewStats: [
            { label: "Web Portals", value: "7 Roles" },
            { label: "Mobile Field App", value: "Sanctum API" },
            { label: "Role Isolation", value: "Permission Driven" },
        ],
    },
];

/**
 * Interactive Admin Control Tower showcase explaining the purpose of the Admin Panel and its live capabilities.
 */
export default function AdminControlShowcase({ onOpenDemo }) {
    const [activeTab, setActiveTab] = useState(ADMIN_PILLARS[0].id);
    const activePillar = ADMIN_PILLARS.find((p) => p.id === activeTab) || ADMIN_PILLARS[0];

    return (
        <section
            id="admin-panel"
            className="relative overflow-hidden bg-slate-50 py-20 transition-colors dark:bg-[#061610]"
        >
            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-3xl text-center">
                    <span className="inline-flex items-center gap-2 rounded-full border border-[#50B000]/30 bg-[#50B000]/10 px-4 py-1 text-xs font-bold uppercase tracking-[0.22em] text-[#3D8B00] dark:text-[#80D000]">
                        <Activity size={13} />
                        Admin Panel &amp; Operational Control
                    </span>
                    <h2 className="mt-4 text-3xl font-extrabold tracking-tight text-[#08241C] dark:text-white sm:text-4xl">
                        Inside the Track My Survey Admin Panel — What Works Live Today
                    </h2>
                    <p className="mt-4 text-sm leading-6 text-slate-600 dark:text-slate-300 sm:text-base">
                        The Admin Panel gives surveying business owners, project admins, and supervisors full command over office and field execution — connecting live Google Maps visibility, attendance, multi-day surveys, CAD approvals, vehicles, fuel, equipment, billing, and role permissions in one system.
                    </p>
                </div>

                {/* Interactive Category Switcher */}
                <div className="mt-10 flex flex-wrap justify-center gap-2">
                    {ADMIN_PILLARS.map((pillar) => {
                        const isActive = pillar.id === activePillar.id;
                        return (
                            <button
                                key={pillar.id}
                                type="button"
                                onClick={() => setActiveTab(pillar.id)}
                                className={`rounded-xl px-4 py-2.5 text-xs font-bold transition-all sm:text-sm ${
                                    isActive
                                        ? "bg-gradient-to-r from-[#50B000] to-emerald-600 text-white shadow-lg shadow-[#50B000]/25"
                                        : "border border-slate-200 bg-white text-slate-700 hover:border-[#50B000]/40 hover:text-[#3D8B00] dark:border-emerald-500/20 dark:bg-[#0A1F17] dark:text-slate-300 dark:hover:border-emerald-400/40 dark:hover:text-white"
                                }`}
                            >
                                {pillar.label}
                            </button>
                        );
                    })}
                </div>

                {/* Active Admin Pillar Panel */}
                <div className="mt-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-xl shadow-slate-200/60 dark:border-emerald-500/20 dark:bg-[#0A1F17] dark:shadow-none sm:p-8">
                    <div className="grid gap-8 lg:grid-cols-12 lg:items-start">
                        {/* Left Purpose & Telemetry Summary Card */}
                        <div className="rounded-2xl bg-gradient-to-br from-[#04120D] via-[#08241C] to-[#0D3526] p-6 text-white lg:col-span-5">
                            <span className="inline-flex items-center rounded-full border border-emerald-400/30 bg-emerald-500/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-[#80D000]">
                                {activePillar.badge}
                            </span>
                            <h3 className="mt-4 text-xl font-extrabold leading-snug text-white sm:text-2xl">
                                {activePillar.title}
                            </h3>
                            <p className="mt-3 text-sm leading-6 text-slate-300">
                                {activePillar.purpose}
                            </p>

                            <div className="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-3 lg:grid-cols-1">
                                {activePillar.previewStats.map((stat) => (
                                    <div
                                        key={stat.label}
                                        className="flex items-center justify-between rounded-xl border border-white/10 bg-white/5 px-4 py-3"
                                    >
                                        <span className="text-xs font-medium text-slate-300">
                                            {stat.label}
                                        </span>
                                        <span className="text-xs font-bold text-[#80D000]">
                                            {stat.value}
                                        </span>
                                    </div>
                                ))}
                            </div>

                            <div className="mt-6 flex flex-wrap gap-3">
                                <Link
                                    href={route("login")}
                                    className="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-xs font-bold text-[#08241C] transition hover:bg-emerald-50"
                                >
                                    Sign In to Admin Panel
                                    <ArrowRight size={14} />
                                </Link>
                                {onOpenDemo && (
                                    <button
                                        type="button"
                                        onClick={onOpenDemo}
                                        className="inline-flex items-center gap-2 rounded-xl border border-emerald-400/40 bg-emerald-500/15 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-emerald-500/25"
                                    >
                                        Walkthrough Demo
                                    </button>
                                )}
                            </div>
                        </div>

                        {/* Right Live Working Modules Grid */}
                        <div className="grid gap-4 sm:grid-cols-2 lg:col-span-7">
                            {activePillar.modules.map((mod) => {
                                const Icon = mod.icon;
                                return (
                                    <div
                                        key={mod.name}
                                        className="rounded-2xl border border-slate-200/90 bg-slate-50/70 p-4 transition hover:border-[#50B000]/40 hover:bg-white dark:border-emerald-500/15 dark:bg-[#05150F] dark:hover:border-emerald-400/35"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <div className="flex items-center gap-2.5">
                                                <div className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 text-white shadow-sm">
                                                    <Icon size={17} />
                                                </div>
                                                <h4 className="text-sm font-bold text-[#08241C] dark:text-white">
                                                    {mod.name}
                                                </h4>
                                            </div>
                                            <CheckCircle2
                                                size={15}
                                                className="shrink-0 text-[#50B000] dark:text-[#80D000]"
                                                aria-hidden="true"
                                            />
                                        </div>
                                        <p className="mt-2.5 text-xs leading-5 text-slate-600 dark:text-slate-300">
                                            {mod.summary}
                                        </p>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}
