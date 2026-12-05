<script setup>
import { computed, nextTick, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiInput, UiPageHeader, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';

const props = defineProps({ count: Object, lines: Array });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();
const editable = computed(() => props.count.state === 'draft' && can('stock.adjust'));
const form = useForm({ lines: props.lines.map((l) => ({ id: l.id, counted: l.counted ?? '' })), validate: false });
const byId = computed(() => new Map(props.lines.map((l) => [l.id, l])));
const filter = ref('');
const onlyDiff = ref(false);

const diff = (row) => (row.counted === '' || row.counted === null ? null : Math.round((parseFloat(row.counted) - parseFloat(byId.value.get(row.id).expected)) * 1000) / 1000);
const visible = computed(() => form.lines.filter((row) => {
    const line = byId.value.get(row.id);
    const term = filter.value.trim().toLowerCase();
    if (term && !line.name.toLowerCase().includes(term) && line.sku !== filter.value.trim() && !line.barcodes.some((b) => b.barcode === filter.value.trim())) return false;
    return !onlyDiff.value || (diff(row) ?? 0) !== 0;
}));
const counted = computed(() => form.lines.filter((r) => r.counted !== '' && r.counted !== null).length);
const value = computed(() => form.lines.reduce((s, r) => s + Math.round((diff(r) ?? 0) * byId.value.get(r.id).cost), 0));

// Scanning a barcode jumps to its line.
async function jump() {
    if (visible.value.length === 1) {
        await nextTick();
        document.getElementById(`count-${visible.value[0].id}`)?.focus();
    }
}
function save(validate) {
    if (validate && !confirm(t('Apply the differences to the stock? This cannot be undone.'))) return;
    form.validate = validate;
    form.transform((d) => ({ ...d, lines: d.lines.map((l) => ({ id: l.id, counted: l.counted === '' ? null : String(l.counted) })) })).put(route('admin.counts.update', props.count.id), { preserveScroll: true });
}
const states = { draft: ['In progress', 'warning'], done: ['Done', 'success'], cancelled: ['Cancelled', 'neutral'] };
</script>

<template>
    <Head :title="count.number" />
    <AdminLayout :title="count.number">
        <UiPageHeader :title="`${count.number} · ${count.location}`" :description="count.note">
            <Link :href="route('admin.counts.index')" class="text-sm text-muted hover:text-ink">{{ t('Stock counts') }}</Link>
            <UiBadge :tone="states[count.state][1]">{{ t(states[count.state][0]) }}</UiBadge>
        </UiPageHeader>

        <UiCard :padded="false">
            <div class="flex flex-wrap items-center gap-4 border-b border-line p-4">
                <UiInput v-model="filter" type="search" :placeholder="t('Search or scan')" class="min-w-64 flex-1" @keydown.enter.prevent="jump" />
                <UiToggle v-model="onlyDiff" :label="t('Only differences')" />
                <span class="text-sm text-muted">{{ counted }} / {{ form.lines.length }} {{ t('counted') }}</span>
                <span class="num text-sm font-medium" :class="value < 0 ? 'text-danger' : value > 0 ? 'text-success' : 'text-muted'">{{ money(value) }}</span>
            </div>
            <table class="w-full text-sm">
                <thead class="border-b border-line text-muted">
                    <tr>
                        <th class="px-4 py-2 text-start font-medium">{{ t('Product') }}</th>
                        <th class="w-28 px-2 py-2 text-end font-medium">{{ t('Expected') }}</th>
                        <th class="w-36 px-2 py-2 text-end font-medium">{{ t('Counted') }}</th>
                        <th class="w-28 px-4 py-2 text-end font-medium">{{ t('Difference') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="row in visible" :key="row.id">
                        <td class="px-4 py-2"><span class="font-medium">{{ byId.get(row.id).name }}</span> <span v-if="byId.get(row.id).sku" class="num text-xs text-muted">{{ byId.get(row.id).sku }}</span></td>
                        <td class="num px-2 py-2 text-end text-muted">{{ parseFloat(byId.get(row.id).expected) }}</td>
                        <td class="px-2 py-2"><input :id="`count-${row.id}`" v-model="row.counted" :disabled="!editable" inputmode="decimal" class="ui-field num h-9 text-end" /></td>
                        <td class="num px-4 py-2 text-end font-medium" :class="diff(row) < 0 ? 'text-danger' : diff(row) > 0 ? 'text-success' : 'text-muted'">{{ diff(row) === null ? '—' : (diff(row) > 0 ? '+' : '') + diff(row) }}</td>
                    </tr>
                </tbody>
            </table>
            <div v-if="editable" class="flex justify-end gap-2 border-t border-line p-4">
                <UiButton variant="ghost" class="me-auto text-danger" @click="router.post(route('admin.counts.cancel', count.id))">{{ t('Cancel count') }}</UiButton>
                <UiButton variant="secondary" icon="save" :loading="form.processing && !form.validate" @click="save(false)">{{ t('Save') }}</UiButton>
                <UiButton icon="check" :loading="form.processing && form.validate" @click="save(true)">{{ t('Apply to stock') }}</UiButton>
            </div>
        </UiCard>
    </AdminLayout>
</template>
