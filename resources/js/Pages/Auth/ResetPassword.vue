<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { UiButton, UiInput } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ email: { type: String, required: true }, token: { type: String, required: true } });
const { t } = useTrans();
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const submit = () => form.post(route('password.store'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <GuestLayout>
        <Head :title="t('New password')" />
        <h1 class="mb-5 text-xl font-bold">{{ t('New password') }}</h1>
        <form class="space-y-4" @submit.prevent="submit">
            <UiInput v-model="form.email" type="email" dir="ltr" :label="t('Email')" :error="form.errors.email" required autocomplete="username" />
            <UiInput v-model="form.password" type="password" :label="t('New password')" :error="form.errors.password" required autofocus autocomplete="new-password" />
            <UiInput v-model="form.password_confirmation" type="password" :label="t('New password again')" :error="form.errors.password_confirmation" required autocomplete="new-password" />
            <UiButton type="submit" size="lg" block :loading="form.processing">{{ t('Save') }}</UiButton>
        </form>
    </GuestLayout>
</template>
