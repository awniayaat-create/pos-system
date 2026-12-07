<script setup>
import { onMounted, ref, watch } from 'vue';
import { layoutLabel } from '../layout';
import { fontsReady, paintLabel } from '../paint';

// A label drawn exactly as it prints. `scale` = screen pixels per millimetre.
const props = defineProps({ template: Object, item: Object, scale: { type: Number, default: 6 }, rtl: { type: Boolean, default: true } });
const canvas = ref(null);

async function draw() {
    if (!canvas.value || !props.template || !props.item) return;
    await fontsReady();
    const dpmm = props.scale * Math.min(2, window.devicePixelRatio || 1);
    paintLabel(layoutLabel(props.template, props.item, { rtl: props.rtl }), { width_mm: props.template.width_mm, height_mm: props.template.height_mm, dpmm, canvas: canvas.value });
}
onMounted(draw);
watch(() => [props.template, props.item, props.scale], draw, { deep: true });
</script>

<template>
    <canvas
        ref="canvas"
        class="block rounded-sm bg-white shadow-[0_1px_3px_rgba(0,0,0,.25),0_0_0_1px_rgba(0,0,0,.06)]"
        :style="{ width: `${template.width_mm * scale}px`, height: `${template.height_mm * scale}px` }"
    />
</template>
