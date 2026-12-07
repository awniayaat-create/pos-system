<script setup>
import { computed, onMounted, ref } from 'vue';
import qrcode from 'qrcode-generator';
import { UiButton, UiIcon, UiModal, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { display } from './state';

/** Opens the customer display, here or on another device (link and QR code). */
const { t } = useTrans();
const open = ref(false);
const remote = ref(false);
onMounted(() => (remote.value = display.api?.remote.get() ?? false));
const qr = computed(() => {
    if (!display.data) return '';
    const q = qrcode(0, 'M');
    q.addData(display.data.remote_url);
    q.make();
    return q.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
});
function openHere() {
    window.open(display.data.local_url, 'nuqta-display', 'popup,width=1024,height=768');
}
function toggle(on) {
    remote.value = on;
    display.api?.remote.set(on);
}
</script>

<template>
    <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5" :title="t('Customer display')" @click="open = true"><UiIcon name="monitor" /></button>
    <UiModal v-model="open" :title="t('Customer display')">
        <div class="space-y-4">
            <p class="text-sm text-muted">{{ t('Show the customer what is being rung up: on a second screen of this computer, or on a tablet facing the customer.') }}</p>
            <UiButton icon="monitor" class="w-full" @click="openHere">{{ t('Open on a second screen') }}</UiButton>
            <div class="rounded-control border border-line p-3">
                <UiToggle :model-value="remote" :label="t('Show on another device')" @update:model-value="toggle" />
                <div v-if="remote" class="mt-3 flex items-center gap-4">
                    <div class="h-32 w-32 shrink-0 bg-white p-1" v-html="qr" />
                    <p class="text-sm text-muted">{{ t('Scan this with the tablet, or open the link on it. It needs no login.') }}</p>
                </div>
            </div>
        </div>
    </UiModal>
</template>
