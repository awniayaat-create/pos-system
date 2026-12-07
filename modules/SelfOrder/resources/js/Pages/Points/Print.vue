<script setup>
import { Head } from '@inertiajs/vue3';
import qrcode from 'qrcode-generator';
import { UiButton } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

/** A sheet of QR codes to print and put on the tables. */
const props = defineProps({ points: Array, company: String });
const { t } = useTrans();
const print = () => window.print();
const svg = (url) => {
    const q = qrcode(0, 'M');
    q.addData(url);
    q.make();
    return q.createSvgTag({ cellSize: 6, margin: 2, scalable: true });
};
</script>

<template>
    <Head :title="t('Print QR codes')" />
    <div class="min-h-screen bg-white p-6 text-black">
        <div class="mb-6 flex items-center justify-between print:hidden">
            <p class="text-sm text-muted">{{ t('Cut out each card and put it on its table.') }}</p>
            <UiButton icon="printer" @click="print">{{ t('Print') }}</UiButton>
        </div>
        <div class="grid grid-cols-2 gap-6 sm:grid-cols-3">
            <div v-for="p in points" :key="p.id" class="flex break-inside-avoid flex-col items-center gap-2 rounded-card border-2 border-dashed border-line p-4 text-center">
                <p class="text-lg font-bold">{{ company }}</p>
                <div class="w-44" v-html="svg(p.url)" />
                <p class="text-xl font-bold">{{ p.name }}</p>
                <p class="text-sm">{{ t('Scan to see the menu and order') }}</p>
            </div>
        </div>
    </div>
</template>
