import './echo';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { __, url } from './lib/i18n';
import { applyTheme, preferredTheme } from './lib/theme';

applyTheme(preferredTheme());

// Offline support: the service worker caches the app, the QR decoder and the runner's pages. It only exists in a
// production build (and needs HTTPS or localhost); in development the Vite dev server serves everything live.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {}));
}

createInertiaApp({
    title: (title) => (title ? `${title} - ${import.meta.env.VITE_APP_NAME}` : import.meta.env.VITE_APP_NAME),
    resolve: (name) => {
        // Lazy: each page is its own chunk, so kids' phones never download the admin screens or the map library.
        const pages = import.meta.glob('./pages/**/*.vue');
        return pages[`./pages/${name}.vue`]();
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) }).use(plugin);

        app.config.globalProperties.__ = __;
        app.config.globalProperties.url = url;

        app.mount(el);
    },
});
