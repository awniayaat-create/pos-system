<script setup>
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useChannels } from './channels';

const c = useChannels();
const { t } = useTrans();
</script>

<template>
    <button type="button" class="relative flex h-9 items-center gap-1.5 rounded-control bg-surface-2 px-3 text-sm font-medium hover:bg-ink/5" @click="c.open = !c.open">
        <UiIcon name="bike" :size="16" /> <span class="hidden sm:inline">{{ t('Delivery') }}</span>
        <span v-if="c.waiting" class="num absolute -top-1.5 -end-1.5 min-w-5 animate-pulse rounded-full bg-danger px-1.5 text-center text-xs font-semibold leading-5 text-primary-fg">{{ c.waiting }}</span>
    </button>
</template>
