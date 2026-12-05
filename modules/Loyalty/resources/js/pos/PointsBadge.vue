<script setup>
import { computed, watch } from 'vue';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useLoyalty } from './loyalty';

/** The customer's points beside their name on the order. */
const props = defineProps({ customer: Object });
const loyalty = useLoyalty();
const { t } = useTrans();
const points = computed(() => loyalty.pointsOf(props.customer.id));
watch(() => props.customer?.id, (id) => id && loyalty.refresh(id), { immediate: true });
</script>

<template>
    <span v-if="loyalty.rules?.enabled" class="num flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary" :title="t('Loyalty points')">
        <UiIcon name="award" :size="14" />{{ points }}
    </span>
</template>
