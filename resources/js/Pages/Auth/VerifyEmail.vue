<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { UiButton } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ status: String });
const { t } = useTrans();
const form = useForm({});
const sent = computed(() => props.status === 'verification-link-sent');
</script>

<template>
    <GuestLayout>
        <Head :title="t('Confirm your email')" />
        <h1 class="text-xl font-bold">{{ t('Confirm your email') }}</h1>
        <p class="mb-5 mt-1 text-sm text-muted">{{ t('Open the link we sent to your email. If it did not arrive, we can send it again.') }}</p>
        <p v-if="sent" class="mb-4 text-sm font-medium text-success">{{ t('A new link is on its way to your email.') }}</p>
        <form class="space-y-3" @submit.prevent="form.post(route('verification.send'))">
            <UiButton type="submit" size="lg" block :loading="form.processing">{{ t('Send the link again') }}</UiButton>
            <Link :href="route('logout')" method="post" as="button" class="block w-full text-center text-sm font-semibold text-muted">{{ t('Log out') }}</Link>
        </form>
    </GuestLayout>
</template>
