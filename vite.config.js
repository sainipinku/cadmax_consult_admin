import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
    server: {
        host: '127.0.0.1',
    },
    plugins: [
        laravel({
            input: 'resources/js/app.jsx',
            refresh: true,
        }),
        react(),
    ],
    build: {
        outDir: 'public/build',
        manifest: 'manifest.json',
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (!id.includes('node_modules')) {
                        return;
                    }
                    if (id.includes('@inertiajs/')) {
                        return 'vendor-inertia';
                    }
                    if (id.includes('/node_modules/react/') || id.includes('/node_modules/react-dom/') || id.includes('/node_modules/scheduler/')) {
                        return 'vendor-react';
                    }
                    if (id.includes('recharts') || id.includes('d3-')) {
                        return 'vendor-charts';
                    }
                    if (id.includes('jspdf')) {
                        return 'vendor-pdf';
                    }
                    if (id.includes('xlsx') || id.includes('file-saver')) {
                        return 'vendor-excel';
                    }
                    if (id.includes('@react-google-maps/')) {
                        return 'vendor-maps';
                    }
                    if (id.includes('framer-motion') || id.includes('gsap') || id.includes('swiper')) {
                        return 'vendor-motion';
                    }
                    if (id.includes('lucide-react') || id.includes('react-icons') || id.includes('@heroicons/') || id.includes('@headlessui/') || id.includes('@radix-ui/')) {
                        return 'vendor-ui';
                    }
                },
            },
        },
    },
    resolve: {
        alias: {
            moment: 'moment',
        },
    },
});
