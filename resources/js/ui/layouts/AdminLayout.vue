<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { UiArt, UiIcon, UiMark, UiScreenSearch, UiSpaceTile, UiToaster } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useTheme } from '@/Composables/useTheme';
import { useCan } from '@/Composables/useCan';
import { useMenu } from '@/Composables/useMenu';

/**
 * The back office frame. Desktop: a coloured rail with the spaces, beside it the screens of the space we are in.
 * Phone: a coloured header, and a bar at the bottom with the cashier raised in the middle.
 */
defineProps({ title: String });

const page = usePage();
const { t } = useTrans();
const { toggle } = useTheme();
const { can } = useCan();
const { menu, spaces, active, space, remember } = useMenu();

const collapsed = ref(localStorage.getItem('sidebar') === 'collapsed');
const panel = computed(() => (space.value && space.value.items.length > 1 ? space.value : null));
const panelOpen = computed(() => !!panel.value && !collapsed.value);
const user = computed(() => page.props.auth.user);
const accountOpen = ref(false);
const searchOpen = ref(false);
const sheet = ref(null); // phone: null | 'all' | a space's key
const sheetSpace = computed(() => spaces.value.find((s) => s.key === sheet.value) ?? null);
const canSell = computed(() => can('pos.sell') && route().has('pos.index'));
const tab = (key) => menu.value.find((i) => i.key === key);
// The bar's two shortcuts: orders, then the first of these this user may open.
const tabs = computed(() => [tab('orders'), tab('products') ?? tab('stock') ?? tab('restaurant.waiter')].filter(Boolean));

const subWarning = computed(() => {
    const s = page.props.subscription;
    if (!s) return null;
    if (s.state === 'free') return null;
    if (s.state === 'expired') return t('The subscription has ended. Renew it to keep selling.');
    if (s.state === 'grace' && s.free) return t('The subscription ended. In :n days this copy moves to the free plan: renew to keep every page.', { n: Math.max(0, s.days_left + s.grace) });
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
    accountOpen.value = false;
    router.post(route('locale.update'), { locale }, { preserveScroll: true });
};
function onKeydown(e) {
    if ((e.ctrlKey || e.metaKey) && e.code === 'KeyK') {
        e.preventDefault();
        searchOpen.value = true;
    } else if (e.key === 'Escape') {
        accountOpen.value = false;
        sheet.value = null;
    }
}
onMounted(() => {
    window.addEventListener('keydown', onKeydown);
    remember();
});
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <div class="min-h-screen bg-bg">
        <!-- Rail: the spaces -->
        <aside class="on-wall fixed inset-y-0 start-0 z-40 hidden w-[5.5rem] flex-col bg-wall lg:flex" data-test="rail">
            <Link :href="route('dashboard')" class="flex h-16 shrink-0 items-center justify-center" :title="page.props.app.name"><UiMark :size="38" /></Link>
            <nav class="flex flex-1 flex-col gap-1 overflow-y-auto px-2 pb-3 [scrollbar-width:none]" :aria-label="t('All sections')">
                <Link
                    v-for="s in spaces"
                    :key="s.key"
                    :href="s.items[0].href"
                    class="flex flex-col items-center gap-1 rounded-control px-1 py-2 text-xs transition"
                    :class="space?.key === s.key ? 'bg-surface-2 font-bold text-wall-fg' : 'font-medium text-muted hover:bg-surface-2/60 hover:text-wall-fg'"
                    :aria-current="space?.key === s.key ? 'true' : null"
                    :data-test="`space-${s.key}`"
                >
                    <UiArt :name="s.art" :size="26" :soft="space?.key === s.key ? 'rgb(var(--color-spark))' : 'rgb(var(--color-spark) / .45)'" />
                    <span class="w-full truncate text-center">{{ s.label }}</span>
                </Link>
            </nav>
        </aside>

        <!-- The screens of this space -->
        <aside v-if="panelOpen" class="fixed inset-y-0 start-[5.5rem] z-30 hidden w-60 flex-col border-e border-line bg-surface lg:flex" data-test="panel">
            <div class="flex h-16 shrink-0 items-center justify-between ps-6 pe-3">
                <p class="truncate text-lg font-bold">{{ panel.label }}</p>
                <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5 hover:text-ink" :title="t('Collapse')" @click="toggleCollapse"><UiIcon name="panel-left-close" class="rtl:-scale-x-100" /></button>
            </div>
            <nav class="flex-1 space-y-5 overflow-y-auto px-3 pb-6">
                <div v-for="section in panel.sections" :key="section.label">
                    <p v-if="section.label" class="mb-1 px-3 text-xs font-semibold text-muted">{{ section.label }}</p>
                    <Link
                        v-for="item in section.items"
                        :key="item.key"
                        :href="item.href"
                        class="flex items-center gap-3 rounded-control px-3 py-2.5 text-sm transition"
                        :class="active?.key === item.key ? 'bg-primary/10 font-bold text-primary' : 'font-medium text-ink/80 hover:bg-ink/5 hover:text-ink'"
                        :aria-current="active?.key === item.key ? 'page' : null"
                    >
                        <UiIcon :name="item.icon" /><span class="truncate">{{ item.label }}</span>
                    </Link>
                </div>
            </nav>
        </aside>

        <!-- Main -->
        <div :class="panelOpen ? 'lg:ps-[20.5rem]' : 'lg:ps-[5.5rem]'">
            <!-- Phone header: the wall with its curved foot -->
            <header class="on-wall sticky top-0 z-20 bg-wall lg:hidden">
                <div class="relative z-10 flex h-14 items-center gap-2 px-3">
                    <Link :href="route('dashboard')" class="shrink-0 p-1" :aria-label="t('Dashboard')"><UiMark :size="32" /></Link>
                    <div class="min-w-0 flex-1 leading-tight">
                        <p class="truncate text-sm font-bold">{{ page.props.app.name }}</p>
                        <p v-if="space && space.key !== 'main'" class="truncate text-xs text-muted">{{ space.label }}</p>
                    </div>
                    <button type="button" class="flex h-10 w-10 items-center justify-center rounded-full bg-surface-2" :aria-label="t('Find a screen')" @click="searchOpen = true"><UiIcon name="search" /></button>
                    <button type="button" class="flex h-10 w-10 items-center justify-center rounded-full bg-surface-2 text-sm font-bold" :aria-label="t('My account')" @click="accountOpen = !accountOpen">{{ user?.name?.charAt(0) }}</button>
                </div>
                <div class="absolute inset-x-0 top-full -mt-px h-3 bg-wall [border-radius:0_0_50%_50%/0_0_100%_100%]" />
            </header>

            <!-- Desktop header -->
            <header class="sticky top-0 z-20 hidden h-16 items-center gap-3 border-b border-line bg-surface/85 px-6 backdrop-blur lg:flex">
                <button v-if="panel && collapsed" type="button" class="-ms-2 rounded-control p-2 text-muted hover:bg-ink/5 hover:text-ink" :title="t('Show the list')" @click="toggleCollapse"><UiIcon name="panel-left-open" class="rtl:-scale-x-100" /></button>
                <p class="flex min-w-0 items-center gap-1.5 text-sm">
                    <template v-if="space && space.key !== 'main' && space.label !== title">
                        <span class="shrink-0 text-muted">{{ space.label }}</span>
                        <UiIcon name="chevron-right" :size="14" class="text-muted rtl:rotate-180" />
                    </template>
                    <span class="truncate font-semibold">{{ title }}</span>
                </p>
                <button type="button" class="ms-auto flex h-10 w-64 items-center gap-2 rounded-control bg-surface-2 px-3 text-sm text-muted transition hover:bg-ink/10" data-test="open-search" @click="searchOpen = true">
                    <UiIcon name="search" :size="16" /> {{ t('Find a screen') }}
                    <kbd class="num ms-auto rounded-md border border-line bg-surface px-1.5 text-[11px]" dir="ltr">Ctrl K</kbd>
                </button>
                <Link v-if="canSell" :href="route('pos.index')" class="inline-flex h-10 shrink-0 items-center gap-2 rounded-control bg-gold px-4 text-sm font-bold text-gold-fg transition hover:bg-gold/90 active:scale-[0.98]">
                    <UiArt name="register" :size="20" soft="rgb(255 255 255 / .6)" /> {{ t('Open POS') }}
                </Link>
                <button type="button" class="flex shrink-0 items-center gap-2 rounded-control p-1.5 hover:bg-ink/5" :aria-expanded="accountOpen" data-test="account" @click="accountOpen = !accountOpen">
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-primary/15 text-sm font-bold text-primary">{{ user?.name?.charAt(0) }}</span>
                    <span class="hidden max-w-32 truncate text-sm font-medium xl:block">{{ user?.name }}</span>
                </button>
            </header>

            <!-- Account: language, theme, sign out -->
            <template v-if="accountOpen">
                <div class="fixed inset-0 z-40" @click="accountOpen = false" />
                <div class="fixed end-3 top-16 z-50 w-64 animate-rise rounded-card border border-line bg-surface p-2 shadow-pop lg:end-5" data-test="account-menu">
                    <div class="px-3 py-2">
                        <p class="truncate font-bold">{{ user?.name }}</p>
                        <p class="truncate text-xs text-muted" dir="ltr">{{ user?.email }}</p>
                    </div>
                    <div class="my-1 grid grid-cols-3 gap-1 rounded-control bg-surface-2 p-1" data-test="language" role="group" :aria-label="t('Language')">
                        <button
                            v-for="(l, code) in page.props.app.locales"
                            :key="code"
                            type="button"
                            class="rounded-[0.6rem] px-1 py-2 text-xs font-semibold"
                            :class="code === page.props.app.locale ? 'bg-surface text-primary shadow-card' : 'text-muted hover:text-ink'"
                            :aria-pressed="code === page.props.app.locale"
                            @click="switchLocale(code)"
                        >{{ l.name }}</button>
                    </div>
                    <button type="button" class="flex w-full items-center gap-3 rounded-control px-3 py-2.5 text-sm font-medium hover:bg-ink/5" @click="toggle"><UiIcon name="sun-moon" /> {{ t('Theme') }}</button>
                    <Link :href="route('profile.edit')" class="flex items-center gap-3 rounded-control px-3 py-2.5 text-sm font-medium hover:bg-ink/5"><UiIcon name="user-round" /> {{ t('My account') }}</Link>
                    <Link :href="route('logout')" method="post" as="button" class="flex w-full items-center gap-3 rounded-control px-3 py-2.5 text-sm font-medium text-danger hover:bg-danger/10"><UiIcon name="log-out" class="rtl:-scale-x-100" /> {{ t('Log out') }}</Link>
                </div>
            </template>

            <!-- Subscription warning: trial, last week, ended -->
            <Link
                v-if="subWarning"
                :href="route('subscription')"
                class="flex items-center justify-center gap-2 px-4 pb-2 pt-4 text-sm font-medium lg:pt-2"
                :class="['grace', 'expired'].includes(page.props.subscription.state) ? 'bg-danger text-white' : 'bg-warning/15 text-warning'"
                data-test="subscription-banner"
            >
                <UiIcon name="key-round" :size="16" />{{ subWarning }}
            </Link>
            <main class="mx-auto max-w-7xl p-4 pb-32 pt-7 sm:px-6 lg:p-8"><slot /></main>
        </div>

        <!-- Phone bar -->
        <nav class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] lg:hidden" data-test="bottom-bar">
            <div class="mx-auto flex h-16 max-w-lg items-stretch">
                <Link :href="route('dashboard')" class="flex flex-1 flex-col items-center justify-center gap-1 text-[11px] font-semibold" :class="space?.key === 'main' ? 'text-primary' : 'text-muted'">
                    <UiArt name="house" :size="24" :soft="space?.key === 'main' ? undefined : 'transparent'" />{{ t('Main page') }}
                </Link>
                <Link v-if="tabs[0]" :href="tabs[0].href" class="flex min-w-0 flex-1 flex-col items-center justify-center gap-1 text-[11px] font-semibold" :class="active?.key === tabs[0].key ? 'text-primary' : 'text-muted'">
                    <UiIcon :name="tabs[0].icon" :size="22" /><span class="max-w-full truncate">{{ tabs[0].label }}</span>
                </Link>
                <Link v-if="canSell" :href="route('pos.index')" class="relative flex flex-1 flex-col items-center justify-end pb-2 text-[11px] font-bold text-ink">
                    <span class="absolute -top-4 flex h-14 w-14 items-center justify-center rounded-[1.1rem] border-4 border-surface bg-gold text-gold-fg shadow-card"><UiArt name="register" :size="28" soft="rgb(255 255 255 / .6)" /></span>
                    {{ t('Cashier') }}
                </Link>
                <Link v-if="tabs[1]" :href="tabs[1].href" class="flex min-w-0 flex-1 flex-col items-center justify-center gap-1 text-[11px] font-semibold" :class="active?.key === tabs[1].key ? 'text-primary' : 'text-muted'">
                    <UiIcon :name="tabs[1].icon" :size="22" /><span class="max-w-full truncate">{{ tabs[1].label }}</span>
                </Link>
                <button type="button" class="flex flex-1 flex-col items-center justify-center gap-1 text-[11px] font-semibold" :class="sheet ? 'text-primary' : 'text-muted'" data-test="all-sections" @click="sheet = sheet ? null : 'all'">
                    <UiIcon name="layout-grid" :size="22" />{{ t('Sections') }}
                </button>
            </div>
        </nav>

        <!-- Phone: every space, then its screens -->
        <Transition enter-from-class="translate-y-full" leave-to-class="translate-y-full" enter-active-class="transition duration-200 ease-out" leave-active-class="transition duration-150 ease-in">
            <div v-if="sheet" role="dialog" aria-modal="true" :aria-label="t('All sections')" class="fixed inset-0 z-40 flex flex-col bg-bg lg:hidden" data-test="sections-sheet">
                <div class="flex h-14 shrink-0 items-center gap-2 px-3">
                    <button v-if="sheetSpace" type="button" class="rounded-control p-2 hover:bg-ink/5" :aria-label="t('Back')" @click="sheet = 'all'"><UiIcon name="arrow-left" :size="20" class="rtl:rotate-180" /></button>
                    <p class="flex-1 px-1 text-lg font-bold">{{ sheetSpace?.label ?? t('All sections') }}</p>
                    <button type="button" class="rounded-control p-2 hover:bg-ink/5" :aria-label="t('Close')" @click="sheet = null"><UiIcon name="x" :size="20" /></button>
                </div>
                <div v-if="!sheetSpace" class="grid auto-rows-min grid-cols-3 gap-3 overflow-y-auto p-4 pt-1">
                    <template v-for="(s, i) in spaces.filter((x) => x.key !== 'main')" :key="s.key">
                        <button type="button" class="animate-rise" :style="{ animationDelay: `${i * 25}ms` }" @click="s.items.length === 1 ? router.visit(s.items[0].href) : (sheet = s.key)">
                            <UiSpaceTile :label="s.label" :art="s.art" :hue="s.hue" />
                        </button>
                    </template>
                </div>
                <div v-else class="space-y-5 overflow-y-auto p-4 pt-1">
                    <div v-for="section in sheetSpace.sections" :key="section.label">
                        <p v-if="section.label" class="mb-2 px-1 text-sm font-semibold text-muted">{{ section.label }}</p>
                        <div class="divide-y divide-line rounded-card border border-line bg-surface">
                            <Link v-for="item in section.items" :key="item.key" :href="item.href" class="flex min-h-14 items-center gap-3 px-4 font-medium" :class="{ 'text-primary': active?.key === item.key }" @click="sheet = null">
                                <UiIcon :name="item.icon" :size="20" class="text-primary" />{{ item.label }}
                                <UiIcon name="chevron-right" :size="16" class="ms-auto text-muted rtl:rotate-180" />
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>

        <UiScreenSearch v-model="searchOpen" />
        <UiToaster />
    </div>
</template>
