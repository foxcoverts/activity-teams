import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import checker from 'vite-plugin-checker';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/mobile.css',
                'resources/css/filament/theme.css',
                'resources/js/app.ts',
                'resources/js/booking-weather.ts',
                'resources/js/mobile/shell.ts',
                'resources/js/tours.ts',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
        checker({
            typescript: true,
            eslint: {
                lintCommand: 'eslint .',
            },
            overlay: {
                initialIsOpen: 'error',
            },
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
