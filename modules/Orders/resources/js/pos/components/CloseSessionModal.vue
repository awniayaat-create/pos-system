<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { UiButton, UiInput, UiModal } from '@/ui/components';
import SessionReport from '@modules/Sessions/resources/js/Components/SessionReport.vue';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import { toMajor } from '@/pos-app/engine/money';
import { usePos } from '../store';

const open = defineModel({ type: Boolean });
const emit = defineEmits(['closed']);
const pos = usePos();
const { t } = useTrans();
const { money, currency } = useMoney();
const report = ref(null);
const counts = ref({});
const manual = ref(null);
const reason = ref('');
const error = ref('');
const busy = ref(false);
const zReport = ref(null);
const devicesBlocking = ref(false);
const { can } = useCan();

watch(open, async (v) => {
    if (!v) return;
    Object.assign({ report: null, error: '', reason: '' });
    zReport.value = null;
    counts.value = {};
    manual.value = null;
    error.value = '';
    devicesBlocking.value = false;
    await pos.sync();
    try {
        const { data } = await axios.get(route('pos.sessions.report', pos.session.id));
        report.value = data;
    } catch {
        open.value = false;
        window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: t('Closing the register needs the server. Check the connection.') } }));
    }
});

const dec = () => currency().decimals;
const counted = computed(() => manual.value !== null && manual.value !== '' ? Math.round(parseFloat(manual.value) * 10 ** dec()) : (pos.settings.denominations ?? []).reduce((s, d) => s + d * 10 ** dec() * (Number(counts.value[d]) || 0), 0));
const difference = computed(() => (report.value ? counted.value - report.value.cash.expected : 0));

async function close(force = false) {
    busy.value = true;
    error.value = '';
    try {
        zReport.value = await pos.closeSession(toMajor(counted.value, dec()), reason.value || null, force);
    } catch (e) {
        devicesBlocking.value = !!e.response?.data?.errors?.devices;
        error.value = e.message === 'pending' ? t('Some orders are not synced yet. Check the connection and try again.') : (e.response?.data?.message ?? t('Could not close the session.'));
    } finally {
        busy.value = false;
    }
}
function finish() {
    open.value = false;
    emit('closed');
}
</script>

<template>
    <UiModal v-model="open" :title="zReport ? t('Z report') : t('Close the register')" size="xl" :dismissable="!zReport">
        <div v-if="zReport" id="z-report"><SessionReport :report="zReport" /></div>
        <div v-else-if="report" class="grid gap-6 md:grid-cols-2">
            <SessionReport :report="report" />
            <div class="space-y-4">
                <p class="font-semibold">{{ t('Count the drawer') }}</p>
                <div class="grid grid-cols-2 gap-2">
                    <label v-for="d in pos.settings.denominations" :key="d" class="flex items-center gap-2 rounded-control border border-line px-3 py-2">
                        <span class="num w-16 text-sm font-medium">{{ d.toLocaleString('en') }}</span>
                        <span class="text-muted">×</span>
                        <input v-model="counts[d]" type="number" min="0" inputmode="numeric" class="ui-field num h-9 text-end" @input="manual = null" />
                    </label>
                </div>
                <UiInput v-model="manual" inputmode="decimal" :label="t('Or type the total counted')" />
                <div class="rounded-control bg-surface-2 p-3 text-sm">
                    <div class="flex justify-between"><span>{{ t('Expected in drawer') }}</span><span class="num">{{ money(report.cash.expected) }}</span></div>
                    <div class="flex justify-between"><span>{{ t('Counted') }}</span><span class="num">{{ money(counted) }}</span></div>
                    <div class="flex justify-between font-semibold" :class="difference === 0 ? 'text-success' : 'text-danger'"><span>{{ t('Difference') }}</span><span class="num">{{ money(difference) }}</span></div>
                </div>
                <div v-if="difference !== 0">
                    <label class="ui-label">{{ t('Reason for the difference') }}</label>
                    <textarea v-model="reason" rows="2" class="ui-field" />
                </div>
                <p v-if="error" class="text-sm text-danger">{{ error }}</p>
                <div v-if="devicesBlocking && can('sessions.force_close')" class="rounded-control border border-warning/40 bg-warning/10 p-3 text-sm">
                    <p class="mb-2">{{ t('Closing now leaves the orders still on those devices out of this Z report; the server will refuse them later.') }}</p>
                    <UiButton size="sm" variant="danger" :loading="busy" @click="close(true)">{{ t('Close anyway') }}</UiButton>
                </div>
            </div>
        </div>
        <p v-else class="py-10 text-center text-muted">{{ t('Loading…') }}</p>
        <template #footer>
            <template v-if="zReport">
                <UiButton variant="secondary" icon="printer" onclick="window.print()">{{ t('Print') }}</UiButton>
                <UiButton @click="finish">{{ t('Done') }}</UiButton>
            </template>
            <template v-else>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton variant="danger" icon="lock" :loading="busy" :disabled="!report" @click="close()">{{ t('Close session') }}</UiButton>
            </template>
        </template>
    </UiModal>
</template>
