<script setup>
import { computed } from 'vue';
import { useTrans } from '@/Composables/useTrans';

// The first sheet, sticker by sticker: tap where printing should start (stickers before it are used).
const skip = defineModel({ type: Number, default: 0 });
const props = defineProps({ template: Object, count: Number });
const { t } = useTrans();
const total = computed(() => props.template.columns * props.template.rows);
const cell = computed(() => Math.min(44, 260 / props.template.columns, (220 / props.template.rows) * (props.template.width_mm / props.template.height_mm)));
const state = (n) => (n < skip.value ? 'used' : n < skip.value + props.count ? 'print' : 'free');
</script>

<template>
    <div>
        <div class="mb-2 flex items-center justify-between text-xs text-muted">
            <span>{{ t('Start at sticker') }} <b class="num text-ink">{{ skip + 1 }}</b></span>
            <button v-if="skip" type="button" class="text-primary hover:underline" @click="skip = 0">{{ t('From the first') }}</button>
        </div>
        <div class="flex justify-center"><div dir="ltr" class="inline-grid gap-px rounded border border-line bg-line p-px" :style="{ gridTemplateColumns: `repeat(${template.columns}, ${cell}px)` }">
            <button
                v-for="n in total"
                :key="n"
                type="button"
                :title="String(n)"
                class="transition-colors"
                :class="{ used: 'bg-ink/25', print: 'bg-primary', free: 'bg-surface hover:bg-primary/20' }[state(n - 1)]"
                :style="{ height: `${cell * (template.height_mm / template.width_mm)}px` }"
                @click="skip = n - 1"
            />
        </div></div>
        <p class="mt-2 text-xs text-muted">{{ t('Tap the first free sticker on a used sheet.') }}</p>
    </div>
</template>
