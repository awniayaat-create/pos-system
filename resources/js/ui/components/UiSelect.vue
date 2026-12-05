<script setup>
const model = defineModel({ type: [String, Number, null] });
defineProps({
    label: String,
    error: String,
    options: { type: [Array, Object], required: true }, // [{value,label}] or {value: label}
    placeholder: String,
    id: { type: String, default: () => `s${Math.random().toString(36).slice(2, 9)}` },
});
const normalize = (options) =>
    Array.isArray(options) ? options.map((o) => (typeof o === 'object' ? o : { value: o, label: o })) : Object.entries(options).map(([value, label]) => ({ value, label }));
</script>

<template>
    <div>
        <label v-if="label" :for="id" class="ui-label">{{ label }}</label>
        <select :id="id" v-model="model" class="ui-field" :class="{ 'border-danger': error }">
            <option v-if="placeholder" :value="null">{{ placeholder }}</option>
            <option v-for="o in normalize(options)" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
        <p v-if="error" class="mt-1 text-sm text-danger">{{ error }}</p>
    </div>
</template>
