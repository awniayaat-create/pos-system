<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ releases: Object, web: { type: Object, default: () => ({}) } });
const { t } = useTrans();
const page = usePage();
const server = computed(() => (typeof window !== 'undefined' ? window.location.origin : ''));

const apps = [
    { key: 'windows', icon: 'monitor', title: 'Windows', text: 'For the cashier computer: the cashier, the kitchen screen and the dashboard in one app. Installs Microsoft WebView2 by itself if missing.', file: 'Setup (.exe)' },
    { key: 'android', icon: 'smartphone', title: 'Android', text: 'For waiters and tablets: the tables in 3D, the cashier and the manager app.', file: 'APK' },
    { key: 'ios', icon: 'tablet', title: 'iPhone and iPad', text: 'The same app for iPhone. Not on the App Store yet: install it with Sideloadly or AltStore.', file: 'IPA' },
    { key: 'offline_server', icon: 'server', title: 'Offline edition', text: 'The whole system on one Windows computer in the shop, without internet. The apps connect to it at http://pos.lan.', file: 'ZIP' },
];

// The delivery apps are offered once they are built: a shop without delivery never sees them.
const delivery = computed(() =>
    [
        { key: 'delivery', icon: 'store', title: 'Delivery app for customers', text: 'Your customers order from the restaurants and follow the driver on the map.' },
        { key: 'partner', icon: 'truck', title: 'Delivery app for drivers and restaurants', text: 'The driver takes orders and delivers; the restaurant accepts them and sets the time.' },
    ].filter((a) => props.releases[a.key + '_android'] || props.releases[a.key + '_ios'] || props.web[a.key]),
);

const size = (bytes) => (bytes ? (bytes / 1048576).toFixed(bytes > 104857600 ? 0 : 1) + ' MB' : '');
const setLocale = (locale) => router.post(route('locale.update'), { locale }, { preserveScroll: true });
</script>

<template>
    <Head :title="t('Download Nuqta')" />
    <div class="min-h-screen bg-bg">
        <header class="mx-auto flex max-w-5xl items-center justify-between px-4 py-5">
            <Link href="/" class="flex items-center gap-2 font-semibold">
                <span class="flex h-9 w-9 items-center justify-center rounded-card bg-primary text-primary-fg"><UiIcon name="store" :size="18" /></span>
                {{ page.props.app?.name || 'Nuqta POS' }}
            </Link>
            <div class="flex gap-1 text-sm">
                <button v-for="(l, key) in { ar: 'العربية', ckb: 'کوردی', en: 'English' }" :key="key" type="button" class="rounded px-2 py-1 text-muted hover:bg-surface-2" @click="setLocale(key)">{{ l }}</button>
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-4 pb-16">
            <h1 class="text-3xl font-bold">{{ t('Download Nuqta') }}</h1>
            <p class="mt-2 text-lg text-muted">{{ t('One app for the cashier, the waiters, the kitchen and the manager, on Windows, Android and iPhone.') }}</p>

            <div class="mt-8 grid gap-4 sm:grid-cols-2" data-test="downloads">
                <div v-for="a in apps" :key="a.key" class="flex flex-col rounded-card border border-line bg-surface p-5 shadow-card" :data-test="'download-' + a.key">
                    <div class="flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-card bg-primary/10 text-primary"><UiIcon :name="a.icon" :size="22" /></span>
                        <div>
                            <p class="text-lg font-semibold">{{ t(a.title) }}</p>
                            <p v-if="releases[a.key]" class="num text-xs text-muted" dir="ltr">v{{ releases[a.key].version }} · {{ size(releases[a.key].size) }}</p>
                        </div>
                    </div>
                    <p class="mt-3 flex-1 text-sm text-muted">{{ t(a.text) }}</p>
                    <a
                        v-if="releases[a.key]"
                        :href="releases[a.key].url"
                        class="mt-4 inline-flex items-center justify-center gap-2 rounded-control bg-primary px-4 py-2.5 font-medium text-primary-fg hover:opacity-90"
                        download
                    >
                        <UiIcon name="download" :size="18" />{{ t('Download') }} <span class="text-xs opacity-80">{{ a.file }}</span>
                    </a>
                    <p v-else class="mt-4 rounded-control bg-surface-2 px-4 py-2.5 text-center text-sm text-muted">{{ t('Not published yet') }}</p>
                </div>
            </div>

            <section v-if="delivery.length" class="mt-10" data-test="delivery-apps">
                <h2 class="text-xl font-semibold">{{ t('Delivery apps') }}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div v-for="a in delivery" :key="a.key" class="flex flex-col rounded-card border border-line bg-surface p-5 shadow-card">
                        <div class="flex items-center gap-3">
                            <span class="flex h-11 w-11 items-center justify-center rounded-card bg-primary/10 text-primary"><UiIcon :name="a.icon" :size="22" /></span>
                            <p class="text-lg font-semibold">{{ t(a.title) }}</p>
                        </div>
                        <p class="mt-3 flex-1 text-sm text-muted">{{ t(a.text) }}</p>
                        <a v-if="web[a.key]" :href="web[a.key]" class="mt-4 inline-flex items-center justify-center gap-2 rounded-control border border-line px-4 py-2.5 font-medium hover:bg-surface-2" :data-test="'web-' + a.key">
                            <UiIcon name="globe" :size="18" />{{ t('Open in the browser') }}
                        </a>
                        <div class="mt-3 flex gap-2">
                            <a
                                v-for="f in [{ os: 'android', label: 'Android' }, { os: 'ios', label: 'iPhone' }].filter((o) => releases[a.key + '_' + o.os])"
                                :key="f.os"
                                :href="releases[a.key + '_' + f.os].url"
                                class="inline-flex flex-1 items-center justify-center gap-2 rounded-control bg-primary px-4 py-2.5 font-medium text-primary-fg hover:opacity-90"
                                download
                            >
                                <UiIcon name="download" :size="18" />{{ f.label }} <span class="num text-xs opacity-80" dir="ltr">{{ size(releases[a.key + '_' + f.os].size) }}</span>
                            </a>
                        </div>
                    </div>
                </div>
            </section>

            <p v-if="web.delivery" class="mt-3 text-sm text-muted">{{ t('On iPhone: open it in Safari, tap Share, then “Add to Home Screen”. It then opens like any app.') }}</p>

            <section class="mt-10 rounded-card border border-line bg-surface p-6">
                <h2 class="text-xl font-semibold">{{ t('After installing') }}</h2>
                <ol class="mt-3 list-decimal space-y-2 ps-5 text-muted">
                    <li>{{ t('Open the app and type the server address:') }} <span class="num rounded bg-surface-2 px-1.5 font-medium text-fg" dir="ltr">{{ server }}</span> {{ t('or, with the offline edition,') }} <span class="num rounded bg-surface-2 px-1.5 font-medium text-fg" dir="ltr">pos.lan</span></li>
                    <li>{{ t('Sign in with your account. The app shows the screens your role may open.') }}</li>
                    <li>{{ t('On the cashier computer, pin the cashier so it opens by itself every time.') }}</li>
                </ol>
            </section>
        </main>
    </div>
</template>
