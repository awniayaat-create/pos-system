// Fonts are bundled (no CDN) so the offline edition looks the same without internet.
import '@fontsource/inter/400.css';
import '@fontsource/inter/500.css';
import '@fontsource/inter/600.css';
import '@fontsource/inter/700.css';
import '@fontsource/ibm-plex-sans-arabic/400.css';
import '@fontsource/ibm-plex-sans-arabic/500.css';
import '@fontsource/ibm-plex-sans-arabic/600.css';
import '@fontsource/ibm-plex-sans-arabic/700.css';
import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { createPinia } from 'pinia';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { applyBrandColor } from './ui/brand';

const appName = () => document.querySelector('meta[name="app-name"]')?.content || 'Nuqta POS';

// Core pages live in resources/js/Pages; a module's pages are named
// "Module::Path", e.g. "Catalog::Products/Index" →
// modules/Catalog/resources/js/Pages/Products/Index.vue
const corePages = import.meta.glob('./Pages/**/*.vue');
const modulePages = import.meta.glob('../../modules/*/resources/js/Pages/**/*.vue');

function resolvePage(name) {
    let loader;
    if (name.includes('::')) {
        const [module, page] = name.split('::');
        loader = modulePages[`../../modules/${module}/resources/js/Pages/${page}.vue`];
    } else {
        loader = corePages[`./Pages/${name}.vue`];
    }
    if (!loader) throw new Error(`Page not found: ${name}`);
    return loader();
}

function applyPage(page) {
    const app = page.props.app ?? {};
    document.documentElement.lang = app.locale ?? 'ar';
    document.documentElement.dir = app.dir ?? 'rtl';
    applyBrandColor(app.primaryColor);
}

router.on('success', (event) => applyPage(event.detail.page));

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName()}` : appName()),
    resolve: resolvePage,
    setup({ el, App, props, plugin }) {
        applyPage(props.initialPage);

        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(createPinia())
            .use(ZiggyVue)
            .mount(el);
    },
    progress: { color: 'rgb(var(--color-primary))' },
});
