<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import { useTrans } from '@/Composables/useTrans';
import { markTourSeen, placeCard } from './tour';

/**
 * A guided tour: it dims the screen, lights up one part at a time with a
 * pulsing beacon, and explains it in a card (Back / Next / Skip, arrow keys,
 * Esc). Targets are CSS selectors or functions returning an element, so they
 * can point at moving things such as the markers of a 3D view. A finished or
 * skipped tour is remembered on the device under `storageKey`.
 *
 *   <UiTour v-model="open" storage-key="floor3d" :steps="[{ target: '[data-tour=view]', title, body, icon }]" />
 */
const open = defineModel({ type: Boolean, default: false });
const props = defineProps({ steps: { type: Array, required: true }, storageKey: String });
const emit = defineEmits(['finish']);
const { t } = useTrans();

const index = ref(0);
const rect = ref(null);
const card = ref(null);
const pos = ref({ top: 0, left: 0, side: 'bottom' });
const step = computed(() => props.steps[index.value] ?? null);
const last = computed(() => index.value === props.steps.length - 1);

function targetOf(s) {
    if (!s?.target) return null;
    return typeof s.target === 'function' ? s.target() : document.querySelector(s.target);
}

let frame = 0;
function track() {
    frame = requestAnimationFrame(track);
    const el = targetOf(step.value);
    const r = el?.getBoundingClientRect();
    const pad = step.value?.padding ?? 8;
    const next = r && r.width ? { left: r.left - pad, top: r.top - pad, width: r.width + pad * 2, height: r.height + pad * 2 } : null;
    if (JSON.stringify(next) !== JSON.stringify(rect.value)) rect.value = next;
    const c = card.value?.getBoundingClientRect();
    const viewport = { width: window.innerWidth, height: window.innerHeight };
    const target = rect.value ?? { left: viewport.width / 2, top: viewport.height / 2, width: 0, height: 0 };
    const placed = rect.value ? placeCard(target, viewport, { width: c?.width ?? 320, height: c?.height ?? 180 }) : { side: 'center', top: viewport.height / 2 - (c?.height ?? 180) / 2, left: viewport.width / 2 - (c?.width ?? 320) / 2 };
    if (placed.top !== pos.value.top || placed.left !== pos.value.left) pos.value = placed;
}

function start() {
    index.value = 0;
    cancelAnimationFrame(frame);
    nextTick(() => {
        frame = requestAnimationFrame(track);
        card.value?.focus();
    });
    window.addEventListener('keydown', onKey);
}
function stop(finished) {
    cancelAnimationFrame(frame);
    window.removeEventListener('keydown', onKey);
    markTourSeen(props.storageKey);
    open.value = false;
    if (finished) emit('finish');
}
function next() {
    if (last.value) return stop(true);
    index.value++;
    props.steps[index.value]?.before?.();
}
function back() {
    if (index.value > 0) index.value--;
    props.steps[index.value]?.before?.();
}
function onKey(e) {
    const rtl = document.documentElement.dir === 'rtl';
    if (e.key === 'Escape') stop(false);
    else if (e.key === (rtl ? 'ArrowLeft' : 'ArrowRight') || e.key === 'Enter') next();
    else if (e.key === (rtl ? 'ArrowRight' : 'ArrowLeft')) back();
    else return;
    e.preventDefault();
}

watch(open, (v) => (v ? start() : cancelAnimationFrame(frame)), { immediate: true });
onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    window.removeEventListener('keydown', onKey);
});

// The spotlight: the whole screen dimmed, minus a rounded hole over the target.
const hole = computed(() => rect.value ?? { left: 0, top: 0, width: 0, height: 0 });
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" enter-active-class="transition duration-200" leave-to-class="opacity-0" leave-active-class="transition duration-150">
            <div v-if="open && step" class="fixed inset-0 z-[60]" data-test="tour">
                <svg class="absolute inset-0 h-full w-full" @click="next">
                    <defs>
                        <mask id="ui-tour-mask">
                            <rect width="100%" height="100%" fill="white" />
                            <rect :x="hole.left" :y="hole.top" :width="hole.width" :height="hole.height" rx="14" fill="black" class="transition-all duration-300" />
                        </mask>
                    </defs>
                    <rect width="100%" height="100%" fill="rgb(9 12 20 / 0.55)" mask="url(#ui-tour-mask)" />
                    <rect v-if="rect" :x="hole.left" :y="hole.top" :width="hole.width" :height="hole.height" rx="14" fill="none" stroke="rgb(var(--color-primary))" stroke-width="2" class="transition-all duration-300" />
                </svg>

                <!-- the beacon: a pulsing point on the target -->
                <span
                    v-if="rect"
                    class="pointer-events-none absolute flex h-5 w-5 -translate-x-1/2 -translate-y-1/2 items-center justify-center transition-all duration-300"
                    :style="{ left: `${hole.left + hole.width / 2}px`, top: `${hole.top + (step.beacon === 'center' ? hole.height / 2 : 0)}px` }"
                >
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-primary opacity-60" />
                    <span class="relative inline-flex h-3 w-3 rounded-full border-2 border-white bg-primary shadow" />
                </span>

                <div
                    ref="card"
                    tabindex="-1"
                    role="dialog"
                    aria-modal="true"
                    :aria-label="step.title"
                    class="absolute w-80 max-w-[calc(100vw-2rem)] rounded-card border border-line bg-surface p-4 text-ink shadow-pop outline-none transition-[top,left] duration-300"
                    :style="{ top: `${pos.top}px`, left: `${pos.left}px` }"
                >
                    <div class="mb-2 flex items-start gap-3">
                        <span v-if="step.icon" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-control bg-primary/10 text-primary"><UiIcon :name="step.icon" :size="18" /></span>
                        <div class="min-w-0 flex-1">
                            <h3 class="font-semibold leading-snug">{{ step.title }}</h3>
                            <p class="mt-1 text-sm leading-relaxed text-muted">{{ step.body }}</p>
                        </div>
                    </div>
                    <div class="mt-4 flex items-center gap-2">
                        <div class="flex flex-1 items-center gap-1" aria-hidden="true">
                            <span v-for="(_, i) in steps" :key="i" class="h-1.5 rounded-full transition-all" :class="i === index ? 'w-5 bg-primary' : 'w-1.5 bg-ink/20'" />
                        </div>
                        <button type="button" class="px-2 text-xs font-medium text-muted hover:text-ink" @click="stop(false)">{{ t('Skip') }}</button>
                        <UiButton v-if="index > 0" size="sm" variant="secondary" @click="back">{{ t('Back') }}</UiButton>
                        <UiButton size="sm" @click="next">{{ last ? t('Got it') : t('Next') }}</UiButton>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
