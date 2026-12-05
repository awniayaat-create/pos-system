<script setup>
import { computed } from 'vue';
import * as icons from 'lucide-vue-next';

// <UiIcon name="shopping-cart" /> — any Lucide icon by its kebab-case name.
const props = defineProps({ name: { type: String, required: true }, size: { type: [Number, String], default: 18 } });
const component = computed(() => {
    const pascal = props.name.replace(/(^|-)(\w)/g, (_, __, c) => c.toUpperCase());
    return icons[pascal] ?? icons[`${pascal}Icon`] ?? icons.Circle;
});
</script>

<template>
    <component :is="component" :size="size" :stroke-width="1.75" aria-hidden="true" class="shrink-0" />
</template>
