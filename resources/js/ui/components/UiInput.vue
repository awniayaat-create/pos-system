<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({ type: [String, Number, null] });
defineProps({
    label: String,
    error: String,
    hint: String,
    type: { type: String, default: 'text' },
    id: { type: String, default: () => `f${Math.random().toString(36).slice(2, 9)}` },
    autofocus: Boolean,
});
const input = ref(null);
onMounted(() => input.value?.hasAttribute('autofocus') && input.value.focus());
defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div>
        <label v-if="label" :for="id" class="ui-label">{{ label }}</label>
        <input :id="id" ref="input" v-model="model" :type="type" :autofocus="autofocus" class="ui-field" :class="{ 'border-danger': error }" v-bind="$attrs" />
        <p v-if="error" class="mt-1 text-sm text-danger">{{ error }}</p>
        <p v-else-if="hint" class="mt-1 text-sm text-muted">{{ hint }}</p>
    </div>
</template>

<script>
export default { inheritAttrs: false };
</script>
