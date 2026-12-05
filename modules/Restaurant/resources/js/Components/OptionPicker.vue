<script setup>
import { computed, ref, watch } from 'vue';
import { UiButton, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { checkChoice, toggleOption } from '../options';

/** Pick a product's options (size, extras). Emits the chosen options, or null when cancelled. */
const props = defineProps({ product: Object, groups: Array });
const emit = defineEmits(['done']);
const { t } = useTrans();
const { money } = useMoney();

const picked = ref(new Set());
watch(() => props.product, () => {
    // Groups that need exactly one choice start on their first option.
    picked.value = new Set(props.groups?.filter((g) => g.min >= 1 && g.max === 1).map((g) => g.options[0]?.id).filter(Boolean));
}, { immediate: true });

const problems = computed(() => checkChoice(props.groups ?? [], picked.value));
const chosen = computed(() => (props.groups ?? []).flatMap((g) => g.options.filter((o) => picked.value.has(o.id))));
const price = computed(() => (props.product?.price ?? 0) + chosen.value.reduce((s, o) => s + o.price, 0));
const open = computed({ get: () => !!props.product, set: (v) => !v && emit('done', null) });
const rule = (g) => (g.max === 1 ? (g.min ? t('Pick one') : t('Pick one or none')) : g.max > 1 ? t('Up to :n', { n: g.max }) : t('Any number'));
</script>

<template>
    <UiModal v-model="open" :title="product?.name" size="lg">
        <div class="space-y-5">
            <section v-for="g in groups" :key="g.id">
                <div class="mb-2 flex items-center justify-between">
                    <h3 class="font-semibold">{{ g.name }}</h3>
                    <span class="text-xs" :class="problems[g.id] ? 'text-danger' : 'text-muted'">{{ rule(g) }}</span>
                </div>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <button
                        v-for="o in g.options"
                        :key="o.id"
                        type="button"
                        class="min-h-touch rounded-control border px-3 py-2 text-start transition"
                        :class="picked.has(o.id) ? 'border-primary bg-primary/10 text-ink' : 'border-line hover:bg-surface-2'"
                        @click="picked = toggleOption(groups, picked, o)"
                    >
                        <span class="block font-medium">{{ o.name }}</span>
                        <span v-if="o.price" class="num text-xs text-muted">+{{ money(o.price) }}</span>
                    </button>
                </div>
            </section>
        </div>
        <template #footer>
            <div class="flex w-full items-center justify-between gap-3">
                <span class="num text-lg font-semibold">{{ money(price) }}</span>
                <div class="flex gap-2">
                    <UiButton variant="secondary" @click="emit('done', null)">{{ t('Cancel') }}</UiButton>
                    <UiButton icon="plus" :disabled="Object.keys(problems).length > 0" @click="emit('done', chosen)">{{ t('Add') }}</UiButton>
                </div>
            </div>
        </template>
    </UiModal>
</template>
