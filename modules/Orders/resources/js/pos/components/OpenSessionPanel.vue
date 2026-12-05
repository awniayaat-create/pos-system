<script setup>
import { ref } from 'vue';
import { UiButton, UiCard, UiIcon, UiInput } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { usePos } from '../store';

const pos = usePos();
const { t } = useTrans();
const opening = ref('0');
const busy = ref(false);
const error = ref('');

async function open() {
    busy.value = true;
    error.value = '';
    try {
        await pos.openSession(opening.value || '0');
    } catch (e) {
        error.value = e.response?.data?.message ?? t('Could not open the session.');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="flex h-full items-center justify-center p-6">
        <UiCard class="w-full max-w-md">
            <div class="mb-5 text-center">
                <span class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-primary/10 text-primary"><UiIcon name="lock-open" :size="28" /></span>
                <h2 class="text-xl font-semibold">{{ t('Open the register') }}</h2>
                <p class="text-sm text-muted">{{ pos.config.name }} · {{ t('Count the cash in the drawer.') }}</p>
            </div>
            <form class="space-y-4" @submit.prevent="open">
                <UiInput v-model="opening" inputmode="decimal" :label="t('Opening cash')" class="text-lg" autofocus />
                <p v-if="error" class="text-sm text-danger">{{ error }}</p>
                <UiButton type="submit" size="touch" block icon="play" :loading="busy">{{ t('Open session') }}</UiButton>
            </form>
        </UiCard>
    </div>
</template>
