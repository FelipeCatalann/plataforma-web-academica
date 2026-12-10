import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.jsx',
            refresh: true,
        }),
        react(),
    ],
    build: {
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (!id.includes('node_modules')) {
                        return;
                    }

                    if (id.includes('recharts') || id.includes('d3-')) {
                        return 'vendor-charts';
                    }

                    if (id.includes('framer-motion')) {
                        return 'vendor-motion';
                    }

                    if (
                        id.includes('react-markdown') ||
                        id.includes('remark') ||
                        id.includes('rehype') ||
                        id.includes('unified') ||
                        id.includes('mdast') ||
                        id.includes('hast')
                    ) {
                        return 'vendor-markdown';
                    }

                    if (id.includes('@inertiajs') || id.includes('axios')) {
                        return 'vendor-inertia';
                    }

                    if (
                        id.includes('/react/') ||
                        id.includes('\\react\\') ||
                        id.includes('react-dom') ||
                        id.includes('scheduler')
                    ) {
                        return 'vendor-react';
                    }
                },
            },
        },
    },
});
