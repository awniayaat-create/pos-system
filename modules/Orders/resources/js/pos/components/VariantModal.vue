<script setup>
import { UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/** Tapping a product with sizes or colours asks which one. */
const props = defineProps({ product: Object, variants: Array });
const emit = defineEmits(['pick', 'close']);
const { t } = useTrans();
const { money } = useMoney();
</script>

<template>
    <UiModal :model-value="!!product" :title="product?.name ?? ''" size="md" @update:model-value="emit('close')">
        <div v-if="product" class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <button
                v-for="v in variants"
                :key="v.id"
                type="button"
                class="relative flex min-h-touch flex-col items-start justify-between gap-1 rounded-card border border-line bg-surface p-3 text-start shadow-card transition hover:border-primary/60 active:scale-[0.97] disabled:opacity-50"
                :disabled="v.available === false"
                @click="emit('pick', v)"
            >
                <span class="font-semibold">{{ v.variant ?? v.name }}</span>
                <span class="num text-sm text-primary">{{ money(v.price) }}</span>
                <span v-if="v.available === false" class="text-xs font-semibold text-danger">{{ t('Sold out') }}</span>
            </button>
        </div>
    </UiModal>
</template>
