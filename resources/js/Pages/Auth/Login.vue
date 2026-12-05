<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { UiButton, UiInput } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ canResetPassword: Boolean, status: String });
const { t } = useTrans();
const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post(route('login'), { onFinish: () => form.reset('password') });
</script>

<template>
    <GuestLayout>
        <Head :title="t('Log in')" />
        <h1 class="mb-5 text-xl font-semibold">{{ t('Log in') }}</h1>
        <p v-if="status" class="mb-4 text-sm font-medium text-success">{{ status }}</p>
        <form class="space-y-4" @submit.prevent="submit">
            <UiInput v-model="form.email" type="email" :label="t('Email')" :error="form.errors.email" required autofocus autocomplete="username" />
            <UiInput v-model="form.password" type="password" :label="t('Password')" :error="form.errors.password" required autocomplete="current-password" />
            <div class="flex items-center justify-between">
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.remember" type="checkbox" class="rounded border-line text-primary focus:ring-primary" />
                    {{ t('Remember me') }}
                </label>
                <Link v-if="canResetPassword" :href="route('password.request')" class="text-sm text-primary hover:underline">{{ t('Forgot your password?') }}</Link>
            </div>
            <UiButton type="submit" size="lg" block :loading="form.processing">{{ t('Log in') }}</UiButton>
        </form>
    </GuestLayout>
</template>
