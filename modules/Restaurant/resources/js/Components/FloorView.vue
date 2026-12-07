<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { UiIcon, UiTour } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { tourSeen } from '@/ui/components/tour';
import FloorPlan from './FloorPlan.vue';

/**
 * The floor as a flat plan or in 3D, with a switch between the two (kept per
 * device) and a guided tour of the 3D view the first time it opens.
 */
const Floor3D = defineAsyncComponent(() => import('./Floor3D.vue'));

const props = defineProps({
    tables: Array,
    markers: { type: Array, default: () => [] },
    tickets: { type: Object, default: () => ({}) },
    now: Number,
    compact: Boolean,
});
const emit = defineEmits(['tap']);
const { t } = useTrans();

const KEY = 'restaurant.floorView';
const mode = ref(localStorage.getItem(KEY) === '3d' ? '3d' : '2d');
const unsupported = ref(false);
const touring = ref(false);
watch(mode, (m) => {
    localStorage.setItem(KEY, m);
    if (m === '3d' && !tourSeen('floor3d')) setTimeout(() => (touring.value = true), 900);
}, { immediate: true });

function noWebgl() {
    unsupported.value = true;
    mode.value = '2d';
}

const steps = computed(() => [
    { target: '[data-tour=floor-3d]', beacon: 'center', icon: 'rotate-3d', title: t('Your hall in 3D'), body: t('Drag to turn the hall, pinch or scroll to zoom, and drag with two fingers to move.') },
    { target: '[data-tour=floor-pin]', icon: 'map-pin', title: t('A marker on every table'), body: t('It shows the table, its bill and how many minutes it has been open. Tap the table or its marker to open the bill.') },
    { target: '[data-tour=floor-legend]', icon: 'circle-check', title: t('Colours tell the state'), body: t('Green and glowing: the food is ready. Orange: items not sent to the kitchen yet. Brand colour: the table is taken.') },
    { target: '[data-tour=floor-tools]', icon: 'locate-fixed', title: t('View tools'), body: t('Zoom, go back to the full hall, look from above, or let the view turn slowly on a spare screen.') },
    { target: '[data-tour=floor-switch]', icon: 'layers', title: t('2D or 3D'), body: t('Switch to the flat plan at any time. Each device remembers its choice.') },
]);
</script>

<template>
    <div class="flex h-full min-h-0 flex-col gap-2">
        <div class="flex items-center gap-2">
            <div class="inline-flex rounded-control bg-surface-2 p-1" data-tour="floor-switch" role="tablist">
                <button
                    v-for="[value, label, icon] in [['2d', t('Flat plan'), 'layout-grid'], ['3d', t('3D'), 'box']]"
                    :key="value"
                    type="button"
                    role="tab"
                    :aria-selected="mode === value"
                    class="flex items-center gap-1.5 rounded-control px-3 py-1.5 text-sm font-medium"
                    :class="mode === value ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink'"
                    :disabled="value === '3d' && unsupported"
                    @click="mode = value"
                ><UiIcon :name="icon" :size="15" />{{ label }}</button>
            </div>
            <button v-if="mode === '3d'" type="button" class="flex items-center gap-1 rounded-control px-2 py-1.5 text-xs font-medium text-muted hover:bg-ink/5 hover:text-ink" @click="touring = true">
                <UiIcon name="circle-help" :size="15" />{{ t('How it works') }}
            </button>
            <span v-if="unsupported" class="text-xs text-muted">{{ t('This device cannot show 3D.') }}</span>
        </div>

        <FloorPlan v-if="mode === '2d'" :tables="tables" :tickets="tickets" :now="now" :compact="compact" @tap="emit('tap', $event)" />
        <div v-else class="relative min-h-[22rem] flex-1" style="aspect-ratio: 3 / 2">
            <Floor3D :tables="tables" :markers="markers" :tickets="tickets" :now="now" :compact="compact" @tap="emit('tap', $event)" @unsupported="noWebgl" />
        </div>
        <UiTour v-model="touring" storage-key="floor3d" :steps="steps" />
    </div>
</template>
