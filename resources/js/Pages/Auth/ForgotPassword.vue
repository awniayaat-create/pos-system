<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { UiButton, UiInput } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ status: String });
const { t } = useTrans();
const form = useForm({ email: '' });
</script>

<template>
    <GuestLayout>
        <Head :title="t('Forgot your password?')" />
        <h1 class="text-xl font-bold">{{ t('Forgot your password?') }}</h1>
        <p class="mb-5 mt-1 text-sm text-muted">{{ t('Type your email and we send you a link to pick a new one.') }}</p>
        <p v-if="status" class="mb-4 text-sm font-medium text-success">{{ status }}</p>
        <form class="space-y-4" @submit.prevent="form.post(route('password.email'))">
            <UiInput v-model="form.email" type="email" dir="ltr" :label="t('Email')" :error="form.errors.email" required autofocus autocomplete="username" />
            <UiButton type="submit" size="lg" block icon="send" :loading="form.processing">{{ t('Send the link') }}</UiButton>
        </form>
        <Link :href="route('login')" class="mt-4 block text-center text-sm font-semibold text-primary">{{ t('Back') }}</Link>
    </GuestLayout>
</template>
