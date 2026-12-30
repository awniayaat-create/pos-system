<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import UiIcon from './UiIcon.vue';
import { useMenu } from '@/Composables/useMenu';
import { useTrans } from '@/Composables/useTrans';

/** Type a few letters, open any screen (Ctrl+K). Empty, it offers the screens opened last. */
const open = defineModel({ type: Boolean });
const { find, recent, menu, labelOf } = useMenu();
const { t } = useTrans();
const query = ref('');
const index = ref(0);
const input = ref(null);
const list = ref(null);

const results = computed(() => {
    if (query.value.trim()) return find(query.value).slice(0, 12);
    const last = open.value ? recent() : [];
    return last.length ? last : menu.value.slice(0, 8);
});
watch(query, () => (index.value = 0));
watch(open, async (v) => {
    if (!v) return;
    query.value = '';
    index.value = 0;
    await nextTick();
    input.value?.focus();
});

function go(item) {
    if (!item) return;
    open.value = false;
    router.visit(item.href);
}
async function move(step) {
    if (!results.value.length) return;
    index.value = (index.value + step + results.value.length) % results.value.length;
    await nextTick();
    list.value?.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' });
}
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-150" leave-active-class="transition duration-100">
            <div v-if="open" class="fixed inset-0 z-50 flex items-start justify-center bg-black/50 p-3 pt-[8vh] sm:pt-[14vh]" @mousedown.self="open = false">
                <div role="dialog" aria-modal="true" :aria-label="t('Find a screen')" class="flex max-h-[75vh] w-full max-w-xl animate-rise flex-col overflow-hidden rounded-card bg-surface shadow-pop">
                    <div class="flex items-center gap-3 border-b border-line px-4">
                        <UiIcon name="search" :size="20" class="text-primary" />
                        <input
                            ref="input"
                            v-model="query"
                            type="text"
                            role="combobox"
                            aria-expanded="true"
                            aria-controls="screen-results"
                            :aria-activedescendant="results.length ? `screen-${index}` : null"
                            class="h-14 w-full border-0 bg-transparent p-0 text-base placeholder:text-muted focus:ring-0"
                            :placeholder="t('Find a screen')"
                            data-test="screen-search"
                            @keydown.down.prevent="move(1)"
                            @keydown.up.prevent="move(-1)"
                            @keydown.enter.prevent="go(results[index])"
                            @keydown.esc="open = false"
                        />
                        <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5" :aria-label="t('Close')" @click="open = false"><UiIcon name="x" /></button>
                    </div>
                    <div id="screen-results" ref="list" role="listbox" class="overflow-y-auto p-2">
                        <button
                            v-for="(item, i) in results"
                            :id="`screen-${i}`"
                            :key="item.key"
                            type="button"
                            role="option"
                            tabindex="-1"
                            :aria-selected="i === index"
                            class="flex w-full items-center gap-3 rounded-control px-3 py-2.5 text-start"
                            :class="i === index ? 'bg-primary/10 text-primary' : 'text-ink'"
                            @mousemove="index = i"
                            @click="go(item)"
                        >
                            <UiIcon :name="item.icon" />
                            <span class="font-medium">{{ item.label }}</span>
                            <span class="ms-auto truncate text-xs text-muted">{{ labelOf(item.group) }}<template v-if="item.section"> · {{ item.section }}</template></span>
                        </button>
                        <p v-if="!results.length" class="px-3 py-10 text-center text-sm text-muted">{{ t('No screen by this name') }}</p>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
