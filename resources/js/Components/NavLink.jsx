import React from 'react';
import { Link } from '@inertiajs/react';

export default function NavLink({
    active = false,
    className = '',
    children,
    ...props
}) {
    // Separate icon (first child) from text (remaining children)
    const childrenArray = React.Children.toArray(children);
    const icon = childrenArray[0];
    const text = childrenArray.slice(1);

    return (
        <Link
            {...props}
            className={
                'group flex items-center gap-[10px] relative pb-[10px] ' +
                (active
                    ? 'text-emerald-600 dark:text-emerald-400 font-[600] '
                    : ' text-[16px] font-[600] text-slate-600 hover:text-emerald-600 dark:text-slate-300 dark:hover:text-emerald-400') +
                className
            }
        >
            {icon}
            <span className="max-w-0 overflow-hidden group-hover:max-w-[200px] transition-all duration-300 whitespace-nowrap opacity-0 group-hover:opacity-100">
                {text}
            </span>
        </Link>
    );
}
