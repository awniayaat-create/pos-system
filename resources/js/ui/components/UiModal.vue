<script setup>
import { onBeforeUnmount, watch } from 'vue';
import UiIcon from './UiIcon.vue';

const open = defineModel({ type: Boolean });
const props = defineProps({ title: String, size: { type: String, default: 'md' }, dismissable: { type: Boolean, default: true } });

const onKey = (e) => e.key === 'Escape' && props.dismissable && (open.value = false);
watch(open, (v) => {
    document.body.style.overflow = v ? 'hidden' : '';
    v ? window.addEventListener('keydown', onKey) : window.removeEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', onKey);
});
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-150" leave-active-class="transition duration-100">
            <div v-if="open" class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-0 sm:items-center sm:p-6" @mousedown.self="dismissable && (open = false)">
                <div
                    role="dialog"
                    aria-modal="true"
                    class="flex max-h-[92vh] w-full flex-col animate-rise rounded-t-[1.75rem] bg-surface shadow-pop sm:rounded-[1.5rem]"
                    :class="{ sm: 'sm:max-w-sm', md: 'sm:max-w-lg', lg: 'sm:max-w-2xl', xl: 'sm:max-w-4xl' }[size]"
                >
                    <header v-if="title" class="flex items-center justify-between px-5 pb-2 pt-5">
                        <h2 class="text-lg font-bold">{{ title }}</h2>
                        <button v-if="dismissable" type="button" class="rounded-control p-1 text-muted hover:bg-ink/5" @click="open = false"><UiIcon name="x" /></button>
                    </header>
                    <div class="overflow-y-auto p-5"><slot /></div>
                    <footer v-if="$slots.footer" class="flex justify-end gap-2 border-t border-line px-5 py-4"><slot name="footer" /></footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
