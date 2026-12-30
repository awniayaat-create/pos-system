<script setup>
import { computed } from 'vue';

// <UiArt name="basket" /> — a two-tone drawing from resources/js/ui/art, the kind the Wameed apps use
// (Phosphor, MIT). Lines take the text colour; the soft part takes `soft` (any text colour class's colour).
const files = import.meta.glob('../art/*.svg', { query: '?raw', import: 'default', eager: true });
const props = defineProps({ name: { type: String, required: true }, size: { type: [Number, String], default: 28 }, soft: { type: String, default: 'rgb(var(--color-gold) / .55)' } });
const svg = computed(() => (files[`../art/${props.name}.svg`] ?? files['../art/gear.svg']).replaceAll('#000000', 'currentColor').replaceAll('#ff00ff', 'var(--art-soft)'));
</script>

<template>
    <span class="ui-art inline-block shrink-0" :style="{ width: `${size}px`, height: `${size}px`, '--art-soft': soft }" aria-hidden="true" v-html="svg" />
</template>
