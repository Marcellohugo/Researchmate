import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

// Konfigurasi build CSS/JS dan dev server untuk integrasi Laravel Vite.
export default defineConfig({
    // Plugin Laravel menentukan entrypoint dan refresh Blade; Tailwind menghasilkan utilitas CSS.
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    // Dev server mengizinkan pemuatan lintas origin dan mengabaikan direktori dependency/cache/alat pengembangan.
    server: {
        cors: true,
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/storage/framework/views/**',
                '**/vendor/**',
            ],
        },
    },
});
