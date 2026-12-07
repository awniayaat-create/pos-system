<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { changeStatus, statusTone, useStatusLabels } from '../status';

const props = defineProps({ date: String, tables: Array, reservations: Array, upcoming: Object, duration: Number, bookUrl: String });
const { t } = useTrans();
const { money, major } = useMoney();
const labels = useStatusLabels();

const day = ref(props.date);
const go = (d) => router.get(route('admin.reservations.index'), { date: d }, { preserveState: true, replace: true });
function shift(n) {
    const d = new Date(`${props.date}T12:00:00`);
    d.setDate(d.getDate() + n);
    go(d.toISOString().slice(0, 10));
}

// timeline: 10:00 to 24:00, one column per half hour
const startHour = 10;
const slots = Array.from({ length: 28 }, (_, i) => startHour * 60 + i * 30);
const hhmm = (m) => `${String(Math.floor(m / 60) % 24).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
const minutes = (time) => {
    const [h, m] = time.split(':').map(Number);
    return h * 60 + m;
};
const active = computed(() => props.reservations.filter((r) => !['cancelled', 'no_show'].includes(r.status)));
const bar = (r) => ({ gridColumnStart: Math.max(1, Math.floor((minutes(r.time) - startHour * 60) / 30) + 1), gridColumnEnd: `span ${Math.max(1, Math.ceil(r.duration / 30))}` });
const unassigned = computed(() => active.value.filter((r) => !r.table_id));
const guests = computed(() => active.value.reduce((s, r) => s + r.party_size, 0));

const open = ref(false);
const editing = ref(null);
const blank = (preset = {}) => ({ name: '', phone: '', party_size: 2, date: props.date, time: '20:00', duration: props.duration, table_id: null, source: 'phone', occasion: '', deposit: '', note: '', ...preset });
const form = useForm(blank());
function edit(r = null, preset = {}) {
    editing.value = r;
    form.clearErrors();
    Object.assign(form, r
        ? { name: r.name, phone: r.phone ?? '', party_size: r.party_size, date: r.date, time: r.time, duration: r.duration, table_id: r.table_id, source: r.source === 'online' ? 'phone' : r.source, occasion: r.occasion ?? '', deposit: r.deposit ? String(major(r.deposit)) : '', note: r.note ?? '' }
        : blank(preset));
    open.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(route('admin.reservations.update', editing.value.id), opts) : form.post(route('admin.reservations.store'), opts);
}
async function status(r, s) {
    await changeStatus(r.id, s);
    open.value = false;
    router.reload({ only: ['reservations', 'upcoming'] });
}
const copyLink = () => navigator.clipboard?.writeText(props.bookUrl);
const tableOptions = computed(() => [{ value: null, label: t('Choose later') }, ...props.tables.map((x) => ({ value: x.id, label: `${x.name} · ${x.seats} ${t('seats')}${x.floor ? ` · ${x.floor}` : ''}` }))]);
const sources = computed(() => [{ value: 'phone', label: t('Phone call') }, { value: 'whatsapp', label: 'WhatsApp' }, { value: 'walk_in', label: t('Walk-in') }]);
</script>

<template>
    <Head :title="t('Reservations')" />
    <AdminLayout :title="t('Reservations')">
        <UiPageHeader :title="t('Reservations')" :description="t('Bookings by table and time. Confirming sends the customer a WhatsApp message.')">
            <UiButton v-if="bookUrl" variant="secondary" icon="copy" @click="copyLink">{{ t('Copy booking link') }}</UiButton>
            <UiButton icon="plus" @click="edit()">{{ t('New booking') }}</UiButton>
        </UiPageHeader>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <UiButton variant="secondary" @click="shift(-1)">{{ t('Previous day') }}</UiButton>
            <UiInput v-model="day" type="date" class="w-44" @change="go(day)" />
            <UiButton variant="secondary" @click="shift(1)">{{ t('Next day') }}</UiButton>
            <span class="ms-3 text-sm text-muted">{{ active.length }} {{ t('bookings') }} · {{ guests }} {{ t('guests') }}</span>
            <span v-if="upcoming?.n" class="ms-auto text-sm text-muted">{{ t('Coming days') }}: {{ upcoming.n }} {{ t('bookings') }}</span>
        </div>

        <UiCard :padded="false" class="mb-6 overflow-x-auto">
            <div class="min-w-[1100px]" dir="ltr">
                <div class="grid border-b border-line text-xs text-muted" style="grid-template-columns: 9rem repeat(28, minmax(0, 1fr))">
                    <div class="px-3 py-2" dir="auto">{{ t('Table') }}</div>
                    <div v-for="(s, i) in slots" :key="s" class="num border-s border-line/60 py-2 text-center">{{ i % 2 === 0 ? hhmm(s) : '' }}</div>
                </div>
                <div v-for="table in tables" :key="table.id" class="grid border-b border-line/60" style="grid-template-columns: 9rem 1fr">
                    <div class="px-3 py-2 text-sm" dir="auto"><span class="font-medium">{{ table.name }}</span> <span class="text-xs text-muted">· {{ table.seats }}</span></div>
                    <div class="grid min-h-11 py-1" style="grid-template-columns: repeat(28, minmax(0, 1fr))">
                        <button v-for="s in slots" :key="s" type="button" class="border-s border-line/40 hover:bg-primary/5" :style="{ gridRow: 1, gridColumn: (s - startHour * 60) / 30 + 1 }" :title="hhmm(s)" @click="edit(null, { table_id: table.id, time: hhmm(s) })" />
                        <button
                            v-for="r in active.filter((x) => x.table_id === table.id)"
                            :key="r.id"
                            type="button"
                            dir="auto"
                            class="z-10 mx-0.5 truncate rounded-control px-2 text-start text-xs font-medium text-white"
                            :class="r.status === 'seated' ? 'bg-success' : r.status === 'confirmed' ? 'bg-primary' : 'bg-warning'"
                            :style="{ gridRow: 1, ...bar(r) }"
                            @click="edit(r)"
                        >
                            {{ r.time }} {{ r.name }} ({{ r.party_size }})
                        </button>
                    </div>
                </div>
                <UiEmptyState v-if="!tables.length" icon="armchair" :title="t('Add tables first')" :description="t('Bookings are made on the tables of Floors & tables.')" />
            </div>
        </UiCard>

        <UiCard :padded="false">
            <div v-for="r in reservations" :key="r.id" class="flex flex-wrap items-center gap-3 border-b border-line/60 px-4 py-3 last:border-0" data-test="booking">
                <span class="num w-14 font-semibold">{{ r.time }}</span>
                <button type="button" class="flex-1 text-start" @click="edit(r)">
                    <span class="font-medium">{{ r.name }}</span>
                    <span class="text-sm text-muted"> · {{ r.party_size }} {{ t('guests') }}<template v-if="r.table"> · {{ r.table }}</template><template v-if="r.occasion"> · {{ r.occasion }}</template></span>
                    <span v-if="r.phone" class="num block text-xs text-muted" dir="ltr">{{ r.phone }}</span>
                </button>
                <UiBadge v-if="!r.table_id && ['booked', 'confirmed'].includes(r.status)" tone="warning"><UiIcon name="armchair" :size="12" /> {{ t('No table yet') }}</UiBadge>
                <UiBadge v-if="r.deposit" tone="info">{{ t('Deposit') }} {{ money(r.deposit) }}</UiBadge>
                <UiBadge v-if="r.source === 'online'" tone="primary">{{ t('Online') }}</UiBadge>
                <UiBadge :tone="statusTone[r.status]">{{ labels[r.status] }}</UiBadge>
                <UiButton v-if="r.status === 'booked'" size="sm" variant="secondary" icon="check" @click="status(r, 'confirmed')">{{ t('Confirm') }}</UiButton>
                <UiButton v-if="['booked', 'confirmed'].includes(r.status)" size="sm" icon="armchair" @click="status(r, 'seated')">{{ t('Seat') }}</UiButton>
                <UiButton v-if="r.status === 'seated'" size="sm" variant="secondary" @click="status(r, 'completed')">{{ t('Left') }}</UiButton>
            </div>
            <UiEmptyState v-if="!reservations.length" icon="calendar-check" :title="t('No bookings on this day')" />
        </UiCard>
        <p v-if="unassigned.length" class="mt-3 text-sm text-warning">{{ unassigned.length }} {{ t('bookings have no table yet.') }}</p>

        <UiModal v-model="open" :title="editing ? editing.name : t('New booking')" size="lg">
            <form id="booking-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" />
                <UiInput v-model="form.phone" dir="ltr" inputmode="tel" :label="t('Phone')" placeholder="07xx xxx xxxx" :error="form.errors.phone" />
                <UiInput v-model="form.date" type="date" :label="t('Date')" :error="form.errors.date" />
                <div class="grid grid-cols-2 gap-2">
                    <UiInput v-model="form.time" type="time" :label="t('Time')" :error="form.errors.time" />
                    <UiInput v-model="form.party_size" type="number" min="1" :label="t('Guests')" :error="form.errors.party_size" />
                </div>
                <UiSelect v-model="form.table_id" :label="t('Table')" :options="tableOptions" :error="form.errors.table_id" />
                <UiInput v-model="form.duration" type="number" min="15" step="15" :label="t('Duration (minutes)')" :error="form.errors.duration" />
                <UiSelect v-model="form.source" :label="t('Booked by')" :options="sources" />
                <UiInput v-model="form.occasion" :label="t('Occasion')" :placeholder="t('Birthday, engagement, company dinner…')" />
                <UiInput v-model="form.deposit" inputmode="decimal" :label="t('Deposit')" :hint="t('Paid in advance, if any.')" />
                <UiInput v-model="form.note" :label="t('Note')" :placeholder="t('High chair, by the window…')" />
            </form>
            <template #footer>
                <template v-if="editing && ['booked', 'confirmed'].includes(editing.status)">
                    <UiButton variant="ghost" class="text-danger" @click="status(editing, 'cancelled')">{{ t('Cancel booking') }}</UiButton>
                    <UiButton variant="ghost" class="me-auto" @click="status(editing, 'no_show')">{{ t('No-show') }}</UiButton>
                </template>
                <UiButton variant="secondary" @click="open = false">{{ t('Close') }}</UiButton>
                <UiButton type="submit" form="booking-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
