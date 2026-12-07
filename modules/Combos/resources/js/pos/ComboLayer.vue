<script setup>
import { computed } from 'vue';
import { UiButton, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { combos, finish } from './combos';

/** Picks a combo's items: one per group. */
const { t } = useTrans();
const { money } = useMoney();
const p = computed(() => combos.picking);
const product = (id) => p.value?.products.get(id);
const ready = computed(() => p.value?.choice.every((c) => c !== null));
const extra = computed(() => (p.value ? p.value.groups.reduce((s, g, i) => s + (g.items.find((x) => x.id === p.value.choice[i])?.extra_price ?? 0), 0) : 0));
const open = computed({ get: () => !!p.value, set: (v) => !v && finish(null) });

function confirm() {
    const picks = p.value.groups.map((g, i) => {
        const item = g.items.find((x) => x.id === p.value.choice[i]);
        return { item_id: item.id, product: product(item.product_id), extra: item.extra_price };
    });
    if (picks.some((x) => !x.product)) return finish(null);
    finish(picks);
}
</script>

<template>
    <UiModal v-model="open" :title="p?.product.name ?? ''" size="lg">
        <div v-if="p" class="space-y-5">
            <div v-for="(group, g) in p.groups" :key="group.id">
                <p class="mb-2 text-sm font-semibold">{{ group.name }}</p>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <button
                        v-for="item in group.items"
                        :key="item.id"
                        type="button"
                        class="min-h-touch rounded-control border px-3 py-2 text-start text-sm"
                        :class="p.choice[g] === item.id ? 'border-primary bg-primary/10 font-semibold text-primary' : 'border-line hover:bg-ink/5'"
                        :disabled="!product(item.product_id) || product(item.product_id).available === false"
                        @click="p.choice[g] = item.id"
                    >
                        {{ product(item.product_id)?.name ?? '—' }}
                        <span v-if="item.extra_price" class="num block text-xs text-muted">+{{ money(item.extra_price) }}</span>
                    </button>
                </div>
            </div>
        </div>
        <template #footer>
            <span class="num me-auto font-semibold">{{ money((p?.product.price ?? 0) + extra) }}</span>
            <UiButton variant="secondary" @click="finish(null)">{{ t('Cancel') }}</UiButton>
            <UiButton icon="plus" :disabled="!ready" @click="confirm">{{ t('Add to order') }}</UiButton>
        </template>
    </UiModal>
</template>
