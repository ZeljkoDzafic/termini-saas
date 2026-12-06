import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/filament/panel.css', 'resources/css/filament/panel-utilities.css'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        // Vite dev server radi u svom kontejneru (docker-compose servis "vite"); browser na hostu
        // pristupa preko localhost:5173, dok HMR websocket i dalje mora znati svoj javni host.
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        hmr: {
            host: 'localhost',
        },
    },
});
