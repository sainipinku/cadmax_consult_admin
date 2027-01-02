import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import AccountDeactivatedModal from './Components/AccountDeactivatedModal';

const resetBodyScroll = () => {
    document.body.style.overflow = '';
    document.body.style.pointerEvents = '';
    document.body.removeAttribute('data-scroll-locked');
    document.body.classList.remove('overflow-hidden');
    document.documentElement.classList.remove('overflow-hidden');
    document.documentElement.style.overflow = '';
};

router.on('start', resetBodyScroll);
router.on('navigate', resetBodyScroll);
router.on('finish', resetBodyScroll);

const rawEnvAppName = import.meta.env.VITE_APP_NAME;
const appName = !rawEnvAppName || rawEnvAppName === 'Laravel' ? 'Track My Survey' : rawEnvAppName;

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistrations().then((registrations) => {
        registrations.forEach((registration) => {
            const scriptURL =
                registration.active?.scriptURL ||
                registration.waiting?.scriptURL ||
                registration.installing?.scriptURL;

            if (scriptURL && scriptURL.includes('firebase-messaging-sw.js')) {
                registration.unregister();
            }
        });
    });
}

createInertiaApp({
    title: (title) => {
        if (!title) return appName;
        return /track\s*my\s*survey/i.test(title) ? title : `${title} | ${appName}`;
    },
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <>
                <App {...props} />
                <AccountDeactivatedModal initialProps={props?.initialPage?.props} />
            </>
        );
    },
    progress: {
        color: '#4B5563',
    },
});
