<script setup>
import { computed } from 'vue';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useChannels } from './channels';

/** Top of the order panel when the tab is a delivery order: where it came from and where it goes. */
const c = useChannels();
const { t } = useTrans();
const info = computed(() => c.pos?.current?.channel_order ?? null);
</script>

<template>
    <div v-if="info" class="flex items-center gap-2 border-b border-line bg-surface-2 px-3 py-2 text-sm">
        <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ background: info.color ?? 'rgb(var(--color-primary))' }" />
        <div class="min-w-0 flex-1">
            <p class="truncate font-semibold">{{ info.number }} · {{ info.name }} <span v-if="info.prepaid" class="text-xs font-normal text-success">· {{ t('Paid on the app') }}</span></p>
            <p v-if="info.address || info.customer_phone" class="truncate text-xs text-muted"><UiIcon name="map-pin" :size="12" class="inline" /> {{ [info.customer_name, info.customer_phone, info.address].filter(Boolean).join(' · ') }}</p>
        </div>
        <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5" :title="t('Delivery')" @click="c.open = true"><UiIcon name="bike" :size="18" /></button>
    </div>
</template>
