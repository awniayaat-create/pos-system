<script setup>
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { storeToRefs } from 'pinia';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import { usePos } from '../store';
import { sound } from '@/sound';

const emit = defineEmits(['pay', 'need-approval', 'customer']);
const pos = usePos();
const { current, priced, selectedKey } = storeToRefs(pos);
const { t } = useTrans();
const { money, major } = useMoney();
const { can } = useCan();
const extensions = inject('posExtensions', []);

const mode = ref('qty'); // qty | discount | price
const padOpen = ref(false); // phones only
const buffer = ref(null); // null = the next key replaces the value
watch(selectedKey, () => (buffer.value = null));
watch(mode, () => (buffer.value = null));

const lineTotal = (i) => priced.value?.lines[i]?.total ?? 0;
const isRefund = computed(() => !!current.value?.refund_of);

function apply(value) {
    const line = pos.selectedLine;
    if (!line) return;
    if (mode.value === 'qty') pos.setQuantity(line, value);
    else if (mode.value === 'discount') pos.setDiscount(line, value);
    else pos.setPrice(line, value);
}

/** Before a discount or price change: does it need a manager? */
function guard(next) {
    if (mode.value === 'discount' && !isRefund.value) {
        const pct = parseFloat(next) || 0;
        const permission = pct > pos.settings.max_discount_percent ? 'pos.discount_over_limit' : 'pos.discount';
        if (pct > 0 && !can(permission) && !current.value.approvals.discount) {
            emit('need-approval', { permission, kind: 'discount' });
            return false;
        }
    }
    if (mode.value === 'price' && !can('pos.price_override') && !current.value.approvals.price) {
        emit('need-approval', { permission: 'pos.price_override', kind: 'price' });
        return false;
    }
    return true;
}

function key(k) {
    const line = pos.selectedLine;
    if (!line) return;
    sound.play('tap');
    if (k === 'back') {
        if (buffer.value === null || buffer.value === '') {
            if (mode.value === 'qty') return pos.removeLine(line);
            buffer.value = '';
        } else buffer.value = buffer.value.slice(0, -1);
        return apply(buffer.value || '0');
    }
    const next = (buffer.value ?? '') + k;
    if (k === '.' && (buffer.value ?? '').includes('.')) return;
    if (!guard(next)) return;
    buffer.value = next;
    apply(next === '.' ? '0' : next);
}

// Keyboard digits go to the numpad when nothing else has focus.
function onKeydown(e) {
    if (e.target.closest('input, textarea, select, [role=dialog]')) return;
    if (/^[0-9.]$/.test(e.key)) key(e.key);
    else if (e.key === 'Backspace') key('back');
}
onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

const modeLabel = { qty: 'Qty', discount: 'Disc. %', price: 'Price' };
const modes = computed(() => (isRefund.value ? ['qty'] : ['qty', 'discount', 'price']));
const keys = ['7', '8', '9', '4', '5', '6', '1', '2', '3', '.', '0', 'back'];
</script>

<template>
    <div class="flex h-full min-h-0 flex-col bg-surface">
        <template v-for="ext in extensions" :key="ext.key"><component :is="ext.OrderBar" v-if="ext.OrderBar" /></template>
        <!-- lines -->
        <div class="min-h-0 flex-1 overflow-y-auto">
            <div v-if="isRefund" class="flex items-center gap-2 bg-warning/10 px-4 py-2 text-sm font-medium text-warning">
                <UiIcon name="undo-2" /> {{ t('Refund of') }} {{ current.refund_of.number }}
            </div>
            <button
                v-for="(line, i) in current?.lines ?? []"
                :key="line.key"
                type="button"
                class="relative block w-full border-b border-line/70 px-4 py-3 text-start transition"
                :class="line.key === selectedKey ? 'bg-primary/10 before:absolute before:inset-y-2 before:start-0 before:w-1 before:rounded-e-full before:bg-primary' : 'hover:bg-surface-2'"
                @click="pos.selectedKey = line.key"
            >
                <div class="flex items-start justify-between gap-3">
                    <p class="font-medium leading-snug">{{ line.name }}</p>
                    <p class="num font-semibold">{{ money(lineTotal(i)) }}</p>
                </div>
                <p v-if="line.combo" class="mt-0.5 flex items-center gap-1 text-xs text-primary"><UiIcon name="sandwich" :size="12" /> {{ line.combo.name }}</p>
                <p v-if="line.options?.length" class="mt-0.5 text-xs text-muted">{{ line.options.map((o) => o.name).join('، ') }}</p>
                <p v-if="line.note" class="mt-0.5 text-xs italic text-muted">{{ line.note }}</p>
                <template v-for="ext in extensions" :key="ext.key"><component :is="ext.LineInfo" v-if="ext.LineInfo" :line="line" /></template>
                <p class="num mt-0.5 text-sm text-muted">
                    <span :class="{ 'font-semibold text-ink': line.key === selectedKey && mode === 'qty' }">{{ parseFloat(line.quantity) }} {{ line.uom !== 'unit' ? t(line.uom) : '' }}</span>
                    × <span :class="{ 'text-warning': line.price_overridden, 'font-semibold text-ink': line.key === selectedKey && mode === 'price' }">{{ money(line.unit_price) }}</span>
                    <span v-if="parseFloat(line.discount_percent)" class="ms-2 text-success" :class="{ 'font-semibold': line.key === selectedKey && mode === 'discount' }">−{{ parseFloat(line.discount_percent) }}%</span>
                </p>
                <p v-if="line.promotion_name" class="mt-0.5 flex items-center gap-1 text-xs text-success">
                    <UiIcon name="ticket" :size="12" /> {{ line.promotion_name }}<span v-if="line.discount_amount" class="num">· −{{ money(line.discount_amount) }}</span>
                </p>
            </button>
            <div v-if="!current?.lines.length" class="flex h-full flex-col items-center justify-center gap-2 p-8 text-center text-muted">
                <span class="rounded-card bg-primary/10 p-5 text-primary"><UiIcon name="scan-barcode" :size="36" /></span>
                <p>{{ t('Scan a barcode or tap a product') }}</p>
            </div>
        </div>

        <!-- customer -->
        <button
            v-if="pos.customersEnabled && current"
            type="button"
            class="flex items-center gap-2 border-t border-line px-4 py-2 text-start text-sm hover:bg-ink/5"
            @click="emit('customer')"
        >
            <UiIcon name="user-round" :size="16" class="text-muted" />
            <template v-if="current.customer">
                <span class="font-medium">{{ current.customer.name }}</span>
                <span class="ms-auto" />
                <template v-for="ext in extensions" :key="ext.key"><component :is="ext.CustomerInfo" v-if="ext.CustomerInfo" :customer="current.customer" /></template>
                <span v-if="current.customer.balance" class="num text-xs" :class="current.customer.balance > 0 ? 'text-danger' : 'text-success'">{{ t('Balance') }} {{ money(current.customer.balance) }}</span>
            </template>
            <span v-else class="text-muted">{{ t('Add a customer') }}</span>
        </button>

        <!-- totals -->
        <div class="border-t border-line px-4 py-3">
            <div v-if="priced?.tax" class="flex justify-between text-sm text-muted"><span>{{ t('Taxes') }}</span><span class="num">{{ money(priced.tax) }}</span></div>
            <div v-if="priced?.discount" class="flex justify-between text-sm text-success"><span>{{ t('Discounts') }}</span><span class="num">−{{ money(priced.discount) }}</span></div>
            <div v-if="priced?.service" class="flex justify-between text-sm text-muted"><span>{{ t('Service charge') }} {{ parseFloat(current.service_percent) }}%</span><span class="num">{{ money(priced.service) }}</span></div>
            <div v-if="priced?.rounding" class="flex justify-between text-sm text-muted"><span>{{ t('Rounding') }}</span><span class="num">{{ money(priced.rounding) }}</span></div>
            <div class="flex items-baseline justify-between">
                <span class="text-lg font-semibold">{{ t('Total') }}</span>
                <span class="num text-3xl font-bold" :class="isRefund ? 'text-danger' : 'text-ink'">{{ money(priced?.total ?? 0) }}</span>
            </div>
            <template v-for="ext in extensions" :key="ext.key"><component :is="ext.TotalInfo" v-if="ext.TotalInfo" :total="priced?.total ?? 0" /></template>
        </div>

        <!-- numpad -->
        <div class="grid grid-cols-4 gap-2 border-t border-line bg-surface-2 p-3" dir="ltr">
            <!-- Phones keep the keypad folded so the order lines have room. -->
            <button type="button" class="col-span-4 flex h-9 items-center justify-center gap-2 rounded-control border border-line bg-surface text-sm text-muted sm:hidden" data-test="toggle-keypad" @click="padOpen = !padOpen">
                <UiIcon name="keyboard" :size="16" /> {{ padOpen ? t('Hide keypad') : t('Keypad') }}
            </button>
            <div class="col-span-3 grid-cols-3 gap-2" :class="padOpen ? 'grid' : 'hidden sm:grid'">
                <button v-for="k in keys" :key="k" type="button" class="num min-h-touch rounded-control border border-line bg-surface text-xl font-semibold hover:bg-bg active:scale-95 disabled:opacity-40" :disabled="!pos.selectedLine" @click="key(k)">
                    <UiIcon v-if="k === 'back'" name="delete" class="mx-auto" /><template v-else>{{ k }}</template>
                </button>
            </div>
            <div class="grid-rows-3 gap-2" :class="padOpen ? 'grid' : 'hidden sm:grid'">
                <button
                    v-for="m in modes"
                    :key="m"
                    type="button"
                    class="rounded-control border text-sm font-semibold"
                    :class="mode === m ? 'border-primary bg-primary text-primary-fg' : 'border-line bg-surface hover:bg-bg'"
                    @click="mode = m"
                >{{ t(modeLabel[m]) }}</button>
            </div>
            <button
                type="button"
                class="col-span-4 flex min-h-[3.75rem] items-center justify-between rounded-control px-5 text-lg font-bold transition active:scale-[0.99] disabled:opacity-40"
                :class="isRefund ? 'bg-danger text-white' : 'bg-primary text-primary-fg'"
                :disabled="!current?.lines.length"
                @click="emit('pay')"
            >
                <span class="flex items-center gap-2"><UiIcon name="banknote" :size="22" /> {{ isRefund ? t('Refund') : t('Payment') }}</span>
                <span class="num" dir="auto">{{ money(priced?.total ?? 0) }}</span>
            </button>
        </div>
    </div>
</template>
