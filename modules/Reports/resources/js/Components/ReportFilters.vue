<script setup>
import { reactive, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiInput, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

/** Period presets, dates and register; reloads the page (keeps any extra filters). */
const props = defineProps({ filters: Object, registers: Array, routeName: String, extra: { type: Object, default: () => ({}) } });
const { t } = useTrans();
const state = reactive({ from: props.filters.from, to: props.filters.to, config: props.filters.config ?? null });

const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const presets = [
    { key: 'today', label: 'Today', range: () => { const d = new Date(); return [d, d]; } },
    { key: 'yesterday', label: 'Yesterday', range: () => { const d = new Date(); d.setDate(d.getDate() - 1); return [d, d]; } },
    { key: '7', label: 'Last 7 days', range: () => { const d = new Date(); const f = new Date(); f.setDate(f.getDate() - 6); return [f, d]; } },
    { key: '30', label: 'Last 30 days', range: () => { const d = new Date(); const f = new Date(); f.setDate(f.getDate() - 29); return [f, d]; } },
    { key: 'month', label: 'This month', range: () => { const d = new Date(); return [new Date(d.getFullYear(), d.getMonth(), 1), d]; } },
];
const isPreset = (p) => { const [f, to] = p.range(); return iso(f) === state.from && iso(to) === state.to; };
const pick = (p) => { const [f, to] = p.range(); state.from = iso(f); state.to = iso(to); };

let timer;
watch(
    () => [state.from, state.to, state.config, JSON.stringify(props.extra)],
    () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (!state.from || !state.to) return;
            router.get(route(props.routeName), { from: state.from, to: state.to, config: state.config || undefined, ...props.extra }, { preserveState: true, preserveScroll: true, replace: true });
        }, 250);
    },
);
defineExpose({ query: () => ({ from: state.from, to: state.to, config: state.config || undefined, ...props.extra }) });
</script>

<template>
    <div class="flex flex-wrap items-end gap-3">
        <div class="flex flex-wrap gap-1 rounded-control border border-line bg-surface p-1" role="group" :aria-label="t('Period')">
            <button
                v-for="p in presets"
                :key="p.key"
                type="button"
                class="rounded-[calc(var(--radius-control)-2px)] px-3 py-1.5 text-sm font-medium transition"
                :class="isPreset(p) ? 'bg-primary text-primary-fg' : 'text-muted hover:bg-surface-2 hover:text-ink'"
                @click="pick(p)"
            >{{ t(p.label) }}</button>
        </div>
        <UiInput v-model="state.from" type="date" :label="t('From')" class="w-40" />
        <UiInput v-model="state.to" type="date" :label="t('To')" class="w-40" />
        <UiSelect v-if="registers.length > 1" v-model="state.config" :options="registers" :placeholder="t('All registers')" :label="t('Register')" class="w-48" />
        <slot />
    </div>
</template>
