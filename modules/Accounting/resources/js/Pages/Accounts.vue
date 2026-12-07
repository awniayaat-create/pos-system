<script setup>
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiInput, UiModal, UiPageHeader, UiSelect, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';

const props = defineProps({ accounts: Array, types: Array });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();
const typeLabel = computed(() => ({ asset: t('Assets'), liability: t('Liabilities'), equity: t('Equity'), income: t('Income'), expense: t('Expenses') }));

const open = ref(false);
const editing = ref(null);
const form = useForm({ code: '', name: '', type: 'asset', parent_id: null, is_active: true });
function edit(row = null) {
    if (!can('accounting.manage')) return;
    editing.value = row;
    form.clearErrors();
    Object.assign(form, row ? { code: row.code, name: row.name, type: row.type, parent_id: row.parent_id, is_active: row.is_active } : { code: '', name: '', type: 'asset', parent_id: null, is_active: true });
    open.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(route('admin.accounting.accounts.update', editing.value.id), opts) : form.post(route('admin.accounting.accounts.store'), opts);
}
const parents = computed(() => [{ value: null, label: '—' }, ...props.accounts.filter((a) => a.id !== editing.value?.id).map((a) => ({ value: a.id, label: `${a.code} · ${a.name}` }))]);
</script>

<template>
    <Head :title="t('Chart of accounts')" />
    <AdminLayout :title="t('Chart of accounts')">
        <UiPageHeader :title="t('Chart of accounts')" :description="t('Built on the Iraqi unified accounting system. Sales, purchases and payments post here by themselves.')">
            <UiButton v-if="can('accounting.manage')" icon="plus" @click="edit()">{{ t('New account') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable :clickable="can('accounting.manage')" :rows="accounts" :columns="[{ key: 'code', label: t('Code') }, { key: 'name', label: t('Account') }, { key: 'type', label: t('Type') }, { key: 'balance', label: t('Balance'), align: 'end' }]" @row-click="edit">
                <template #cell-code="{ row }"><span class="num" :class="{ 'font-semibold': row.is_group }">{{ row.code }}</span></template>
                <template #cell-name="{ row }">
                    <span :style="{ paddingInlineStart: `${row.depth * 1.25}rem` }" :class="[row.is_group ? 'font-semibold' : '', row.is_active ? '' : 'text-muted line-through']">{{ row.name }}</span>
                    <UiBadge v-if="row.key" tone="info" class="ms-2">{{ t('automatic') }}</UiBadge>
                </template>
                <template #cell-type="{ row }"><span class="text-muted">{{ typeLabel[row.type] }}</span></template>
                <template #cell-balance="{ row }">
                    <a v-if="row.debit || row.credit" :href="route('admin.accounting.journal', { account: row.id })" class="num hover:underline" :class="{ 'font-semibold': row.is_group }" @click.stop>{{ money(row.balance) }}</a>
                    <span v-else class="text-muted">—</span>
                </template>
            </UiTable>
        </UiCard>

        <UiModal v-model="open" :title="editing ? `${editing.code} · ${editing.name}` : t('New account')">
            <form id="account-form" class="space-y-4" @submit.prevent="save">
                <div class="grid grid-cols-3 gap-3">
                    <UiInput v-model="form.code" dir="ltr" :label="t('Code')" :error="form.errors.code" />
                    <UiInput v-model="form.name" class="col-span-2" :label="t('Name')" :error="form.errors.name" />
                </div>
                <UiSelect v-model="form.type" :label="t('Type')" :options="types.map((v) => ({ value: v, label: typeLabel[v] }))" :error="form.errors.type" />
                <UiSelect v-model="form.parent_id" :label="t('Under')" :options="parents" :error="form.errors.parent_id" />
                <label v-if="editing" class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" /> {{ t('Active') }}</label>
                <p v-if="editing?.key" class="text-sm text-muted">{{ t('Automatic entries post to this account. Renaming or recoding it is fine.') }}</p>
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="account-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
