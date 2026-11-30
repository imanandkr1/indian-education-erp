import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // Base & Filament panel isolated themes
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/filament/super-admin/theme.css',
                'resources/css/filament/tenant/theme.css',
                // Parent/Student PWA (Livewire + Alpine.js)
                'resources/css/pwa.css',
                'resources/js/pwa.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
