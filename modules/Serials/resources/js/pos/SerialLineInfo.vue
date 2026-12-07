<script setup>
import { computed } from 'vue';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { isTracked, missing, serials } from '../serials';

/** Under an order line: its serials, or how many are still missing. */
const props = defineProps({ line: Object });
const { t } = useTrans();
const lack = computed(() => missing(props.line));
</script>

<template>
    <div v-if="isTracked(line)" class="mt-1 space-y-0.5 text-xs">
        <p v-for="s in line.serials ?? []" :key="s" class="num flex items-center gap-1 text-muted" dir="ltr"><UiIcon name="scan-line" :size="12" /> {{ s }}</p>
        <span
            v-if="lack > 0 && parseFloat(line.quantity) > 0"
            role="button"
            tabindex="0"
            class="inline-flex items-center gap-1 rounded-full bg-warning/15 px-2 py-0.5 font-medium text-warning"
            data-test="serial-missing"
            @click.stop="serials.asking = line.key"
            @keydown.enter.stop="serials.asking = line.key"
        >
            <UiIcon name="scan-line" :size="12" /> {{ t('Serial number needed') }} ({{ lack }})
        </span>
        <p v-if="line.warranty" class="text-success">{{ t('Warranty until') }} <span dir="ltr">{{ line.warranty }}</span></p>
    </div>
</template>
