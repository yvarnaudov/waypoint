import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Hanken Grotesk', { weights: [400, 500, 600, 700] }),
                bunny('Space Grotesk', { weights: [500, 600, 700] }),
                bunny('JetBrains Mono', { weights: [400, 500, 600, 700] }),
            ],
        }),
        vue({
            template: {
                transformAssetUrls: { base: null, includeAbsolute: false },
            },
        }),
        tailwindcss(),
        VitePWA({
            // The app shell is rendered by Laravel, so there is no index.html for the plugin to inject into: we register
            // the service worker ourselves (resources/js/app.js) and link the manifest in app.blade.php.
            injectRegister: false,
            registerType: 'autoUpdate',
            // Assets are served from /build/, but the worker itself is served from the site root (the /sw.js route),
            // because a worker can only control pages at or below its own URL, and our pages are /bg/..., /en/...
            base: '/',
            scope: '/',
            manifestFilename: 'manifest.webmanifest',
            manifest: {
                name: 'Waypoint',
                short_name: 'Waypoint',
                description: 'Orienteering competitions',
                start_url: '/',
                scope: '/',
                display: 'standalone',
                orientation: 'portrait',
                theme_color: '#0a0e12',
                background_color: '#0a0e12',
                icons: [
                    { src: '/pwa-64x64.png', sizes: '64x64', type: 'image/png' },
                    { src: '/pwa-192x192.png', sizes: '192x192', type: 'image/png' },
                    { src: '/pwa-512x512.png', sizes: '512x512', type: 'image/png' },
                    { src: '/maskable-icon-512x512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
                ],
            },
            workbox: {
                cleanupOutdatedCaches: true,
                // One self-contained file, so it works from /sw.js without a second /workbox-*.js request.
                inlineWorkboxRuntime: true,
                // Precache entries are relative to the build folder; they are served from /build/.
                modifyURLPrefix: { '': '/build/' },
                // The QR decoder (.wasm) and the self-hosted fonts must be on the phone before the signal is lost.
                globPatterns: ['**/*.{js,css,ico,png,svg,woff2,wasm}'],
                maximumFileSizeToCacheInBytes: 3 * 1024 * 1024,
                // The app shell is server-rendered, so there is no index.html to fall back to; cache pages as they
                // are visited instead. Network first: online you always get fresh data, offline the last copy.
                navigateFallback: null,
                runtimeCaching: [
                    {
                        urlPattern: ({ request }) => request.mode === 'navigate',
                        handler: 'NetworkFirst',
                        options: {
                            cacheName: 'waypoint-pages',
                            networkTimeoutSeconds: 3,
                            expiration: { maxEntries: 20, maxAgeSeconds: 60 * 60 * 24 },
                            cacheableResponse: { statuses: [200] },
                        },
                    },
                    {
                        // The runner's own progress, so a reload without signal still shows where they are.
                        urlPattern: ({ url }) => /\/competitions\/[0-9a-f-]{36}\/progress$/.test(url.pathname),
                        handler: 'NetworkFirst',
                        options: {
                            cacheName: 'waypoint-progress',
                            networkTimeoutSeconds: 3,
                            expiration: { maxEntries: 5, maxAgeSeconds: 60 * 60 * 24 },
                            cacheableResponse: { statuses: [200] },
                        },
                    },
                ],
            },
        }),
    ],
    server: {
        // Reachable from outside the Sail container; the browser talks to it on localhost.
        host: '0.0.0.0',
        hmr: { host: 'localhost' },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
