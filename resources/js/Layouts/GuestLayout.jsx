import { useAlerts } from '@/Components/Alerts';
import ApplicationLogo from '@/Components/ApplicationLogo';
import { Link, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { useInitialDarkMode } from '@/lib/useInitialDarkMode';
import { IoMoon } from "react-icons/io5";
import { FaSun } from "react-icons/fa6";

export default function GuestLayout({ children }) {
    const { flash } = usePage().props;
    const { successAlert, errorAlert, warningAlert, infoAlert } = useAlerts();
    useEffect(() => {
        if (flash?.success) {
            successAlert(flash.success);
        }
        if (flash?.error) {
            errorAlert(flash.error);
        }
        if (flash?.warning) {
            warningAlert(flash.success);
        }
        if (flash?.info) {
            infoAlert(flash.error);
        }
    }, [flash])

    const [darkMode, setDarkMode] = useInitialDarkMode();

    return (
        <>
            <div className="flex min-h-screen flex-col items-center bg-[#F6F7FA] dark:bg-slate-950 relative px-4 sm:px-6 lg:px-8">

                {/* Login Navbar */}
                <div className="w-full absolute top-0 left-0 flex items-center justify-between p-3 bg-white dark:bg-slate-900 shadow-sm sm:px-8 border-b border-slate-200 dark:border-slate-800">

                    {/* Logo */}
                    <Link href={route('home')}>
                        <ApplicationLogo className="h-10 sm:h-12 w-auto" />
                    </Link>

                    {/* Dark/Light Toggle */}
                    <button
                        onClick={() => setDarkMode(!darkMode)}
                        className="flex items-center gap-2 bg-white dark:bg-[#61CC681A] border border-slate-200 dark:border-[#61CC681A] px-3.5 py-2 rounded-[10px] text-sm hover:bg-slate-50 dark:hover:bg-[#61CC6820] transition"
                    >
                        {darkMode ? (
                            <FaSun size={16} className="text-yellow-300" />
                        ) : (
                            <IoMoon size={16} className="text-slate-600" />
                        )}
                        <span className="text-slate-700 dark:text-slate-100 font-medium">
                            {darkMode ? "Light" : "Dark"}
                        </span>
                    </button>
                </div>

                {/* Form Container */}
                <div className="mt-24 w-full px-[10px] md:px-6 py-8 transition-all duration-300">
                    {children}
                </div>
            </div>
        </>
    );
}
