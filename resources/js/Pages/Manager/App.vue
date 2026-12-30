<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { UiButton, UiIcon, UiInput, UiModal, UiStatCard, UiToaster } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/**
 * The owner's phone: how today is going against yesterday, open drawers, deliveries,
 * stock to order and bills due. Modules fill it through the 'manager.sections' hook.
 */
const props = defineProps({ initial: Object });
const { t } = useTrans();
const { money, major } = useMoney();
const page = usePage();
const data = ref(props.initial);
const loading = ref(false);
const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));

async function refresh() {
    loading.value = true;
    try {
        data.value = (await axios.get(route('manager.data'))).data;
    } catch {
        toast('error', t('No connection: try again.'));
    } finally {
        loading.value = false;
    }
}
let timer;
const onVisible = () => document.visibilityState === 'visible' && refresh();
onMounted(() => {
    timer = setInterval(refresh, 60000);
    document.addEventListener('visibilitychange', onVisible);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', onVisible);
});

const updated = computed(() => new Date(data.value.at).toLocaleTimeString(document.documentElement.lang || undefined, { timeStyle: 'short' }));
const change = (item) => {
    if (!item.previous) return null;
    return Math.round(((item.value - item.previous) * 100) / Math.abs(item.previous));
};
const fmt = (value, isMoney) => (isMoney ? money(value) : Number(value).toLocaleString('en'));
const peak = (hours) => Math.max(1, ...hours.map((h) => h.total));

// Closing a drawer from afar: the manager types the cash the cashier counted (or the expected amount).
const closing = ref(null);
const counted = ref('');
const reason = ref('');
const busy = ref(false);
const error = ref('');
function startClose(row) {
    closing.value = row;
    counted.value = major(row.action.expected);
    reason.value = '';
    error.value = '';
}
async function close() {
    busy.value = true;
    error.value = '';
    try {
        await axios.post(route('pos.sessions.close', closing.value.action.session_id), { counted_cash: counted.value, reason: reason.value || t('Closed from the manager app'), force: true });
        closing.value = null;
        toast('success', t('Register closed.'));
        refresh();
    } catch (e) {
        error.value = Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? e.response?.data?.message ?? t('No connection: try again.');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Head :title="t('Manager app')">
        <link rel="manifest" href="/manager.webmanifest" />
        <meta name="theme-color" content="#2340d9" />
    </Head>
    <div class="mx-auto min-h-screen max-w-3xl bg-bg pb-10 text-ink">
        <header class="on-wall sticky top-0 z-20 flex items-center gap-2 rounded-b-[1.5rem] bg-wall px-3 py-3">
            <Link :href="route('dashboard')" class="rounded-control p-2 hover:bg-ink/5" :aria-label="t('Back')"><UiIcon name="arrow-left" class="rtl:rotate-180" /></Link>
            <div class="min-w-0 flex-1">
                <div class="truncate font-semibold">{{ page.props.app?.name ?? t('Manager app') }}</div>
                <div class="text-xs text-muted">{{ t('Updated :time', { time: updated }) }}</div>
            </div>
            <UiButton variant="ghost" icon="refresh-cw" :loading="loading" :aria-label="t('Refresh')" @click="refresh" />
        </header>

        <main class="space-y-4 p-3">
            <section v-for="s in data.sections" :key="s.key" class="rounded-card border border-line bg-surface p-4 shadow-card">
                <div class="mb-3 flex items-baseline justify-between gap-2">
                    <h2 class="font-semibold">{{ s.title }}</h2>
                    <span v-if="s.hint" class="text-xs text-muted">{{ s.hint }}</span>
                </div>

                <div v-if="s.kind === 'compare'" class="grid grid-cols-2 gap-3">
                    <div v-for="item in s.items" :key="item.label" class="rounded-control bg-surface-2 p-3">
                        <p class="text-xs text-muted">{{ item.label }}</p>
                        <p class="num mt-1 text-lg font-semibold">{{ fmt(item.value, item.money) }}</p>
                        <p class="num mt-0.5 flex items-center gap-1 text-xs" :class="change(item) === null ? 'text-muted' : change(item) >= 0 ? 'text-success' : 'text-danger'">
                            <template v-if="change(item) !== null">{{ change(item) >= 0 ? '▲' : '▼' }} {{ Math.abs(change(item)) }}%</template>
                            <span class="text-muted">{{ t('Yesterday') }} {{ fmt(item.previous, item.money) }}</span>
                        </p>
                    </div>
                </div>

                <div v-else-if="s.kind === 'hours'" class="flex h-32 items-end gap-0.5" dir="ltr" role="img" :aria-label="s.title">
                    <div v-for="h in s.hours" :key="h.hour" class="group relative flex h-full flex-1 flex-col justify-end">
                        <div class="rounded-t bg-primary/80 transition group-hover:bg-primary" :style="{ height: `${Math.max(2, (h.total / peak(s.hours)) * 100)}%` }" />
                        <span class="num mt-1 text-center text-[10px] text-muted">{{ h.hour % 3 === 0 ? h.hour : '' }}</span>
                        <span class="num pointer-events-none absolute bottom-full start-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded bg-ink px-2 py-1 text-xs text-surface group-hover:block">{{ h.hour }}:00 · {{ money(h.total) }}</span>
                    </div>
                </div>

                <template v-else>
                    <p v-if="!s.rows.length" class="py-2 text-sm text-muted">{{ s.empty }}</p>
                    <ul v-else class="divide-y divide-line">
                        <li v-for="(row, i) in s.rows" :key="i" class="flex items-center gap-3 py-2.5">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">{{ row.label }}</p>
                                <p v-if="row.hint" class="truncate text-xs text-muted">{{ row.hint }}</p>
                            </div>
                            <span v-if="row.value !== null" class="num text-sm font-semibold" :class="{ 'text-danger': row.tone === 'danger', 'text-warning': row.tone === 'warning' }">{{ fmt(row.value, row.money) }}</span>
                            <UiButton v-if="row.action?.kind === 'close_session'" size="sm" variant="secondary" @click="startClose(row)">{{ row.action.label }}</UiButton>
                        </li>
                    </ul>
                </template>
            </section>

            <div v-if="data.cards.length" class="grid grid-cols-2 gap-3">
                <UiStatCard v-for="c in data.cards" :key="c.key" :label="c.label" :value="c.value" :hint="c.hint" :icon="c.icon" :tone="c.tone" />
            </div>
        </main>

        <UiModal :model-value="!!closing" :title="closing ? t('Close :name', { name: closing.label }) : ''" size="sm" @update:model-value="closing = null">
            <div v-if="closing" class="space-y-4">
                <p class="text-sm text-muted">{{ t('Expected in the drawer') }} <span class="num font-semibold text-ink">{{ money(closing.action.expected) }}</span></p>
                <UiInput v-model="counted" inputmode="decimal" dir="ltr" :label="t('Cash counted')" />
                <UiInput v-model="reason" :label="t('Note')" :placeholder="t('Closed from the manager app')" />
                <p v-if="error" class="text-sm text-danger">{{ error }}</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="closing = null">{{ t('Back') }}</UiButton>
                <UiButton icon="lock" :loading="busy" @click="close">{{ t('Close register') }}</UiButton>
            </template>
        </UiModal>
        <UiToaster />
    </div>
</template>
