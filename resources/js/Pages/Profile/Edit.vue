<script setup>
import { ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiInput, UiModal, UiPageHeader } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ mustVerifyEmail: Boolean, status: String });
const { t } = useTrans();
const user = usePage().props.auth.user;

const details = useForm({ name: user.name, email: user.email });
const saveDetails = () => details.patch(route('profile.update'), { preserveScroll: true });

const password = useForm({ current_password: '', password: '', password_confirmation: '' });
const savePassword = () =>
    password.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => password.reset(),
        onError: () => {
            if (password.errors.password) password.reset('password', 'password_confirmation');
            if (password.errors.current_password) password.reset('current_password');
        },
    });

const deleting = ref(false);
const removal = useForm({ password: '' });
const askDelete = () => {
    removal.reset();
    removal.clearErrors();
    deleting.value = true;
};
const destroy = () => removal.delete(route('profile.destroy'), { preserveScroll: true, onSuccess: () => (deleting.value = false), onError: () => removal.reset() });
</script>

<template>
    <Head :title="t('My account')" />
    <AdminLayout :title="t('My account')">
        <UiPageHeader :title="t('My account')" />
        <div class="grid gap-5 lg:grid-cols-2 lg:items-start">
            <UiCard :title="t('Personal details')">
                <form class="space-y-4" @submit.prevent="saveDetails">
                    <UiInput v-model="details.name" :label="t('Name')" :error="details.errors.name" required autocomplete="name" />
                    <UiInput v-model="details.email" type="email" dir="ltr" :label="t('Email')" :error="details.errors.email" required autocomplete="username" />
                    <p v-if="mustVerifyEmail && user.email_verified_at === null" class="text-sm text-warning">
                        {{ t('Your email address is not confirmed yet.') }}
                        <Link :href="route('verification.send')" method="post" as="button" class="font-semibold underline">{{ t('Send the link again') }}</Link>
                    </p>
                    <div class="flex items-center gap-4">
                        <UiButton type="submit" icon="save" :loading="details.processing">{{ t('Save') }}</UiButton>
                        <span v-if="details.recentlySuccessful" class="text-sm font-medium text-success">{{ t('Saved.') }}</span>
                    </div>
                </form>
            </UiCard>
            <UiCard :title="t('Change the password')">
                <form class="space-y-4" @submit.prevent="savePassword">
                    <UiInput v-model="password.current_password" type="password" :label="t('Current password')" :error="password.errors.current_password" autocomplete="current-password" />
                    <UiInput v-model="password.password" type="password" :label="t('New password')" :error="password.errors.password" autocomplete="new-password" />
                    <UiInput v-model="password.password_confirmation" type="password" :label="t('New password again')" :error="password.errors.password_confirmation" autocomplete="new-password" />
                    <div class="flex items-center gap-4">
                        <UiButton type="submit" icon="key-round" :loading="password.processing">{{ t('Save') }}</UiButton>
                        <span v-if="password.recentlySuccessful" class="text-sm font-medium text-success">{{ t('Saved.') }}</span>
                    </div>
                </form>
            </UiCard>
            <UiCard :title="t('Delete my account')" :description="t('You will not be able to sign in again with this account.')" class="lg:col-span-2">
                <UiButton variant="danger" icon="trash-2" @click="askDelete">{{ t('Delete my account') }}</UiButton>
            </UiCard>
        </div>
        <UiModal v-model="deleting" :title="t('Delete my account')" size="sm">
            <form id="delete-account" class="space-y-4" @submit.prevent="destroy">
                <p class="text-sm text-muted">{{ t('This cannot be undone. Type your password to confirm.') }}</p>
                <UiInput v-model="removal.password" type="password" :label="t('Password')" :error="removal.errors.password" autocomplete="current-password" autofocus />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="deleting = false">{{ t('Cancel') }}</UiButton>
                <UiButton variant="danger" type="submit" form="delete-account" :loading="removal.processing">{{ t('Delete my account') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
