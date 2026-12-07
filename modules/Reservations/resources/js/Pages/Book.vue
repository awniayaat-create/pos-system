<script setup>
import { computed } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { UiButton, UiIcon, UiInput } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { statusTone, useStatusLabels } from '../status';

/** The customer's booking page (on the phone): ask for a table, then follow the booking. */
const props = defineProps({ shop: String, maxParty: Number, today: String, booking: Object });
const { t } = useTrans();
const labels = useStatusLabels();
const form = useForm({ name: '', phone: '', party_size: 2, date: props.today, time: '20:00', occasion: '', note: '' });
const submit = () => form.post(route('reservations.book.store'));
const cancel = () => confirm(t('Cancel your booking?')) && router.post(route('reservations.cancel', props.booking.token));
const tone = computed(() => ({ warning: 'bg-warning/15 text-warning', primary: 'bg-primary/15 text-primary', success: 'bg-success/15 text-success', danger: 'bg-danger/15 text-danger', neutral: 'bg-ink/5 text-muted' })[statusTone[props.booking?.status] ?? 'neutral']);
</script>

<template>
    <Head :title="`${t('Book a table')} · ${shop}`" />
    <div class="min-h-screen bg-surface-2 px-4 py-8">
        <div class="mx-auto max-w-md">
            <div class="mb-6 text-center">
                <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-primary text-primary-fg"><UiIcon name="calendar-check" :size="28" /></div>
                <h1 class="text-2xl font-bold">{{ shop }}</h1>
                <p class="text-muted">{{ t('Book a table') }}</p>
            </div>

            <div v-if="booking" class="space-y-4 rounded-card bg-surface p-6 shadow-card">
                <p class="text-center"><span class="rounded-full px-3 py-1 text-sm font-semibold" :class="tone">{{ labels[booking.status] }}</span></p>
                <p class="text-center text-lg font-semibold">{{ booking.name }}</p>
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-control bg-surface-2 p-3"><p class="text-xs text-muted">{{ t('Date') }}</p><p class="num font-semibold">{{ booking.date }}</p></div>
                    <div class="rounded-control bg-surface-2 p-3"><p class="text-xs text-muted">{{ t('Time') }}</p><p class="num font-semibold">{{ booking.time }}</p></div>
                    <div class="rounded-control bg-surface-2 p-3"><p class="text-xs text-muted">{{ t('Guests') }}</p><p class="num font-semibold">{{ booking.party_size }}</p></div>
                </div>
                <p v-if="booking.status === 'booked'" class="text-center text-sm text-muted">{{ t('We have your request. The restaurant will confirm it on WhatsApp.') }}</p>
                <UiButton v-if="['booked', 'confirmed'].includes(booking.status)" variant="secondary" class="w-full" @click="cancel">{{ t('Cancel booking') }}</UiButton>
            </div>

            <form v-else class="space-y-4 rounded-card bg-surface p-6 shadow-card" @submit.prevent="submit">
                <UiInput v-model="form.name" :label="t('Name')" autocomplete="name" :error="form.errors.name" />
                <UiInput v-model="form.phone" dir="ltr" inputmode="tel" autocomplete="tel" :label="t('Phone (WhatsApp)')" placeholder="07xx xxx xxxx" :error="form.errors.phone" />
                <div class="grid grid-cols-2 gap-3">
                    <UiInput v-model="form.date" type="date" :min="today" :label="t('Date')" :error="form.errors.date" />
                    <UiInput v-model="form.time" type="time" :label="t('Time')" :error="form.errors.time" />
                </div>
                <div>
                    <p class="mb-1 text-sm font-medium">{{ t('Guests') }}</p>
                    <div class="flex items-center gap-3">
                        <UiButton variant="secondary" icon="minus" :disabled="form.party_size <= 1" @click="form.party_size--" />
                        <span class="num w-10 text-center text-xl font-bold">{{ form.party_size }}</span>
                        <UiButton variant="secondary" icon="plus" :disabled="form.party_size >= maxParty" @click="form.party_size++" />
                    </div>
                    <p v-if="form.errors.party_size" class="mt-1 text-sm text-danger">{{ form.errors.party_size }}</p>
                </div>
                <UiInput v-model="form.occasion" :label="t('Occasion (optional)')" :placeholder="t('Birthday, engagement, company dinner…')" />
                <UiInput v-model="form.note" :label="t('Note (optional)')" />
                <UiButton type="submit" size="lg" class="w-full" :loading="form.processing">{{ t('Send booking request') }}</UiButton>
            </form>
        </div>
    </div>
</template>
