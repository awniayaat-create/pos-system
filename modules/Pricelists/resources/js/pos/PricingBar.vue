<script setup>
import { computed, ref } from 'vue';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { pricing, setOrderType, setPricelist } from './pricing';

/** Top of the order panel: dine-in / takeaway / delivery, and the price list. */
const { t } = useTrans();
const order = computed(() => pricing.pos?.current);
const listsOpen = ref(false);
const listName = computed(() => pricing.lists.find((l) => l.id === order.value?.pricelist_id)?.name ?? t('Catalog prices'));
function pick(id) {
    listsOpen.value = false;
    setPricelist(order.value, id);
}
</script>

<template>
    <div v-if="order && !order.refund_of && (pricing.types.length || pricing.lists.length)" class="flex items-center gap-1.5 overflow-x-auto border-b border-line bg-surface-2 px-3 py-2" data-test="pricing-bar">
        <button
            v-for="type in pricing.types"
            :key="type.id"
            type="button"
            class="flex h-9 shrink-0 items-center gap-1.5 rounded-full px-3 text-sm font-medium"
            :class="order.order_type_id === type.id ? 'bg-primary text-primary-fg' : 'bg-surface hover:bg-ink/5'"
            @click="setOrderType(order, order.order_type_id === type.id ? null : type)"
        >
            <UiIcon :name="type.icon ?? 'utensils'" :size="15" /> {{ type.name }}
            <span v-if="parseFloat(type.service_percent)" class="num text-xs opacity-80">+{{ parseFloat(type.service_percent) }}%</span>
        </button>
        <div v-if="pricing.lists.length" class="relative ms-auto shrink-0">
            <button type="button" class="flex h-9 items-center gap-1.5 rounded-full px-3 text-sm" :class="order.pricelist_manual ? 'bg-warning/15 text-warning' : 'bg-surface text-muted hover:bg-ink/5'" @click="listsOpen = !listsOpen">
                <UiIcon name="tags" :size="15" /> {{ listName }}
            </button>
            <div v-if="listsOpen" class="absolute end-0 top-10 z-30 w-52 rounded-card border border-line bg-surface p-1 shadow-pop">
                <button type="button" class="w-full rounded-control px-3 py-2 text-start text-sm hover:bg-ink/5" @click="pick(null)">{{ t('Automatic') }}</button>
                <button v-for="l in pricing.lists" :key="l.id" type="button" class="w-full rounded-control px-3 py-2 text-start text-sm hover:bg-ink/5" :class="{ 'font-semibold text-primary': l.id === order.pricelist_id }" @click="pick(l.id)">{{ l.name }}</button>
            </div>
        </div>
    </div>
</template>
