<script setup>
import { sound } from '@/sound';
// Touch number pad for the cashier screen. Emits each key: '0'-'9', '.', 'back', 'clear', '+/-'.
defineProps({ decimals: { type: Boolean, default: true }, sign: { type: Boolean, default: false } });
const emit = defineEmits(['key']);
const press = (k) => {
    sound.play('tap');
    emit('key', k);
};
const keys = ['7', '8', '9', '4', '5', '6', '1', '2', '3'];
</script>

<template>
    <div class="grid grid-cols-3 gap-2" dir="ltr">
        <button v-for="k in keys" :key="k" type="button" class="num min-h-touch rounded-control border border-line bg-surface text-xl font-semibold hover:bg-surface-2 active:scale-95" @click="press(k)">{{ k }}</button>
        <button type="button" class="num min-h-touch rounded-control border border-line bg-surface text-lg hover:bg-surface-2 active:scale-95" :disabled="!sign && !decimals" @click="press(sign ? '+/-' : '.')">{{ sign ? '+/-' : decimals ? '.' : '' }}</button>
        <button type="button" class="num min-h-touch rounded-control border border-line bg-surface text-xl font-semibold hover:bg-surface-2 active:scale-95" @click="press('0')">0</button>
        <button type="button" class="min-h-touch rounded-control border border-line bg-surface text-lg hover:bg-surface-2 active:scale-95" aria-label="Backspace" @click="press('back')">⌫</button>
    </div>
</template>
