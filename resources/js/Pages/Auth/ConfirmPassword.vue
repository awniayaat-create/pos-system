<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { UiButton, UiInput } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const { t } = useTrans();
const form = useForm({ password: '' });
</script>

<template>
    <GuestLayout>
        <Head :title="t('Password')" />
        <p class="mb-5 text-sm text-muted">{{ t('Type your password to go on.') }}</p>
        <form class="space-y-4" @submit.prevent="form.post(route('password.confirm'), { onFinish: () => form.reset() })">
            <UiInput v-model="form.password" type="password" :label="t('Password')" :error="form.errors.password" required autofocus autocomplete="current-password" />
            <UiButton type="submit" size="lg" block :loading="form.processing">{{ t('Confirm') }}</UiButton>
        </form>
    </GuestLayout>
</template>
