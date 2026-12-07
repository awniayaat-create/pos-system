<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiModal, UiPageHeader, UiSelect, UiStatCard } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ banks: Array, accountId: Number, lines: Array, open: Array, totals: Object });
const { t } = useTrans();
const { money } = useMoney();

const account = ref(props.accountId);
const pick = () => router.get(route('admin.accounting.bank'), { account: account.value }, { preserveState: true, replace: true });
const importOpen = ref(false);
const form = useForm({ account_id: props.accountId, csv: '' });
function readFile(e) {
    const file = e.target.files[0];
    if (file) file.text().then((text) => (form.csv = text));
}
const doImport = () => form.post(route('admin.accounting.bank.import'), { preserveScroll: true, onSuccess: () => (importOpen.value = false) });
const auto = () => router.post(route('admin.accounting.bank.auto'), { account_id: props.accountId }, { preserveScroll: true });

const matching = ref(null);
const candidates = computed(() => (matching.value ? props.open.filter((j) => j.amount === matching.value.amount) : []));
const match = (line, id) => router.put(route('admin.accounting.bank.match', line.id), { journal_line_id: id }, { preserveScroll: true, onSuccess: () => (matching.value = null) });
const remove = (line) => confirm(t('Delete this statement line?')) && router.delete(route('admin.accounting.bank.destroy', line.id), { preserveScroll: true });
</script>

<template>
    <Head :title="t('Bank reconciliation')" />
    <AdminLayout :title="t('Bank reconciliation')">
        <UiPageHeader :title="t('Bank reconciliation')" :description="t('Bring in the bank statement and match each line with the books. What is left unmatched needs a look.')">
            <UiButton variant="secondary" icon="refresh-cw" @click="auto">{{ t('Match automatically') }}</UiButton>
            <UiButton icon="file-down" @click="form.account_id = accountId; importOpen = true">{{ t('Import statement') }}</UiButton>
        </UiPageHeader>
        <div class="mb-4 flex items-end gap-3">
            <UiSelect v-model="account" class="w-80" :label="t('Account')" :options="banks.map((b) => ({ value: b.id, label: `${b.code} · ${b.name}` }))" @change="pick" />
        </div>
        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Balance in the books')" :value="money(totals.book)" icon="book-text" />
            <UiStatCard :label="t('Balance on the statement')" :value="money(totals.statement)" icon="landmark" />
            <UiStatCard :label="t('Unmatched lines')" :value="totals.unmatched" icon="triangle-alert" :tone="totals.unmatched ? 'warning' : 'success'" />
        </div>
        <UiCard :padded="false">
            <table class="w-full text-sm">
                <thead><tr class="border-b border-line text-muted"><th class="px-4 py-3 text-start font-medium">{{ t('Date') }}</th><th class="px-4 py-3 text-start font-medium">{{ t('Description') }}</th><th class="px-4 py-3 text-end font-medium">{{ t('Amount') }}</th><th class="px-4 py-3 text-start font-medium">{{ t('In the books') }}</th><th /></tr></thead>
                <tbody>
                    <tr v-for="l in lines" :key="l.id" class="border-b border-line/60">
                        <td class="num px-4 py-2">{{ l.date }}</td>
                        <td class="px-4 py-2">{{ l.description }}<span v-if="l.reference" class="num text-muted"> · {{ l.reference }}</span></td>
                        <td class="num px-4 py-2 text-end" :class="l.amount < 0 ? 'text-danger' : ''">{{ money(l.amount) }}</td>
                        <td class="px-4 py-2">
                            <span v-if="l.match" class="inline-flex items-center gap-2"><UiBadge tone="success">{{ l.match.number }}</UiBadge><span class="text-muted">{{ l.match.memo }}</span><button type="button" class="text-xs text-muted hover:text-danger" @click="match(l, null)">{{ t('Unmatch') }}</button></span>
                            <UiButton v-else size="sm" variant="secondary" @click="matching = l">{{ t('Match') }}</UiButton>
                        </td>
                        <td class="px-4 py-2 text-end"><button type="button" class="text-xs text-muted hover:text-danger" @click="remove(l)">{{ t('Delete') }}</button></td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-if="!lines.length" icon="landmark" :title="t('No statement lines yet')" :description="t('Export the statement from your bank as CSV (date, description, amount) and import it here.')" />
        </UiCard>

        <UiModal v-model="importOpen" :title="t('Import statement')">
            <form id="import-form" class="space-y-4" @submit.prevent="doImport">
                <input type="file" accept=".csv,text/csv,text/plain" class="text-sm" @change="readFile" />
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ t('Or paste the lines: date, description, amount, reference') }}</span>
                    <textarea v-model="form.csv" rows="8" dir="ltr" class="ui-field num h-auto py-2" placeholder="2026-12-01, Deposit, 1500000, TRX-1" />
                    <span v-if="form.errors.csv" class="mt-1 block text-sm text-danger">{{ form.errors.csv }}</span>
                </label>
                <p class="text-sm text-muted">{{ t('Money out is negative. Lines that match one book line with the same amount within five days are matched at once.') }}</p>
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="importOpen = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="import-form" :disabled="!form.csv.trim()" :loading="form.processing">{{ t('Import') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :model-value="!!matching" :title="t('Match')" @update:model-value="(v) => !v && (matching = null)">
            <p v-if="matching" class="num mb-3 text-sm text-muted">{{ matching.date }} · {{ matching.description }} · {{ money(matching.amount) }}</p>
            <ul v-if="candidates.length" class="divide-y divide-line rounded-control border border-line">
                <li v-for="j in candidates" :key="j.id"><button type="button" class="flex w-full gap-3 px-3 py-2 text-start hover:bg-ink/5" @click="match(matching, j.id)"><span class="num text-muted">{{ j.date }}</span><span class="num">{{ j.number }}</span><span class="flex-1">{{ j.memo }}</span></button></li>
            </ul>
            <p v-else class="text-sm text-muted">{{ t('No book line has this amount. Post an entry for it (bank fee, transfer…) first.') }}</p>
        </UiModal>
    </AdminLayout>
</template>
