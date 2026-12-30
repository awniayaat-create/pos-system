<script setup>
import { computed, ref } from 'vue';
import { UiIcon, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { sound, THEMES } from '@/sound';

/**
 * The speaker in the cashier's top bar: this device's sound on/off, volume,
 * style and a test of every sound. "Shop defaults" forgets the device's choice.
 */
const { t } = useTrans();
const open = ref(false);
const prefs = computed(() => sound.state.prefs);
const custom = computed(() => Object.keys(sound.state.device).length > 0);

const themeLabels = { classic: 'Classic register', soft: 'Soft', digital: 'Digital' };
const samples = [
    ['scan', 'Scan', 'scan-barcode'],
    ['add', 'Add item', 'plus'],
    ['remove', 'Remove', 'minus'],
    ['paid', 'Paid', 'circle-check'],
    ['drawer', 'Cash drawer', 'banknote'],
    ['notify', 'New order', 'bell'],
    ['warning', 'Warning', 'triangle-alert'],
    ['error', 'Error', 'circle-alert'],
];

function set(change) {
    sound.setDevice(change);
    if ('volume' in change || 'theme' in change) sound.play('scan', { force: true });
}
</script>

<template>
    <div class="relative">
        <button
            type="button"
            class="rounded-control p-2 hover:bg-ink/5"
            :class="prefs.enabled ? '' : 'text-muted'"
            :title="t('Sounds')"
            :aria-expanded="open"
            data-test="sound-button"
            @click="open = !open"
        >
            <UiIcon :name="prefs.enabled && prefs.volume > 0 ? 'volume-2' : 'volume-x'" />
        </button>
        <div v-if="open" class="fixed inset-0 z-30" @click="open = false" />
        <div v-if="open" role="dialog" class="on-surface absolute end-0 top-11 z-40 w-72 space-y-4 text-ink rounded-card border border-line bg-surface p-4 shadow-pop">
            <div class="flex items-center justify-between">
                <h3 class="font-semibold">{{ t('Sounds') }}</h3>
                <button v-if="custom" type="button" class="text-xs font-medium text-primary hover:underline" @click="sound.setDevice(null)">{{ t('Shop defaults') }}</button>
            </div>
            <UiToggle :model-value="prefs.enabled" :label="t('Play sounds on this device')" @update:model-value="set({ enabled: $event })" />

            <label class="block space-y-1.5" :class="{ 'opacity-50': !prefs.enabled }">
                <span class="flex items-center justify-between text-sm font-medium">{{ t('Volume') }}<span class="num text-muted">{{ prefs.volume }}%</span></span>
                <input
                    type="range"
                    min="0"
                    max="100"
                    step="5"
                    class="w-full accent-primary"
                    :value="prefs.volume"
                    :disabled="!prefs.enabled"
                    @change="set({ volume: Number($event.target.value) })"
                />
            </label>

            <div class="space-y-1.5" :class="{ 'opacity-50': !prefs.enabled }">
                <span class="text-sm font-medium">{{ t('Sound style') }}</span>
                <div class="grid grid-cols-3 gap-1 rounded-control bg-surface-2 p-1">
                    <button
                        v-for="name in Object.keys(THEMES)"
                        :key="name"
                        type="button"
                        class="rounded-control px-2 py-1.5 text-xs font-medium"
                        :class="prefs.theme === name ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink'"
                        :disabled="!prefs.enabled"
                        @click="set({ theme: name })"
                    >{{ t(themeLabels[name]) }}</button>
                </div>
            </div>

            <UiToggle :model-value="prefs.keys" :label="t('Click on every key press')" :disabled="!prefs.enabled" @update:model-value="set({ keys: $event })" />

            <div>
                <span class="mb-1.5 block text-xs font-medium text-muted">{{ t('Try them') }}</span>
                <div class="grid grid-cols-4 gap-1">
                    <button
                        v-for="[cue, label, icon] in samples"
                        :key="cue"
                        type="button"
                        class="flex flex-col items-center gap-1 rounded-control p-2 text-[11px] text-muted hover:bg-surface-2 hover:text-ink"
                        :title="t(label)"
                        @click="sound.play(cue, { force: true })"
                    >
                        <UiIcon :name="icon" :size="16" />
                        <span class="truncate">{{ t(label) }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
