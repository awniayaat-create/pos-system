<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiArt, UiIcon, UiSpaceTile, UiStatCard } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useCan } from '@/Composables/useCan';
import { useMenu } from '@/Composables/useMenu';

/** The first page: today at a glance on the wall, then the spaces, then the figures the modules add. */
const props = defineProps({ cards: { type: Array, default: () => [] } });
const page = usePage();
const { t } = useTrans();
const { can } = useCan();
const { menu, spaces, recent } = useMenu();

const TODAY = ['sales_today', 'orders_today', 'average_order', 'refunds_today'];
const today = computed(() => TODAY.map((key) => props.cards.find((c) => c.key === key)).filter(Boolean));
const others = computed(() => props.cards.filter((c) => !TODAY.includes(c.key)));
const canSell = computed(() => can('pos.sell') && route().has('pos.index'));
const shortcuts = recent();
const manager = computed(() => menu.value.find((i) => i.key === 'manager-app'));
// ar-IQ writes the months as they are said in Iraq; digits stay as everywhere else in the system.
const date = new Date().toLocaleDateString({ ar: 'ar-IQ-u-nu-latn' }[page.props.app.locale] ?? page.props.app.locale, { weekday: 'long', day: 'numeric', month: 'long' });
</script>

<template>
    <Head :title="t('Dashboard')" />
    <AdminLayout :title="t('Dashboard')">
        <!-- Today -->
        <section class="on-wall relative overflow-hidden rounded-[1.75rem] bg-wall p-5 sm:p-7" data-test="hero">
            <div class="pointer-events-none absolute -end-16 -top-24 h-72 w-72 rounded-full bg-surface-2/50" />
            <div class="relative flex flex-wrap items-start justify-between gap-5">
                <div class="min-w-0">
                    <p class="text-sm text-muted">{{ date }}</p>
                    <h1 class="mt-1 truncate text-xl font-bold sm:text-2xl">{{ t('Welcome, :name', { name: page.props.auth.user.name }) }}</h1>
                    <template v-if="today.length">
                        <p class="mt-5 text-sm text-muted">{{ today[0].label }}</p>
                        <p class="num text-4xl font-bold sm:text-5xl">{{ today[0].value }}</p>
                        <p v-if="today[0].hint" class="num mt-1 text-sm font-semibold text-spark">{{ today[0].hint }}</p>
                    </template>
                    <p v-else class="mt-2 text-muted">{{ page.props.app.name }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link v-if="canSell" :href="route('pos.index')" class="inline-flex h-12 items-center gap-2 rounded-control bg-gold px-5 font-bold text-gold-fg transition hover:bg-gold/90 active:scale-[0.98]">
                        <UiArt name="register" :size="24" soft="rgb(255 255 255 / .6)" /> {{ t('Open POS') }}
                    </Link>
                    <Link v-if="manager" :href="manager.href" class="inline-flex h-12 items-center gap-2 rounded-control bg-surface-2 px-5 font-semibold transition hover:opacity-90"><UiIcon :name="manager.icon" /> {{ manager.label }}</Link>
                </div>
            </div>
            <dl v-if="today.length > 1" class="relative mt-6 grid grid-cols-3 gap-2 sm:gap-3">
                <div v-for="c in today.slice(1)" :key="c.key" class="rounded-control bg-surface-2/70 p-3 sm:px-4">
                    <dt class="text-xs text-muted sm:text-sm">{{ c.label }}</dt>
                    <dd class="num mt-1 text-sm font-bold sm:text-xl">{{ c.value }}</dd>
                </div>
            </dl>
        </section>

        <!-- Opened last on this device -->
        <nav v-if="shortcuts.length" class="-mx-4 mt-5 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:px-0" :aria-label="t('Opened last')">
            <Link v-for="item in shortcuts" :key="item.key" :href="item.href" class="inline-flex h-10 shrink-0 items-center gap-2 rounded-full border border-line bg-surface px-4 text-sm font-medium transition hover:border-primary hover:text-primary">
                <UiIcon :name="item.icon" :size="16" class="text-primary" />{{ item.label }}
            </Link>
        </nav>

        <!-- Spaces -->
        <h2 class="mb-3 mt-7 text-lg font-bold">{{ t('Sections') }}</h2>
        <div class="grid grid-cols-3 gap-3 sm:grid-cols-4 xl:grid-cols-5" data-test="spaces">
            <Link v-for="(s, i) in spaces.filter((x) => x.key !== 'main')" :key="s.key" :href="s.items[0].href" class="animate-rise" :style="{ animationDelay: `${i * 30}ms` }">
                <UiSpaceTile :label="s.label" :art="s.art" :hue="s.hue" :hint="s.items.slice(0, 3).map((x) => x.label).join('، ')" />
            </Link>
        </div>

        <template v-if="others.length">
            <h2 class="mb-3 mt-8 text-lg font-bold">{{ t('Shop status') }}</h2>
            <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                <UiStatCard v-for="c in others" :key="c.key" :label="c.label" :value="c.value" :hint="c.hint" :icon="c.icon" :tone="c.tone" />
            </div>
        </template>
    </AdminLayout>
</template>
