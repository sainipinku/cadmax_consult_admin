import { useAlerts } from '@/Components/Alerts';
import ApplicationLogo from '@/Components/ApplicationLogo';
import { Link, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { useInitialDarkMode } from '@/lib/useInitialDarkMode';
import { IoMoon } from "react-icons/io5";
import { FaSun } from "react-icons/fa6";

export default function GuestLayout({ children }) {
    const { successAlert, errorAlert, warningAlert, infoAlert } = useAlerts();

    const { ziggy, flash, errors, messages } = usePage().props;
    useEffect(() => {
        if (errors) {
            Object.entries(errors).forEach(([key, value]) => {
                errorAlert(value);
            });
        }

        // 1. Standard Laravel flash messages
        if (flash?.success) successAlert(flash.success);
        if (flash?.error) errorAlert(flash.error);
        if (flash?.warning) warningAlert(flash.warning);
        if (flash?.info) infoAlert(flash.info);

        // 2. Laravel Flasher messages
        if (messages?.envelopes?.length > 0) {
            messages.envelopes.forEach(({ type, message }) => {
                switch (type) {
                    case 'success':
                        successAlert(message);
                        break;
                    case 'error':
                        errorAlert(message);
                        break;
                    case 'warning':
                        warningAlert(message);
                        break;
                    case 'info':
                        infoAlert(message);
                        break;
                    default:
                        console.warn('Unknown message type:', type);
                }
            });
        }
    }, [messages, flash, errors]);

    const [darkMode, setDarkMode] = useInitialDarkMode();

    return (
        <div className="min-h-screen w-full bg-[#F6F7FA] text-slate-900 transition-colors duration-300 dark:bg-slate-950 dark:text-white">
            {children}
        </div>
    );
}
