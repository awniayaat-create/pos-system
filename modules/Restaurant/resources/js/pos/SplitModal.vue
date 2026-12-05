<script setup>
import { computed, reactive, watch } from 'vue';
import { UiButton, UiIcon, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { priceOrder } from '@modules/Pricing/resources/js/pricing';
import { useRestaurant } from './restaurant';

/** Moves some of the bill to a new bill on the same table, to pay apart. */
const r = useRestaurant();
const { t } = useTrans();
const { money } = useMoney();
const take = reactive({});
const lines = computed(() => r.pos?.current?.lines ?? []);
watch(() => r.splitting, (open) => open && Object.keys(take).forEach((k) => delete take[k]));

const step = (line, d) => {
    const max = parseFloat(line.quantity);
    take[line.key] = Math.min(max, Math.max(0, (take[line.key] ?? 0) + d));
};
const moved = computed(() => lines.value.filter((l) => take[l.key] > 0).map((l) => ({ ...l, quantity: String(take[l.key]) })));
const movedTotal = computed(() => priceOrder(moved.value, r.pos?.current?.discount_percent ?? '0', 0).total);
const open = computed({ get: () => r.splitting, set: (v) => (r.splitting = v) });
</script>

<template>
    <UiModal v-model="open" :title="t('Split the bill')" size="lg">
        <p class="mb-3 text-sm text-muted">{{ t('Pick what goes on the new bill.') }}</p>
        <div class="divide-y divide-line rounded-card border border-line">
            <div v-for="line in lines" :key="line.key" class="flex items-center gap-3 px-3 py-2">
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium">{{ line.name }}</p>
                    <p class="num text-xs text-muted">{{ parseFloat(line.quantity) }} × {{ money(line.unit_price) }}</p>
                </div>
                <button type="button" class="h-10 w-10 rounded-control bg-surface-2 hover:bg-ink/5" :aria-label="t('Less')" @click="step(line, -1)"><UiIcon name="minus" :size="16" class="mx-auto" /></button>
                <span class="num w-8 text-center font-semibold">{{ take[line.key] ?? 0 }}</span>
                <button type="button" class="h-10 w-10 rounded-control bg-surface-2 hover:bg-ink/5" :aria-label="t('More')" @click="step(line, 1)"><UiIcon name="plus" :size="16" class="mx-auto" /></button>
            </div>
        </div>
        <template #footer>
            <div class="flex w-full items-center justify-between">
                <span class="num font-semibold">{{ money(movedTotal) }}</span>
                <UiButton icon="split" :disabled="!moved.length" :loading="r.busy" @click="r.split(Object.fromEntries(Object.entries(take).filter(([, q]) => q > 0).map(([k, q]) => [k, String(q)])))">{{ t('Split') }}</UiButton>
            </div>
        </template>
    </UiModal>
</template>
