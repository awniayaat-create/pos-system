<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { UiButton, UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

/**
 * Where barcodes come in: a Bluetooth or USB scanner types into the field and presses Enter,
 * or the phone's camera reads it (BarcodeDetector, on Chrome for Android).
 */
const emit = defineEmits(['code']);
const { t } = useTrans();
const value = ref('');
const input = ref(null);
const camera = ref(false);
const video = ref(null);
const cameraError = ref('');
const canUseCamera = typeof window !== 'undefined' && 'BarcodeDetector' in window && !!navigator.mediaDevices?.getUserMedia;
let stream = null;
let timer = null;

function submit() {
    const code = value.value.trim();
    if (code) emit('code', code);
    value.value = '';
    input.value?.focus();
}

async function openCamera() {
    cameraError.value = '';
    camera.value = true;
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        video.value.srcObject = stream;
        await video.value.play();
        const detector = new window.BarcodeDetector({ formats: ['ean_13', 'ean_8', 'code_128', 'code_39', 'upc_a', 'upc_e', 'qr_code', 'itf'] });
        let last = '';
        timer = setInterval(async () => {
            const found = await detector.detect(video.value).catch(() => []);
            const code = found[0]?.rawValue;
            if (code && code !== last) {
                last = code;
                navigator.vibrate?.(60);
                emit('code', code);
                setTimeout(() => (last = ''), 1500); // the same item again needs a pause
            }
        }, 250);
    } catch {
        cameraError.value = t('The camera could not be opened. Allow it in the browser, or use a scanner.');
    }
}
function closeCamera() {
    clearInterval(timer);
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
    camera.value = false;
}
onBeforeUnmount(closeCamera);
defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div>
        <form class="flex gap-2" @submit.prevent="submit">
            <div class="relative flex-1">
                <UiIcon name="scan-barcode" class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-muted" />
                <input ref="input" v-model="value" autofocus inputmode="search" dir="ltr" class="ui-field h-12 ps-10 text-lg" :placeholder="t('Scan or type a barcode')" data-test="scan-input" />
            </div>
            <UiButton v-if="canUseCamera" type="button" size="touch" variant="secondary" icon="scan-line" :title="t('Camera')" @click="camera ? closeCamera() : openCamera()" />
        </form>
        <div v-if="camera" class="relative mt-3 overflow-hidden rounded-card bg-black">
            <video ref="video" class="aspect-video w-full object-cover" muted playsinline />
            <div class="pointer-events-none absolute inset-x-8 top-1/2 h-0.5 bg-danger/80" />
            <button type="button" class="absolute end-2 top-2 rounded-full bg-black/60 p-2 text-white" @click="closeCamera"><UiIcon name="x" /></button>
        </div>
        <p v-if="cameraError" class="mt-2 text-sm text-danger">{{ cameraError }}</p>
    </div>
</template>
