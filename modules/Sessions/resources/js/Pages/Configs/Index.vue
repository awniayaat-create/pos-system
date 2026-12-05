<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ configs: Array, paymentMethods: Array });
const { t } = useTrans();
const open = ref(false);
const editing = ref(null);
const form = useForm({ name: '', code: '', is_active: true, receipt_header: '', receipt_footer: '', payment_method_ids: [] });

function edit(c = null) {
    editing.value = c;
    form.clearErrors();
    Object.assign(form, {
        name: c?.name ?? '',
        code: c?.code ?? `C${String(props.configs.length + 1).padStart(2, '0')}`,
        is_active: c?.is_active ?? true,
        receipt_header: c?.receipt_header ?? '',
        receipt_footer: c?.receipt_footer ?? '',
        payment_method_ids: c?.payment_method_ids ?? props.paymentMethods.map((m) => m.id),
    });
    open.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(route('admin.pos-configs.update', editing.value.id), opts) : form.post(route('admin.pos-configs.store'), opts);
}
</script>

<template>
    <Head :title="t('Registers')" />
    <AdminLayout :title="t('Registers')">
        <UiPageHeader :title="t('Registers')" :description="t('Each register is a cash desk with its own sessions and drawer.')">
            <UiButton icon="plus" @click="edit()">{{ t('New register') }}</UiButton>
        </UiPageHeader>
        <UiCard v-if="!configs.length"><UiEmptyState icon="monitor-smartphone" :title="t('No registers yet')" :description="t('Create a register to start selling.')"><UiButton icon="plus" @click="edit()">{{ t('New register') }}</UiButton></UiEmptyState></UiCard>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <button v-for="c in configs" :key="c.id" type="button" class="text-start" @click="edit(c)">
                <UiCard class="h-full transition hover:border-primary/50">
                    <div class="flex items-start gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-control bg-primary/10 text-primary"><UiIcon name="monitor-smartphone" /></span>
                        <div class="flex-1">
                            <p class="font-semibold">{{ c.name }}</p>
                            <p class="num text-xs text-muted">{{ c.code }}</p>
                        </div>
                        <UiBadge v-if="!c.is_active">{{ t('Inactive') }}</UiBadge>
                    </div>
                    <p class="mt-4 text-sm" :class="c.open_session ? 'text-success' : 'text-muted'">
                        {{ c.open_session ? `${t('Open')} · ${c.open_session.name} · ${c.open_session.opened_by}` : t('Closed') }}
                    </p>
                </UiCard>
            </button>
        </div>

        <UiModal v-model="open" :title="editing ? t('Edit register') : t('New register')">
            <form id="cfg-form" class="space-y-4" @submit.prevent="save">
                <div class="grid grid-cols-3 gap-4">
                    <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required class="col-span-2" />
                    <UiInput v-model="form.code" :label="t('Code')" :error="form.errors.code" required />
                </div>
                <div>
                    <p class="ui-label">{{ t('Payment methods') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="m in paymentMethods" :key="m.id" class="flex cursor-pointer items-center gap-2 rounded-control border border-line px-3 py-2 text-sm">
                            <input v-model="form.payment_method_ids" type="checkbox" :value="m.id" class="rounded border-line text-primary focus:ring-primary" /> {{ m.name }}
                        </label>
                    </div>
                </div>
                <div>
                    <label class="ui-label">{{ t('Receipt header') }}</label>
                    <textarea v-model="form.receipt_header" rows="2" class="ui-field" />
                </div>
                <div>
                    <label class="ui-label">{{ t('Receipt footer') }}</label>
                    <textarea v-model="form.receipt_footer" rows="2" class="ui-field" :placeholder="t('Thank you for your visit')" />
                </div>
                <UiToggle v-model="form.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="cfg-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
