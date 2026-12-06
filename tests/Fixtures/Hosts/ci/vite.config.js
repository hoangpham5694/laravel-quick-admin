import { fileURLToPath, URL } from 'node:url';
import react from "@vitejs/plugin-react";
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => ({
    plugins: [
        // Vitest uses Vite for transforms and does not need Laravel's HMR integration.
        mode !== 'test' && laravel({
            input: ["resources/js/lqa/app.tsx", 'resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@lqa': fileURLToPath(new URL('./resources/js/lqa', import.meta.url)),
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
}));
