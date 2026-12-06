<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { UiIcon, UiToaster } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useTheme } from '@/Composables/useTheme';
import { useCan } from '@/Composables/useCan';

defineProps({ title: String });

const page = usePage();
const { t } = useTrans();
const { toggle } = useTheme();
const { can } = useCan();
const sidebarOpen = ref(false);
const collapsed = ref(localStorage.getItem('sidebar') === 'collapsed');

const groups = computed(() => {
    const out = {};
    for (const item of page.props.menu ?? []) (out[item.group] ??= []).push(item);
    return out;
});
const groupLabels = { main: '', sales: 'Sales', catalog: 'Catalog', inventory: 'Inventory', customers: 'Customers', restaurant: 'Restaurant', reports: 'Reports', system: 'System' };

const isActive = (item) => route().current(item.route) || route().current(item.route.replace(/\.index$/, '.*'));
const user = computed(() => page.props.auth.user);
const langOpen = ref(false);
const subWarning = computed(() => {
    const s = page.props.subscription;
    if (!s) return null;
    if (s.state === 'expired') return t('The subscription has ended. Renew it to keep selling.');
    if (s.state === 'grace') return t('The subscription ended. Selling stops in :n days: renew now.', { n: Math.max(0, s.days_left + s.grace) });
    if (s.state === 'trial') return t('Free trial: :n days left.', { n: s.days_left });
    if (s.days_left <= 7) return t('The subscription ends in :n days.', { n: s.days_left });
    return null;
});

function toggleCollapse() {
    collapsed.value = !collapsed.value;
    localStorage.setItem('sidebar', collapsed.value ? 'collapsed' : 'open');
}
const switchLocale = (locale) => {
    langOpen.value = false;
    router.post(route('locale.update'), { locale }, { preserveScroll: true });
};
</script>

<template>
    <div class="min-h-screen bg-bg">
        <!-- Sidebar -->
        <div v-if="sidebarOpen" class="fixed inset-0 z-30 bg-black/40 lg:hidden" @click="sidebarOpen = false" />
        <aside
            class="fixed inset-y-0 start-0 z-40 flex flex-col border-e border-line bg-surface transition-all"
            :class="[collapsed ? 'lg:w-[4.5rem]' : 'lg:w-64', sidebarOpen ? 'w-64 translate-x-0' : 'w-64 max-lg:ltr:-translate-x-full max-lg:rtl:translate-x-full']"
        >
            <div class="flex h-16 items-center gap-3 px-4">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-control bg-primary text-primary-fg"><UiIcon name="store" /></span>
                <span v-if="!collapsed" class="truncate font-semibold">{{ page.props.app.name }}</span>
            </div>
            <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-2">
                <div v-for="(items, group) in groups" :key="group">
                    <p v-if="groupLabels[group] && !collapsed" class="mb-1 px-3 text-xs font-medium uppercase tracking-wide text-muted">{{ t(groupLabels[group]) }}</p>
                    <Link
                        v-for="item in items"
                        :key="item.key"
                        :href="item.href"
                        :title="collapsed ? item.label : null"
                        class="flex items-center gap-3 rounded-control px-3 py-2 text-sm font-medium transition"
                        :class="isActive(item) ? 'bg-primary/10 text-primary' : 'text-ink/80 hover:bg-ink/5 hover:text-ink'"
                    >
                        <UiIcon :name="item.icon" />
                        <span v-if="!collapsed" class="truncate">{{ item.label }}</span>
                    </Link>
                </div>
            </nav>
            <button type="button" class="hidden items-center gap-3 border-t border-line px-6 py-3 text-sm text-muted hover:text-ink lg:flex" @click="toggleCollapse">
                <UiIcon :name="collapsed ? 'panel-left-open' : 'panel-left-close'" class="rtl:-scale-x-100" />
                <span v-if="!collapsed">{{ t('Collapse') }}</span>
            </button>
        </aside>

        <!-- Main -->
        <div class="transition-all" :class="collapsed ? 'lg:ps-[4.5rem]' : 'lg:ps-64'">
            <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-line bg-surface/80 px-4 backdrop-blur sm:px-6">
                <button type="button" class="rounded-control p-2 hover:bg-ink/5 lg:hidden" @click="sidebarOpen = true"><UiIcon name="menu" /></button>
                <h1 class="truncate text-base font-semibold">{{ title }}</h1>
                <div class="ms-auto flex items-center gap-1">
                    <Link v-if="can('pos.sell') && route().has('pos.index')" :href="route('pos.index')" class="me-2 hidden items-center gap-2 rounded-control bg-primary px-3 py-2 text-sm font-medium text-primary-fg sm:inline-flex">
                        <UiIcon name="monitor-smartphone" /> {{ t('Open POS') }}
                    </Link>
                    <div class="relative">
                        <button type="button" class="flex items-center gap-1.5 rounded-control px-2.5 py-2 text-sm font-medium hover:bg-ink/5" :title="t('Language')" data-test="language" @click="langOpen = !langOpen">
                            <UiIcon name="languages" :size="16" /> {{ page.props.app.locales[page.props.app.locale]?.name }}
                        </button>
                        <div v-if="langOpen" class="absolute end-0 top-11 z-30 w-40 rounded-card border border-line bg-surface p-1 shadow-pop">
                            <button
                                v-for="(l, code) in page.props.app.locales"
                                :key="code"
                                type="button"
                                class="flex w-full items-center justify-between rounded-control px-3 py-2 text-sm hover:bg-ink/5"
                                :class="code === page.props.app.locale ? 'font-semibold text-primary' : ''"
                                @click="switchLocale(code)"
                            >{{ l.name }}<UiIcon v-if="code === page.props.app.locale" name="check" :size="14" /></button>
                        </div>
                    </div>
                    <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('Theme')" @click="toggle"><UiIcon name="sun-moon" /></button>
                    <Link :href="route('profile.edit')" class="flex items-center gap-2 rounded-control p-1.5 hover:bg-ink/5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-primary/15 text-sm font-semibold text-primary">{{ user?.name?.charAt(0) }}</span>
                        <span class="hidden text-sm sm:block">{{ user?.name }}</span>
                    </Link>
                    <Link :href="route('logout')" method="post" as="button" class="rounded-control p-2 text-muted hover:bg-ink/5 hover:text-danger" :title="t('Log out')"><UiIcon name="log-out" class="rtl:-scale-x-100" /></Link>
                </div>
            </header>
            <!-- Subscription warning: trial, last week, ended -->
            <Link
                v-if="subWarning"
                :href="route('subscription')"
                class="flex items-center justify-center gap-2 px-4 py-2 text-sm font-medium"
                :class="['grace', 'expired'].includes(page.props.subscription.state) ? 'bg-danger text-white' : 'bg-warning/15 text-warning'"
                data-test="subscription-banner"
            >
                <UiIcon name="key-round" :size="16" />{{ subWarning }}
            </Link>
            <main class="mx-auto max-w-7xl p-4 sm:p-6 lg:p-8"><slot /></main>
        </div>
        <UiToaster />
    </div>
</template>
