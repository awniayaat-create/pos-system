<script setup>
import { computed } from 'vue';
import { icons } from '../icons';

// <UiIcon name="shopping-cart" /> — a Lucide icon from resources/js/ui/icons.js.
const props = defineProps({ name: { type: String, required: true }, size: { type: [Number, String], default: 18 } });
const component = computed(() => {
    if (!icons[props.name] && import.meta.env.DEV) console.warn(`Icon "${props.name}" is not registered in resources/js/ui/icons.js`);
    return icons[props.name] ?? icons.circle;
});
</script>

<template>
    <component :is="component" :size="size" :stroke-width="1.75" aria-hidden="true" class="shrink-0" />
</template>
