<script setup>
import { computed, inject, ref } from 'vue';
import { UiButton, UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { fromMajor, toMajor } from '@/pos-app/engine/money';
import { usePos } from '../store';
import { useCan } from '@/Composables/useCan';

const emit = defineEmits(['back', 'done', 'need-approval']);
const pos = usePos();
const { t } = useTrans();
const { money, currency } = useMoney();
const dec = () => currency().decimals;
const { can } = useCan();

const extensions = inject('posExtensions', []);
// A module that handles a method type asks for what it needs first (a gift card's code, the points to use).
const handlerFor = (type) => extensions.find((e) => e.paymentTypes?.[type])?.paymentTypes[type];
const isRefund = computed(() => !!pos.current.refund_of);
// Amounts here are what the customer hands over (or gets back), always positive.
const due = computed(() => Math.abs(pos.priced.total));
const lines = ref([]); // [{ method, amount (minor), buffer }]
const selected = ref(null);
const busy = ref(false);
const error = ref('');

const methods = computed(() => pos.paymentMethods.filter((m) => {
    if (m.type === 'credit') return !!pos.current.customer_id;
    if (m.type === 'points') return !!pos.current.customer_id && !!handlerFor('points');
    return true;
}));
const paid = computed(() => lines.value.reduce((s, l) => s + l.amount, 0));
const remaining = computed(() => Math.max(0, due.value - paid.value));
// Local cash gives change; so do foreign banknotes (the change comes out of the local drawer).
const hasCash = computed(() => lines.value.some((l) => l.method.type === 'cash' || l.givesChange));
const change = computed(() => (hasCash.value && !isRefund.value ? Math.max(0, paid.value - due.value) : 0));
const canValidate = computed(() => lines.value.length && (isRefund.value ? paid.value === due.value : paid.value >= due.value && (paid.value === due.value || hasCash.value)));

async function addMethod(method, auto = false) {
    // The line the screen started with (full amount, untouched) makes room for the new method.
    const starter = lines.value.find((l) => l.auto && l.buffer === null);
    const others = lines.value.filter((l) => l !== starter).reduce((s, l) => s + l.amount, 0);
    const open = Math.max(0, due.value - others);
    const handler = handlerFor(method.type);
    let extra = {};
    if (handler) {
        extra = await handler({ pos, method, remaining: open, isRefund: isRefund.value });
        if (!extra) return;
    }
    if (starter && starter.method.id === method.id && !handler) {
        selected.value = starter;
        return;
    }
    const line = { method, amount: open, buffer: null, auto, ...extra };
    lines.value.push(line);
    if (starter) {
        starter.amount = Math.max(0, open - line.amount);
        if (!starter.amount) lines.value = lines.value.filter((l) => l !== starter);
    }
    selected.value = line;
}
function removeLine(line) {
    lines.value = lines.value.filter((l) => l !== line);
    selected.value = lines.value.at(-1) ?? null;
}
function key(k) {
    const line = selected.value;
    if (!line) return;
    let buf = line.buffer ?? '';
    if (k === 'back') buf = buf.slice(0, -1);
    else if (k === '.' && ((line.decimals ?? dec()) === 0 || buf.includes('.'))) return;
    else buf += k;
    line.buffer = buf;
    if (line.fromInput) {
        // The keypad types the line's own currency (dollars); the line works out its local worth.
        Object.assign(line, line.fromInput(buf));
        return;
    }
    line.amount = buf ? fromMajor(buf === '.' ? '0' : buf, dec()) : 0;
    if (line.max != null && line.amount > line.max) {
        line.amount = line.max; // no more than the card or the points cover
        line.buffer = String(toMajor(line.max, dec()));
    }
}
function quick(amount) {
    let line = lines.value.find((l) => l.method.type === 'cash');
    if (!line) {
        const cash = pos.paymentMethods.find((m) => m.type === 'cash');
        if (!cash) return;
        line = { method: cash, amount: 0, buffer: null };
        lines.value.push(line);
    }
    line.amount = amount;
    line.buffer = null;
    selected.value = line;
}
// Banknotes that cover the amount: exact, then the next notes up.
const quickAmounts = computed(() => {
    const notes = (pos.settings.denominations ?? []).filter((n) => n * 10 ** dec() >= due.value).slice(0, 3).map((n) => n * 10 ** dec());
    return [...new Set([due.value, ...notes])].slice(0, 4);
});

/** On-account payments beyond the customer's limit need a manager. */
function creditNeedsApproval() {
    const customer = pos.current.customer;
    const credit = lines.value.filter((l) => l.method.type === 'credit').reduce((s, l) => s + l.amount, 0);
    if (!customer || !credit || isRefund.value || can('customers.credit_over_limit') || pos.current.approvals.credit) return false;
    const available = !customer.allow_credit ? 0 : customer.credit_limit > 0 ? Math.max(0, customer.credit_limit - customer.balance) : null;
    return available !== null && credit > available;
}

async function validate() {
    if (!canValidate.value || busy.value) return;
    if (creditNeedsApproval()) {
        error.value = t('This is more than the customer may owe. A manager must approve.');
        emit('need-approval', { permission: 'customers.credit_over_limit', kind: 'credit' });
        return;
    }
    busy.value = true;
    error.value = '';
    try {
        const sign = isRefund.value ? -1 : 1;
        const done = await pos.pay(lines.value.map((l) => ({ method_id: l.method.id, amount: sign * l.amount, reference: l.reference ?? null, label: l.label ?? null, foreign_amount: l.foreign_amount ? sign * l.foreign_amount : null, rate: l.rate ?? null })));
        emit('done', done);
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}

// Start with the first method (cash) for the full amount: one tap to pay exact cash.
if (methods.value.length) addMethod(methods.value[0], true);
const keys = ['7', '8', '9', '4', '5', '6', '1', '2', '3', '.', '0', 'back'];
const icon = { cash: 'banknote', card: 'credit-card', transfer: 'smartphone', credit: 'user-round', voucher: 'gift', points: 'award', foreign_cash: 'dollar-sign' };
</script>

<template>
    <div class="flex h-full flex-col bg-bg">
        <header class="flex items-center gap-3 border-b border-line bg-surface px-4 py-3">
            <UiButton variant="ghost" icon="arrow-left" class="[&_svg]:rtl:-scale-x-100" @click="emit('back')">{{ t('Back') }}</UiButton>
            <h2 class="text-lg font-semibold">{{ isRefund ? t('Refund') : t('Payment') }}</h2>
        </header>
        <div class="grid min-h-0 flex-1 gap-4 overflow-y-auto p-4 lg:grid-cols-[16rem_1fr_22rem]">
            <!-- methods -->
            <div class="space-y-2">
                <p class="text-sm font-medium text-muted">{{ t('Payment methods') }}</p>
                <button v-for="m in methods" :key="m.id" type="button" class="flex min-h-touch w-full items-center gap-3 rounded-control border border-line bg-surface px-4 text-start font-medium shadow-sm hover:border-primary/60 active:scale-[0.98]" @click="addMethod(m)">
                    <UiIcon :name="icon[m.type] ?? 'wallet'" class="text-primary" /> {{ m.name }}
                </button>
            </div>

            <!-- summary -->
            <div class="flex flex-col gap-4">
                <div class="rounded-card border border-line bg-surface p-5 text-center shadow-card">
                    <p class="text-sm text-muted">{{ remaining > 0 ? t('Remaining') : change > 0 ? t('Change') : t('Paid') }}</p>
                    <p class="num text-5xl font-bold" :class="remaining > 0 ? 'text-ink' : change > 0 ? 'text-success' : 'text-primary'">{{ money(remaining > 0 ? remaining : change) }}</p>
                    <p class="num mt-1 text-sm text-muted">{{ t('Total') }} {{ money(due) }}</p>
                </div>
                <div class="space-y-2">
                    <div
                        v-for="(l, i) in lines"
                        :key="i"
                        class="flex items-center gap-3 rounded-control border bg-surface px-4 py-3"
                        :class="selected === l ? 'border-primary ring-1 ring-primary' : 'border-line'"
                        @click="selected = l"
                    >
                        <UiIcon :name="icon[l.method.type] ?? 'wallet'" class="text-muted" />
                        <span class="flex-1 font-medium">{{ l.method.name }}<span v-if="l.label" class="ms-2 text-sm font-normal text-muted"> · {{ l.label }}</span></span>
                        <span class="num text-lg font-semibold">{{ money(l.amount) }}</span>
                        <button type="button" class="rounded-control p-1 text-muted hover:text-danger" @click.stop="removeLine(l)"><UiIcon name="x" /></button>
                    </div>
                </div>
                <div v-if="!isRefund && quickAmounts.length" class="flex flex-wrap gap-2">
                    <button v-for="a in quickAmounts" :key="a" type="button" class="num rounded-full border border-line bg-surface px-4 py-2 text-sm font-medium hover:border-primary/60" @click="quick(a)">{{ money(a) }}</button>
                </div>
                <p v-if="error" class="text-sm text-danger">{{ error }}</p>
            </div>

            <!-- keypad -->
            <div class="flex flex-col gap-3">
                <div class="grid grid-cols-3 gap-2" dir="ltr">
                    <button v-for="k in keys" :key="k" type="button" class="num min-h-[3.5rem] rounded-control border border-line bg-surface text-xl font-medium hover:bg-surface-2 active:scale-95 disabled:opacity-40" :disabled="!selected || (k === '.' && (selected.decimals ?? dec()) === 0)" @click="key(k)">
                        <UiIcon v-if="k === 'back'" name="delete" class="mx-auto" /><template v-else>{{ k }}</template>
                    </button>
                </div>
                <button
                    type="button"
                    class="flex min-h-[4rem] items-center justify-center gap-2 rounded-control text-xl font-bold text-white shadow-sm active:scale-[0.99] disabled:opacity-40"
                    :class="isRefund ? 'bg-danger' : 'bg-success'"
                    :disabled="!canValidate || busy"
                    @click="validate"
                >
                    <UiIcon name="check" :size="24" /> {{ t('Confirm payment') }}
                </button>
            </div>
        </div>
    </div>
</template>
