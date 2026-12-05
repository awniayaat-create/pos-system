<script setup>
import { computed } from 'vue';
import { useMoney } from '@/Composables/useMoney';
import { useTrans } from '@/Composables/useTrans';
import { inDollars, rates } from './dollars';

const props = defineProps({ total: Number });
const { currency } = useMoney();
const { t } = useTrans();
const text = computed(() => (rates.value?.show_total ? inDollars(props.total, rates.value, currency().decimals) : null));
</script>

<template>
    <div v-if="text" class="flex items-baseline justify-between text-sm text-muted">
        <span>{{ t('In dollars') }} <span class="num text-xs">({{ Number(rates.value.rates.USD).toLocaleString('en-US') }})</span></span>
        <span class="num font-semibold" dir="ltr">{{ text }}</span>
    </div>
</template>
