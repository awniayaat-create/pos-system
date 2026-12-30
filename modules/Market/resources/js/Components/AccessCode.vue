<script setup>
import { ref } from 'vue';
import { UiButton, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

/** The one-time code of a seller or driver, shown once, with a WhatsApp message ready to send. */
const access = defineModel({ type: Object, default: null }); // { name, phone, code, link, days }
const { t } = useTrans();
const copied = ref(false);
async function copy() {
    await navigator.clipboard?.writeText(access.value.code);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
}
</script>

<template>
    <UiModal :model-value="!!access" :title="t('The account is ready')" :dismissable="false">
        <div v-if="access" class="space-y-4 text-center">
            <p>{{ t('Send this code to :name. They open the partners\' app, tap “First time here” and pick their own password.', { name: access.name }) }}</p>
            <button type="button" class="num mx-auto block rounded-card bg-primary/10 px-8 py-4 text-3xl font-bold tracking-widest text-primary" dir="ltr" data-test="code" @click="copy">{{ access.code }}</button>
            <p class="text-sm text-muted">{{ copied ? t('Copied') : t('It works once, for :days days, and does not show again.', { days: access.days }) }}</p>
        </div>
        <template #footer>
            <UiButton variant="ghost" @click="access = null">{{ t('Close') }}</UiButton>
            <a v-if="access?.link" :href="access.link" target="_blank" rel="noopener" class="inline-flex h-10 items-center rounded-control bg-primary px-4 text-sm font-semibold text-primary-fg">{{ t('Send by WhatsApp') }}</a>
        </template>
    </UiModal>
</template>
