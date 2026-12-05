<script setup>
// Touch number pad for the cashier screen. Emits each key: '0'-'9', '.', 'back', 'clear', '+/-'.
defineProps({ decimals: { type: Boolean, default: true }, sign: { type: Boolean, default: false } });
const emit = defineEmits(['key']);
const keys = ['7', '8', '9', '4', '5', '6', '1', '2', '3'];
</script>

<template>
    <div class="grid grid-cols-3 gap-2" dir="ltr">
        <button v-for="k in keys" :key="k" type="button" class="num min-h-touch rounded-control border border-line bg-surface text-xl font-medium hover:bg-surface-2 active:scale-95" @click="emit('key', k)">{{ k }}</button>
        <button type="button" class="num min-h-touch rounded-control border border-line bg-surface text-lg hover:bg-surface-2 active:scale-95" :disabled="!sign && !decimals" @click="emit('key', sign ? '+/-' : '.')">{{ sign ? '+/-' : decimals ? '.' : '' }}</button>
        <button type="button" class="num min-h-touch rounded-control border border-line bg-surface text-xl font-medium hover:bg-surface-2 active:scale-95" @click="emit('key', '0')">0</button>
        <button type="button" class="min-h-touch rounded-control border border-line bg-surface text-lg hover:bg-surface-2 active:scale-95" aria-label="Backspace" @click="emit('key', 'back')">⌫</button>
    </div>
</template>
