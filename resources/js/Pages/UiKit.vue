<script setup>
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import * as Ui from '@/ui/components';
import { useMoney } from '@/Composables/useMoney';

// Living catalogue of the design system: every component in every state.
const { money } = useMoney();
const modal = ref(false);
const toggle = ref(true);
const text = ref('');
const select = ref('a');
const pad = ref('');
const rows = [
    { id: 1, name: 'Pepsi 330ml', qty: 24, total: 18000 },
    { id: 2, name: 'Chocolate cake', qty: 3, total: 9000 },
];
function onKey(k) {
    if (k === 'back') pad.value = pad.value.slice(0, -1);
    else pad.value += k;
}
const toast = (type) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message: type === 'error' ? 'Something went wrong' : 'Saved' } }));
</script>

<template>
    <Head title="UI kit" />
    <AdminLayout title="UI kit">
        <Ui.UiPageHeader title="UI kit" description="Every component of the design system. Use these, never raw colours.">
            <Ui.UiButton variant="secondary" icon="bell" @click="toast('success')">Toast</Ui.UiButton>
            <Ui.UiButton variant="danger" icon="triangle-alert" @click="toast('error')">Error toast</Ui.UiButton>
        </Ui.UiPageHeader>

        <div class="grid gap-6 lg:grid-cols-2">
            <Ui.UiCard title="Buttons">
                <div class="flex flex-wrap gap-2">
                    <Ui.UiButton>Primary</Ui.UiButton>
                    <Ui.UiButton variant="secondary">Secondary</Ui.UiButton>
                    <Ui.UiButton variant="ghost">Ghost</Ui.UiButton>
                    <Ui.UiButton variant="success" icon="check">Success</Ui.UiButton>
                    <Ui.UiButton variant="danger" icon="trash-2">Danger</Ui.UiButton>
                    <Ui.UiButton loading>Loading</Ui.UiButton>
                    <Ui.UiButton disabled>Disabled</Ui.UiButton>
                    <Ui.UiButton size="touch" icon="credit-card">Touch size</Ui.UiButton>
                </div>
            </Ui.UiCard>

            <Ui.UiCard title="Badges & stats">
                <div class="mb-4 flex flex-wrap gap-2">
                    <Ui.UiBadge>Neutral</Ui.UiBadge><Ui.UiBadge tone="primary">Primary</Ui.UiBadge><Ui.UiBadge tone="success">Paid</Ui.UiBadge>
                    <Ui.UiBadge tone="warning">Pending</Ui.UiBadge><Ui.UiBadge tone="danger">Refunded</Ui.UiBadge><Ui.UiBadge tone="info">Synced</Ui.UiBadge>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <Ui.UiStatCard label="Sales today" :value="money(1250000)" icon="banknote" hint="+12% vs yesterday" />
                    <Ui.UiStatCard label="Orders" value="87" icon="receipt" tone="success" />
                </div>
            </Ui.UiCard>

            <Ui.UiCard title="Form controls">
                <div class="space-y-4">
                    <Ui.UiInput v-model="text" label="Product name" hint="Shown on the receipt." placeholder="Pepsi 330ml" />
                    <Ui.UiInput model-value="abc" label="With error" error="This field is required." />
                    <Ui.UiSelect v-model="select" label="Category" :options="{ a: 'Drinks', b: 'Sweets' }" />
                    <Ui.UiToggle v-model="toggle" label="Track stock" description="Count this product in the inventory." />
                </div>
            </Ui.UiCard>

            <Ui.UiCard title="Numpad (cashier)">
                <p class="num mb-3 rounded-control bg-surface-2 p-3 text-end text-2xl">{{ pad || '0' }}</p>
                <Ui.UiNumpad @key="onKey" />
            </Ui.UiCard>

            <Ui.UiCard title="Table" :padded="false" class="lg:col-span-2">
                <Ui.UiTable :columns="[{ key: 'name', label: 'Product' }, { key: 'qty', label: 'Qty', align: 'end' }, { key: 'total', label: 'Total', align: 'end' }]" :rows="rows">
                    <template #cell-total="{ row }">{{ money(row.total) }}</template>
                </Ui.UiTable>
            </Ui.UiCard>

            <Ui.UiCard title="Empty state & modal" class="lg:col-span-2">
                <Ui.UiEmptyState icon="package" title="No products yet" description="Add your first product or import a spreadsheet.">
                    <Ui.UiButton icon="plus" @click="modal = true">Open modal</Ui.UiButton>
                </Ui.UiEmptyState>
            </Ui.UiCard>
        </div>

        <Ui.UiModal v-model="modal" title="Modal title">
            <p class="text-sm text-muted">Dialogs close with Esc or a click outside.</p>
            <template #footer>
                <Ui.UiButton variant="secondary" @click="modal = false">Cancel</Ui.UiButton>
                <Ui.UiButton @click="modal = false">Confirm</Ui.UiButton>
            </template>
        </Ui.UiModal>
    </AdminLayout>
</template>
