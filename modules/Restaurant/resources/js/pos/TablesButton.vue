<script setup>
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useRestaurant } from './restaurant';

const r = useRestaurant();
const { t } = useTrans();
</script>

<template>
    <button v-if="r.hasFloors" type="button" class="flex h-9 items-center gap-1.5 rounded-control bg-surface-2 px-3 text-sm font-medium hover:bg-ink/5" @click="r.showFloor()">
        <UiIcon name="armchair" :size="16" /> <span class="hidden sm:inline">{{ t('Tables') }}</span>
    </button>
</template>
