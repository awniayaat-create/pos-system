<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { UiBadge, UiButton, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/** A seller's menu from an Excel file: first what it would change, then the change. */
const seller = defineModel({ type: Object, default: null });
const emit = defineEmits(['done']);
const { t } = useTrans();
const { money } = useMoney();
const file = ref(null);
const result = ref(null);
const error = ref('');
const busy = ref(false);
watch(seller, () => ((file.value = result.value = null), (error.value = '')));
const states = computed(() => ({ new: [t('New'), 'success'], changed: [t('Changed'), 'warning'], same: [t('No change'), 'neutral'], error: [t('Problem'), 'danger'] }));
const good = computed(() => (result.value ? result.value.counts.new + result.value.counts.changed : 0));

async function send(save) {
    busy.value = true;
    error.value = '';
    const form = new FormData();
    form.append('file', file.value);
    form.append('save', save ? 1 : 0);
    try {
        const { data } = await axios.post(route('admin.market.sellers.import', seller.value.id), form);
        if (save) {
            seller.value = null;
            emit('done');
        } else result.value = data;
    } catch (e) {
        error.value = Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? e.response?.data?.message ?? t('Something went wrong. Try again.');
    } finally {
        busy.value = false;
    }
}
function pick(event) {
    file.value = event.target.files[0] ?? null;
    result.value = null;
    if (file.value) send(false);
}
</script>

<template>
    <UiModal :model-value="!!seller" size="lg" :title="`${t('Menu from Excel')} · ${seller?.name ?? ''}`" @update:model-value="seller = null">
        <div class="space-y-4 text-sm">
            <p class="text-muted">{{ t('One row per item: section, item, description, price, sizes. Items with the same name take the new price; nothing is deleted.') }}</p>
            <div class="flex flex-wrap items-center gap-3">
                <a :href="route('market.menu-template')" class="font-medium text-primary">{{ t('Download the empty file') }}</a>
                <input type="file" accept=".xlsx,.csv" class="text-sm" :aria-label="t('Menu from Excel')" @change="pick" />
            </div>
            <p v-if="error" class="rounded-control bg-danger/10 px-4 py-3 text-danger">{{ error }}</p>
            <template v-if="result">
                <div class="flex flex-wrap gap-2"><UiBadge v-for="(n, s) in result.counts" v-show="n" :key="s" :tone="states[s][1]">{{ states[s][0] }} <span class="num">{{ n }}</span></UiBadge></div>
                <ul class="max-h-80 divide-y divide-line overflow-y-auto rounded-control border border-line">
                    <li v-for="r in result.rows" :key="r.line" class="flex items-center gap-3 px-4 py-2">
                        <span class="num w-8 text-muted">{{ r.line }}</span>
                        <div class="min-w-0 flex-1"><p class="truncate font-medium">{{ r.name || '—' }}</p><p class="text-xs" :class="r.error ? 'text-danger' : 'text-muted'">{{ r.error ?? r.section }}</p></div>
                        <span v-if="!r.error" class="num">{{ money(r.price) }}</span>
                        <UiBadge :tone="states[r.state][1]">{{ states[r.state][0] }}</UiBadge>
                    </li>
                </ul>
            </template>
        </div>
        <template #footer>
            <UiButton icon="check" :loading="busy" :disabled="!good" @click="send(true)">{{ t('Add :count items to the menu', { count: good }) }}</UiButton>
        </template>
    </UiModal>
</template>
