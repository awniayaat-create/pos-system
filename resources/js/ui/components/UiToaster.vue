<script setup>
import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import UiIcon from './UiIcon.vue';

// Shows the session flash messages (success / error) as toasts.
// Other code can call window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } })).
const page = usePage();
const toasts = ref([]);
let id = 0;

function push(type, message) {
    if (!message) return;
    const toast = { id: ++id, type, message };
    toasts.value.push(toast);
    setTimeout(() => (toasts.value = toasts.value.filter((t) => t !== toast)), type === 'error' ? 6000 : 3500);
}

watch(() => page.props.flash, (f) => { push('success', f?.success); push('error', f?.error); }, { immediate: true, deep: true });
window.addEventListener('toast', (e) => push(e.detail.type, e.detail.message));
</script>

<template>
    <div class="pointer-events-none fixed inset-x-0 bottom-24 lg:bottom-6 z-[60] flex flex-col items-center gap-2 px-4">
        <TransitionGroup enter-from-class="translate-y-2 opacity-0" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
            <div v-for="t in toasts" :key="t.id" class="pointer-events-auto flex items-center gap-2 rounded-control px-4 py-3 text-sm font-medium text-white shadow-pop" :class="{ error: 'bg-danger', warning: 'bg-warning' }[t.type] ?? 'bg-success'">
                <UiIcon :name="{ error: 'circle-alert', warning: 'triangle-alert' }[t.type] ?? 'circle-check'" />
                {{ t.message }}
            </div>
        </TransitionGroup>
    </div>
</template>
