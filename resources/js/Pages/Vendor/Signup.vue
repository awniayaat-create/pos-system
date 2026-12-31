<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { UiButton, UiIcon, UiMark, UiInput, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ plans: Array, trialDays: Number, contact: Object, done: Boolean });
const { t } = useTrans();
const { money } = useMoney();
const page = usePage();

const form = useForm({ shop: '', owner: '', phone: '', city: '', email: '', business: 'shop', plan: props.plans[0]?.key ?? 'basic', branches: 1, website: '' });
const submit = () => form.post(route('signup.store'), { preserveScroll: true });

const planName = (p) => ({ free: 'Free plan', basic: 'Basic', pro: 'Pro', chain: 'Chain' })[p] ?? p;
const businesses = [
    { value: 'shop', label: t('Shop') },
    { value: 'market', label: t('Supermarket') },
    { value: 'restaurant', label: t('Restaurant') },
    { value: 'cafe', label: t('Café') },
    { value: 'other', label: t('Other') },
];
const features = [
    { icon: 'wifi-off', title: 'Sells without internet', text: 'Sales are kept on the device and sent when the line is back.' },
    { icon: 'coins', title: 'Dinar and dollar', text: 'Daily rate, cash rounding to 250, ZainCash and Qi Card.' },
    { icon: 'utensils', title: 'Restaurants too', text: 'Tables, kitchen screen and a waiter app.' },
    { icon: 'message-circle', title: 'WhatsApp and SMS', text: 'Receipts and debt reminders to your customers.' },
];
const whatsapp = (phone) => 'https://wa.me/' + String(phone ?? '').replace(/\D/g, '').replace(/^0(?=7)/, '964');
const setLocale = (locale) => router.post(route('locale.update'), { locale }, { preserveScroll: true });
</script>

<template>
    <Head :title="t('Start with Nuqta POS')" />
    <div class="min-h-screen bg-bg">
        <header class="mx-auto flex max-w-5xl items-center justify-between px-4 py-5">
            <div class="flex items-center gap-2 font-semibold">
                <span class="flex h-10 w-10 items-center justify-center rounded-control bg-wall text-wall-fg"><UiMark :size="28" /></span>
                {{ page.props.app?.name }}
            </div>
            <div class="flex gap-1 text-sm">
                <button v-for="(l, key) in { ar: 'العربية', ckb: 'کوردی', en: 'English' }" :key="key" type="button" class="rounded px-2 py-1 text-muted hover:bg-surface-2" @click="setLocale(key)">{{ l }}</button>
            </div>
        </header>

        <main class="mx-auto grid max-w-5xl gap-8 px-4 pb-16 lg:grid-cols-[1fr_26rem]">
            <section class="pt-4">
                <h1 class="text-3xl font-bold leading-tight">{{ t('A point of sale made for Iraqi shops') }}</h1>
                <p class="mt-3 text-lg text-muted">{{ t('Try it free for :n days. No card needed: we call you and set it up with you.', { n: trialDays }) }}</p>
                <div class="mt-8 grid gap-4 sm:grid-cols-2">
                    <div v-for="f in features" :key="f.icon" class="rounded-card border border-line bg-surface p-4">
                        <UiIcon :name="f.icon" :size="20" class="text-primary" />
                        <p class="mt-2 font-semibold">{{ t(f.title) }}</p>
                        <p class="text-sm text-muted">{{ t(f.text) }}</p>
                    </div>
                </div>
                <div class="mt-8 grid gap-3 sm:grid-cols-3">
                    <div v-for="p in plans" :key="p.key" class="rounded-card border border-line bg-surface p-4 text-center">
                        <p class="font-semibold">{{ t(planName(p.key)) }}</p>
                        <p class="num mt-1 text-xl font-bold">{{ money(p.price) }}</p>
                        <p class="text-xs text-muted">{{ t('a month') }} · {{ p.registers ? t(':n registers at a time', { n: p.registers }) : t('Unlimited registers') }}</p>
                    </div>
                </div>
            </section>

            <section class="rounded-card border border-line bg-surface p-6 shadow-card">
                <div v-if="done" class="py-8 text-center" data-test="signup-done">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-success/10 text-success"><UiIcon name="circle-check" :size="28" /></span>
                    <h2 class="mt-4 text-xl font-semibold">{{ t('Thank you, we got your request') }}</h2>
                    <p class="mt-2 text-muted">{{ t('We will call you on WhatsApp within one working day to set up your shop.') }}</p>
                    <a v-if="contact.phone" :href="whatsapp(contact.phone)" target="_blank" rel="noopener" class="mt-6 inline-flex items-center gap-2 rounded-control bg-success px-4 py-2 font-medium text-white">
                        <UiIcon name="message-circle" :size="18" />{{ t('Message us on WhatsApp') }}
                    </a>
                </div>
                <form v-else class="space-y-4" data-test="signup-form" @submit.prevent="submit">
                    <h2 class="text-xl font-semibold">{{ t('Ask for your free trial') }}</h2>
                    <UiInput v-model="form.shop" :label="t('Shop name')" :error="form.errors.shop" required />
                    <UiInput v-model="form.owner" :label="t('Your name')" :error="form.errors.owner" required />
                    <UiInput v-model="form.phone" type="tel" dir="ltr" :label="t('WhatsApp number')" placeholder="07XX XXX XXXX" :error="form.errors.phone" required />
                    <div class="grid grid-cols-2 gap-3">
                        <UiInput v-model="form.city" :label="t('City')" :error="form.errors.city" />
                        <UiSelect v-model="form.business" :label="t('Business')" :options="businesses" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <UiSelect v-model="form.plan" :label="t('Plan')" :options="plans.map((p) => ({ value: p.key, label: t(planName(p.key)) }))" />
                        <UiInput v-model="form.branches" type="number" min="1" :label="t('Branches')" :error="form.errors.branches" />
                    </div>
                    <UiInput v-model="form.email" type="email" dir="ltr" :label="t('Email (optional)')" :error="form.errors.email" />
                    <input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true" />
                    <UiButton type="submit" size="lg" block :loading="form.processing">{{ t('Send') }}</UiButton>
                </form>
            </section>
        </main>
    </div>
</template>
