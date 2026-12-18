import { Link } from '@inertiajs/react';

export default function ResponsiveNavLink({
    active = false,
    className = '',
    children,
    ...props
}) {
    return (
        <Link
            {...props}
            className={`flex w-full items-start  py-2 pe-4 ps-3 ${
                active
                    ? 'rounded-xl border-emerald-500 bg-emerald-50 text-emerald-700 focus:border-emerald-700 focus:bg-emerald-100 focus:text-emerald-800 dark:border-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-300 dark:focus:border-emerald-400 dark:focus:bg-emerald-950 dark:focus:text-emerald-200'
                    : 'rounded-xl border-transparent text-slate-700 hover:bg-slate-50 hover:text-slate-900 focus:border-slate-300 focus:bg-slate-50 focus:text-slate-800 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:border-slate-600 dark:focus:bg-slate-800 dark:focus:text-slate-200'
            } text-base font-medium transition duration-150 ease-in-out focus:outline-none ${className}`}
        >
            {children}
        </Link>
    );
}
