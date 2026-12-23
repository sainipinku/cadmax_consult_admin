import { Head, Link, useForm } from "@inertiajs/react";
import { FaEye, FaEyeSlash, FaSun, FaCompass, FaProjectDiagram, FaCheckCircle } from "react-icons/fa";
import { MdEmail } from "react-icons/md";
import { RiLockPasswordFill } from "react-icons/ri";
import GuestLayout from "../Layouts/GuestLayout";
import ApplicationLogo from "@/Components/ApplicationLogo";
import Checkbox from "@/Components/Checkbox";
import InputError from "@/Components/InputError";
import PrimaryButton from "@/Components/PrimaryButton";
import TextInput from "@/Components/TextInput";
import { useMemo, useState } from "react";
import { useInitialDarkMode } from "@/lib/useInitialDarkMode";
import { IoMoon } from "react-icons/io5";
import { toast } from "react-hot-toast";

const PORTAL_META = {
    surveyor: {
        eyebrow: "Survey Man Portal",
        heroTitle: "Field Survey & Site Control",
        heroSubtitle:
            "Sign in to view your assigned survey projects, site checklists, GPS tracking, and daily execution workflows.",
        formTitle: "Survey Man Login",
        formSubtitle: "Enter your credentials to access your Construction ERP workspace.",
    },
    driver: {
        eyebrow: "Driver Portal",
        heroTitle: "Fleet & Route Operations",
        heroSubtitle:
            "Sign in to manage assigned vehicles, live trip tracking, fuel logs, and site logistics.",
        formTitle: "Driver Login",
        formSubtitle: "Enter your credentials to access your Construction ERP workspace.",
    },
    draftman: {
        eyebrow: "Draft Man Portal",
        heroTitle: "CAD & Drawing Workspace",
        heroSubtitle:
            "Sign in to review survey inputs, upload CAD drawings, and manage drawing revisions.",
        formTitle: "Draft Man Login",
        formSubtitle: "Enter your credentials to access your Construction ERP workspace.",
    },
    default: {
        eyebrow: "Construction ERP",
        heroTitle: "Unified Construction ERP",
        heroSubtitle:
            "Sign in to manage projects, survey workflows, workforce attendance, fleet tracking, and approvals.",
        formTitle: "Sign In",
        formSubtitle: "Welcome back! Enter your credentials to continue to your workspace.",
    },
};

function resolvePortalMeta() {
    if (typeof window === "undefined") return PORTAL_META.default;
    const path = (window.location.pathname || "").toLowerCase();
    if (path.includes("surveyor")) return PORTAL_META.surveyor;
    if (path.includes("driver")) return PORTAL_META.driver;
    if (path.includes("draftman")) return PORTAL_META.draftman;
    return PORTAL_META.default;
}

export default function Login({ status }) {
    const [showPassword, setShowPassword] = useState(false);
    const portal = useMemo(() => resolvePortalMeta(), []);

    const { data, setData, post, processing, errors, reset } = useForm({
        identifier: "",
        password: "",
        remember: false,
    });

    const submit = (e) => {
        e.preventDefault();
        post(route("super.verify"), {
            onFinish: () => reset("password"),
            onError: (formErrors) => {
                const msg = formErrors.identifier || formErrors.password || formErrors.login;
                if (msg) {
                    toast.error(msg, { position: "top-right" });
                }
                if (formErrors.message) {
                    toast.error(formErrors.message, { position: "top-right" });
                }
            },
        });
    };

    const [darkMode, setDarkMode] = useInitialDarkMode();

    return (
        <GuestLayout>
            <Head title={portal.formTitle} />
            <div className="flex min-h-screen w-full">
                {/* Left side - Construction ERP Emerald Hero Banner */}
                <div className="hidden lg:flex lg:w-1/2 relative overflow-hidden bg-slate-950">
                    <img
                        src="https://images.unsplash.com/photo-1503387762-592deb58ef4e?q=80&w=1470&auto=format&fit=crop"
                        alt="Construction ERP"
                        className="object-cover w-full h-full opacity-35"
                    />
                    <div className="absolute inset-0 bg-gradient-to-br from-emerald-950/95 via-emerald-800/85 to-teal-700/85 z-10" />
                    <div className="relative z-20 flex flex-col justify-between w-full p-12 text-white">
                        <div className="flex items-center justify-between">
                            <Link href={route("home")}>
                                <ApplicationLogo className="h-9" />
                            </Link>
                            <span className="rounded-full border border-emerald-300/30 bg-emerald-500/20 px-3.5 py-1 text-[11px] font-bold uppercase tracking-[0.2em] text-emerald-100">
                                {portal.eyebrow}
                            </span>
                        </div>

                        <div className="max-w-lg">
                            <p className="text-[11px] font-bold uppercase tracking-[0.24em] text-emerald-300">
                                Track My Survey • ERP Suite
                            </p>
                            <h1 className="mt-3 text-4xl font-bold tracking-tight text-white">
                                {portal.heroTitle}
                            </h1>
                            <p className="mt-4 text-base leading-relaxed text-emerald-50/90">
                                {portal.heroSubtitle}
                            </p>

                            <div className="mt-8 grid gap-3 sm:grid-cols-3">
                                <div className="rounded-2xl border border-white/15 bg-white/10 p-3.5 backdrop-blur-sm">
                                    <FaProjectDiagram className="text-emerald-300 mb-2" size={18} />
                                    <p className="text-xs font-semibold text-white">Assigned Projects</p>
                                    <p className="mt-0.5 text-[11px] text-emerald-100/80">Live stage visibility</p>
                                </div>
                                <div className="rounded-2xl border border-white/15 bg-white/10 p-3.5 backdrop-blur-sm">
                                    <FaCompass className="text-emerald-300 mb-2" size={18} />
                                    <p className="text-xs font-semibold text-white">Field &amp; Survey</p>
                                    <p className="mt-0.5 text-[11px] text-emerald-100/80">GPS &amp; daily logs</p>
                                </div>
                                <div className="rounded-2xl border border-white/15 bg-white/10 p-3.5 backdrop-blur-sm">
                                    <FaCheckCircle className="text-emerald-300 mb-2" size={18} />
                                    <p className="text-xs font-semibold text-white">Clean Workflow</p>
                                    <p className="mt-0.5 text-[11px] text-emerald-100/80">Verified approvals</p>
                                </div>
                            </div>
                        </div>

                        <p className="text-xs text-emerald-100/75">
                            © {new Date().getFullYear()} Track My Survey • Construction ERP
                        </p>
                    </div>
                </div>

                {/* Right side - Login Form Card */}
                <div className="w-full lg:w-1/2 flex flex-col justify-center bg-[#F6F7FA] dark:bg-slate-950 px-5 sm:px-8 py-10 transition-colors duration-300">
                    <div className="w-full max-w-md mx-auto">
                        <div className="mb-6 flex items-center justify-between lg:hidden">
                            <Link href={route("home")}>
                                <ApplicationLogo className="h-8" />
                            </Link>
                            <button
                                type="button"
                                onClick={() => setDarkMode(!darkMode)}
                                className="flex shrink-0 items-center justify-center bg-white dark:bg-[#61CC681A] w-[40px] h-[40px] border border-[#0000001A] dark:border-[#61CC681A] rounded-[10px] transition hover:bg-gray-50"
                                aria-label="Toggle theme"
                            >
                                {darkMode ? (
                                    <FaSun size={17} className="text-yellow-300" />
                                ) : (
                                    <IoMoon size={17} className="text-slate-600" />
                                )}
                            </button>
                        </div>

                        <div className="rounded-2xl border border-slate-200/90 bg-white p-6 sm:p-8 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div className="flex items-start justify-between gap-4 mb-6">
                                <div>
                                    <p className="text-[10px] font-bold uppercase tracking-[0.18em] text-emerald-600 dark:text-emerald-400">
                                        {portal.eyebrow}
                                    </p>
                                    <h2 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                                        {portal.formTitle}
                                    </h2>
                                    <p className="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                                        {portal.formSubtitle}
                                    </p>
                                </div>

                                <button
                                    type="button"
                                    onClick={() => setDarkMode(!darkMode)}
                                    className="hidden lg:flex shrink-0 items-center justify-center bg-white dark:bg-[#61CC681A] w-[40px] h-[40px] border border-[#0000001A] dark:border-[#61CC681A] rounded-[10px] transition hover:bg-gray-50 dark:hover:bg-[#61CC6820]"
                                    aria-label="Toggle theme"
                                >
                                    {darkMode ? (
                                        <FaSun size={17} className="text-yellow-300" />
                                    ) : (
                                        <IoMoon size={17} className="text-slate-600" />
                                    )}
                                </button>
                            </div>

                            {status && (
                                <div className="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-sm font-medium text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300">
                                    {status}
                                </div>
                            )}

                            <form onSubmit={submit} className="space-y-5">
                                <div>
                                    <label
                                        htmlFor="identifier"
                                        className="mb-2 flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300"
                                    >
                                        <MdEmail size={16} className="text-emerald-600 dark:text-emerald-400" />
                                        Email / Phone / Username
                                    </label>
                                    <TextInput
                                        id="identifier"
                                        type="text"
                                        name="identifier"
                                        value={data.identifier}
                                        onChange={(e) => setData("identifier", e.target.value)}
                                        placeholder="Enter email, phone or username"
                                        className="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white transition-all"
                                        autoComplete="username"
                                        isFocused
                                        required
                                    />
                                    <InputError message={errors.identifier} className="mt-2" />
                                </div>

                                <div>
                                    <label
                                        htmlFor="password"
                                        className="mb-2 flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300"
                                    >
                                        <RiLockPasswordFill size={16} className="text-emerald-600 dark:text-emerald-400" />
                                        Password
                                    </label>
                                    <div className="relative">
                                        <TextInput
                                            id="password"
                                            type={showPassword ? "text" : "password"}
                                            name="password"
                                            value={data.password}
                                            onChange={(e) => setData("password", e.target.value)}
                                            placeholder="Enter your password"
                                            className="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 pr-11 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white transition-all"
                                            autoComplete="current-password"
                                            required
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setShowPassword(!showPassword)}
                                            className="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-emerald-600 dark:text-slate-400 dark:hover:text-emerald-400"
                                            aria-label={showPassword ? "Hide password" : "Show password"}
                                        >
                                            {showPassword ? <FaEyeSlash size={17} /> : <FaEye size={17} />}
                                        </button>
                                    </div>
                                    <InputError message={errors.password || errors.login} className="mt-2" />
                                </div>

                                <div className="flex items-center justify-between gap-2">
                                    <label className="flex items-center cursor-pointer">
                                        <Checkbox
                                            id="remember"
                                            name="remember"
                                            checked={data.remember}
                                            onChange={(e) => setData("remember", e.target.checked)}
                                        />
                                        <span className="ml-2 text-sm text-slate-600 dark:text-slate-300">
                                            Remember me
                                        </span>
                                    </label>

                                    <a
                                        href={route("super.password.request")}
                                        className="text-sm font-medium text-emerald-600 hover:text-emerald-500 dark:text-emerald-400 dark:hover:text-emerald-300"
                                    >
                                        Forgot password?
                                    </a>
                                </div>

                                <div>
                                    <PrimaryButton
                                        className="w-full justify-center rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-3 text-sm font-semibold text-white shadow-sm hover:from-emerald-500 hover:to-teal-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/40 transition"
                                        disabled={processing}
                                    >
                                        {processing ? "Signing in..." : "Log in"}
                                    </PrimaryButton>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </GuestLayout>
    );
}
