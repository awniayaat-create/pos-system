<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * One-series column chart (sales by day, by hour). Thin columns with a rounded data
 * end, recessive grid, the highest column labelled, a tooltip on hover/focus.
 * rows: [{ key, label, value, detail? }]; format: value -> text.
 */
const props = defineProps({
    rows: { type: Array, required: true },
    format: { type: Function, default: (v) => String(v) },
    compact: { type: Function, default: (v) => String(v) },
    height: { type: Number, default: 240 },
    ariaLabel: String,
    tickEvery: { type: Number, default: 0 }, // show every n-th x label (0 = automatic)
});

const box = ref(null);
const width = ref(640);
let observer;
onMounted(() => {
    observer = new ResizeObserver(([entry]) => (width.value = Math.max(280, Math.floor(entry.contentRect.width))));
    observer.observe(box.value);
});
onBeforeUnmount(() => observer?.disconnect());

const pad = { top: 22, right: 8, bottom: 26, left: 52 };
const plotW = computed(() => width.value - pad.left - pad.right);
const plotH = computed(() => props.height - pad.top - pad.bottom);

function niceStep(span) {
    const raw = span / 4;
    const mag = 10 ** Math.floor(Math.log10(raw || 1));
    const n = raw / mag;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * mag;
}

const scale = computed(() => {
    const values = props.rows.map((r) => r.value);
    let max = Math.max(0, ...values);
    let min = Math.min(0, ...values);
    if (max === min) max = 1;
    const step = niceStep(max - min);
    max = Math.ceil(max / step) * step;
    min = Math.floor(min / step) * step;
    const ticks = [];
    for (let v = min; v <= max + step / 2; v += step) ticks.push(Math.round(v));
    const y = (v) => pad.top + ((max - v) / (max - min)) * plotH.value;
    return { min, max, ticks, y };
});

const band = computed(() => plotW.value / Math.max(1, props.rows.length));
const barW = computed(() => Math.max(2, Math.min(24, band.value - 2)));
const labelEvery = computed(() => props.tickEvery || Math.max(1, Math.ceil(36 / band.value)));
const peak = computed(() => props.rows.reduce((best, r, i) => (r.value > (props.rows[best]?.value ?? -Infinity) ? i : best), 0));

function barPath(i, value) {
    const { y } = scale.value;
    const x = pad.left + i * band.value + (band.value - barW.value) / 2;
    const y0 = y(0);
    const y1 = y(value);
    const h = Math.abs(y0 - y1);
    if (h < 0.5) return '';
    const r = Math.min(4, h, barW.value / 2);
    const w = barW.value;
    if (value >= 0) {
        return `M${x},${y0} V${y1 + r} Q${x},${y1} ${x + r},${y1} H${x + w - r} Q${x + w},${y1} ${x + w},${y1 + r} V${y0} Z`;
    }
    return `M${x},${y0} V${y1 - r} Q${x},${y1} ${x + r},${y1} H${x + w - r} Q${x + w},${y1} ${x + w},${y1 - r} V${y0} Z`;
}

const active = ref(null);
const tip = computed(() => {
    if (active.value === null) return null;
    const row = props.rows[active.value];
    const x = pad.left + (active.value + 0.5) * band.value;
    return { row, left: Math.min(Math.max(x, 70), width.value - 70), top: Math.min(scale.value.y(Math.max(0, row.value)), scale.value.y(0)) - 8 };
});
</script>

<template>
    <div ref="box" class="relative w-full" dir="ltr">
        <svg :width="width" :height="height" role="img" :aria-label="ariaLabel" class="block" @mouseleave="active = null">
            <g>
                <template v-for="tick in scale.ticks" :key="tick">
                    <line :x1="pad.left" :x2="width - pad.right" :y1="scale.y(tick)" :y2="scale.y(tick)" class="stroke-line" stroke-width="1" />
                    <text :x="pad.left - 8" :y="scale.y(tick)" text-anchor="end" dominant-baseline="middle" class="fill-muted text-[11px] num">{{ compact(tick) }}</text>
                </template>
            </g>
            <g>
                <path v-for="(row, i) in rows" :key="row.key" :d="barPath(i, row.value)" class="fill-primary transition-opacity" :class="active !== null && active !== i ? 'opacity-40' : ''" />
            </g>
            <text
                v-if="rows[peak] && rows[peak].value > 0"
                :x="pad.left + (peak + 0.5) * band"
                :y="scale.y(rows[peak].value) - 6"
                text-anchor="middle"
                class="fill-ink text-[11px] font-medium num"
            >{{ compact(rows[peak].value) }}</text>
            <g>
                <template v-for="(row, i) in rows" :key="row.key">
                    <text
                        v-if="i % labelEvery === 0"
                        :x="pad.left + (i + 0.5) * band"
                        :y="height - 8"
                        text-anchor="middle"
                        class="fill-muted text-[11px] num"
                    >{{ row.short ?? row.label }}</text>
                </template>
            </g>
            <!-- hit targets: the whole column band, bigger than the mark -->
            <rect
                v-for="(row, i) in rows"
                :key="'hit' + row.key"
                :x="pad.left + i * band"
                :y="pad.top"
                :width="band"
                :height="plotH"
                fill="transparent"
                tabindex="0"
                class="outline-none"
                :aria-label="`${row.label}: ${format(row.value)}`"
                @mouseenter="active = i"
                @focus="active = i"
                @blur="active = null"
            />
        </svg>
        <div
            v-if="tip"
            class="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-full whitespace-nowrap rounded-control border border-line bg-surface px-3 py-2 text-xs shadow-pop"
            :style="{ left: tip.left + 'px', top: tip.top + 'px' }"
        >
            <p class="text-muted">{{ tip.row.label }}</p>
            <p class="num mt-0.5 text-sm font-semibold text-ink">{{ format(tip.row.value) }}</p>
            <p v-if="tip.row.detail" class="mt-0.5 text-muted">{{ tip.row.detail }}</p>
        </div>
    </div>
</template>
