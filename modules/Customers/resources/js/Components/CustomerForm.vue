<script setup>
import { watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { UiButton, UiInput, UiModal, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const open = defineModel({ type: Boolean });
const props = defineProps({ customer: { type: Object, default: null } });
const { t } = useTrans();
const { major } = useMoney();
const form = useForm({ name: '', phone: '', email: '', address: '', tax_id: '', allow_credit: false, credit_limit: '0', notes: '', is_active: true });

watch(open, (v) => {
    if (!v) return;
    const c = props.customer;
    form.clearErrors();
    Object.assign(form, {
        name: c?.name ?? '', phone: c?.phone ?? '', email: c?.email ?? '', address: c?.address ?? '', tax_id: c?.tax_id ?? '',
        allow_credit: c?.allow_credit ?? false, credit_limit: c ? major(c.credit_limit) : '0', notes: c?.notes ?? '', is_active: c?.is_active ?? true,
    });
});

function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    props.customer ? form.put(route('admin.customers.update', props.customer.id), opts) : form.post(route('admin.customers.store'), opts);
}
function destroy() {
    if (confirm(t('Delete this customer?'))) router.delete(route('admin.customers.destroy', props.customer.id));
}
</script>

<template>
    <UiModal v-model="open" :title="customer ? t('Edit customer') : t('New customer')" size="lg">
        <form id="customer-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required class="sm:col-span-2" />
            <UiInput v-model="form.phone" :label="t('Phone')" :error="form.errors.phone" inputmode="tel" dir="ltr" />
            <UiInput v-model="form.email" type="email" :label="t('Email')" :error="form.errors.email" dir="ltr" />
            <UiInput v-model="form.address" :label="t('Address')" class="sm:col-span-2" />
            <UiInput v-model="form.tax_id" :label="t('Tax no.')" />
            <div />
            <div class="rounded-control border border-line p-3 sm:col-span-2">
                <UiToggle v-model="form.allow_credit" :label="t('Can buy on account')" />
                <UiInput v-if="form.allow_credit" v-model="form.credit_limit" inputmode="decimal" class="mt-3" :label="t('Credit limit')" :hint="t('0 means no limit')" :error="form.errors.credit_limit" />
            </div>
            <div class="sm:col-span-2">
                <label class="ui-label">{{ t('Notes') }}</label>
                <textarea v-model="form.notes" rows="2" class="ui-field" />
            </div>
            <UiToggle v-model="form.is_active" :label="t('Active')" />
        </form>
        <template #footer>
            <UiButton v-if="customer" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="destroy">{{ t('Delete') }}</UiButton>
            <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
            <UiButton type="submit" form="customer-form" :loading="form.processing">{{ t('Save') }}</UiButton>
        </template>
    </UiModal>
</template>
