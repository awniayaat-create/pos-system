<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiIcon, UiPageHeader } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ status: Object, installation: String, canManage: Boolean, contact: Object, plans: Object, free: Object });
const { t } = useTrans();
const { money } = useMoney();
const form = useForm({ code: '' });
const save = () => form.post(route('subscription.store'), { preserveScroll: true, onSuccess: () => form.reset() });

const tone = computed(() => ({ free: 'success', active: 'success', trial: 'info', grace: 'warning', expired: 'danger' })[props.status.state] ?? 'neutral');
const label = computed(() => ({ free: 'Free plan', active: 'Active', trial: 'Free trial', grace: 'Ended: renew now', expired: 'Stopped' })[props.status.state] ?? props.status.state);
const planName = (p) => ({ free: 'Free plan', trial: 'Free trial', basic: 'Basic', pro: 'Pro', chain: 'Chain' })[p] ?? p;
</script>

<template>
    <Head :title="t('Subscription')" />
    <AdminLayout :title="t('Subscription')">
        <UiPageHeader :title="t('Subscription')" :description="t('This copy of Nuqta POS, how long it runs, and where to renew it.')" />
        <div class="grid gap-6 lg:grid-cols-[3fr_2fr]">
            <UiCard>
                <div class="flex flex-wrap items-center gap-3">
                    <UiBadge :tone="tone" data-test="state">{{ t(label) }}</UiBadge>
                    <span class="text-sm text-muted">{{ t(planName(status.plan)) }}<template v-if="status.shop"> · {{ status.shop }}</template></span>
                </div>
                <template v-if="status.state === 'free'">
                    <p class="mt-4 text-3xl font-bold">{{ t('Sell for free, for as long as you like') }}</p>
                    <p class="mt-1 text-sm text-muted">{{ t(':n registers at a time', { n: status.registers }) }}</p>
                    <p class="mt-4 text-sm">{{ t('A subscription opens more registers, staff permissions and hours, purchasing, accounting and invoices, recipes, branches, price lists, loyalty, self-ordering, bookings and the store map. What you had in them is kept.') }}</p>
                </template>
                <p v-if="status.state !== 'free'" class="mt-4 text-3xl font-bold">
                    <template v-if="status.days_left >= 0">{{ t(':n days left', { n: status.days_left }) }}</template>
                    <template v-else>{{ t('Ended :n days ago', { n: -status.days_left }) }}</template>
                </p>
                <p v-if="status.until" class="mt-1 text-sm text-muted">{{ t('Until') }} <span class="num" dir="ltr">{{ status.until }}</span><template v-if="status.registers"> · {{ t(':n registers at a time', { n: status.registers }) }}</template></p>
                <p v-if="status.state === 'expired'" class="mt-4 flex items-start gap-2 rounded-card bg-danger/10 p-3 text-sm text-danger">
                    <UiIcon name="lock" :size="16" class="mt-0.5 shrink-0" /> {{ t('Selling is stopped. Sales already made on the tills are kept and still arrive. Type a new code to carry on.') }}
                </p>

                <form v-if="canManage" class="mt-6 space-y-3" @submit.prevent="save">
                    <label class="ui-label" for="code">{{ t('Subscription code') }}</label>
                    <textarea id="code" v-model="form.code" rows="3" dir="ltr" class="ui-field font-mono text-xs" placeholder="NQ1.…" />
                    <p v-if="form.errors.code" class="text-sm text-danger">{{ form.errors.code }}</p>
                    <div class="flex justify-end"><UiButton type="submit" icon="key-round" :loading="form.processing">{{ t('Renew') }}</UiButton></div>
                </form>
            </UiCard>
            <div class="space-y-6">
                <UiCard>
                    <h2 class="mb-2 font-semibold">{{ t('Renew the subscription') }}</h2>
                    <p class="text-sm text-muted">{{ t('Send us this installation number; we send back a code to paste here.') }}</p>
                    <p class="num mt-3 rounded-control bg-surface-2 px-3 py-2 text-center font-mono" dir="ltr">{{ installation }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a v-if="contact.whatsapp" :href="contact.whatsapp" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-control bg-success px-3 py-2 text-sm font-medium text-white"><UiIcon name="message-circle" :size="16" /> {{ t('WhatsApp') }}</a>
                        <a v-if="contact.url" :href="contact.url" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-control border border-line px-3 py-2 text-sm">{{ t('Website') }}</a>
                    </div>
                </UiCard>
                <UiCard>
                    <h2 class="mb-3 font-semibold">{{ t('Plans') }}</h2>
                    <ul class="divide-y divide-line text-sm">
                        <li v-if="free" class="flex items-center justify-between py-2"><span>{{ t('Free plan') }} <span class="text-muted">· {{ t(':n registers at a time', { n: free.registers }) }}</span></span><span class="num font-semibold">{{ money(0) }}</span></li>
                        <li v-for="(p, key) in plans" :key="key" class="flex items-center justify-between py-2">
                            <span>{{ t(planName(key)) }} <span class="text-muted">· {{ p.registers ? t(':n registers at a time', { n: p.registers }) : t('Any number of registers') }}</span></span>
                            <span class="num font-semibold">{{ money(p.price) }} <span class="text-xs font-normal text-muted">/ {{ t('Month') }}</span></span>
                        </li>
                    </ul>
                </UiCard>
            </div>
        </div>
    </AdminLayout>
</template>
