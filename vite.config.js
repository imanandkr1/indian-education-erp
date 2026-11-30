import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // Filament back-office (central admin panel)
                'resources/css/app.css',
                'resources/js/app.js',
                // Parent/Student PWA (Livewire + Alpine.js)
                'resources/css/pwa.css',
                'resources/js/pwa.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
