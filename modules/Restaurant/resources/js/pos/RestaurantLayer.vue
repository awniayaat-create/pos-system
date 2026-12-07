<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { UiButton, UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import FloorView from '../Components/FloorView.vue';
import OptionPicker from '../Components/OptionPicker.vue';
import SplitModal from './SplitModal.vue';
import { useRestaurant } from './restaurant';

/** Over the cashier screen: the floor plan, the options picker and the split dialog. */
const props = defineProps({ view: String });
const emit = defineEmits(['need-approval']);
const r = useRestaurant();
const { t } = useTrans();
const { money } = useMoney();

const now = ref(Date.now());
const choosing = ref(null); // a table with several bills: pick one
const floor = computed(() => r.floors.find((f) => f.id === r.floorId) ?? r.floors[0]);
const visible = computed(() => r.view === 'floor' && props.view === 'order');

let timer;
onMounted(() => {
    r.refreshFloor();
    timer = setInterval(() => {
        now.value = Date.now();
        if (visible.value && document.visibilityState === 'visible') r.refreshFloor();
    }, 5000);
});
onBeforeUnmount(() => clearInterval(timer));
watch(() => props.view, (v) => v === 'order' && r.view === 'floor' && r.refreshFloor());

// A void the server refused: ask the screen's PIN dialog; the next save carries the token.
watch(() => r.pendingApproval, (request) => {
    if (!request) return;
    emit('need-approval', request);
    r.pendingApproval = null;
});

function tap(table) {
    const open = r.ticketsByTable[table.id] ?? [];
    if (!r.mode && open.length > 1) {
        choosing.value = table;
        return;
    }
    r.tapTable(table);
}
function pick(uuid) {
    const table = choosing.value;
    choosing.value = null;
    r.tapTable(table, uuid);
}
</script>

<template>
    <div v-if="visible" class="absolute inset-0 z-20 flex min-h-0 flex-col bg-bg">
        <div class="flex flex-wrap items-center gap-2 border-b border-line bg-surface px-4 py-2">
            <button
                v-for="f in r.floors"
                :key="f.id"
                type="button"
                class="rounded-control px-3 py-1.5 text-sm font-medium"
                :class="f.id === floor?.id ? 'bg-primary text-primary-fg' : 'text-muted hover:bg-surface-2'"
                @click="r.floorId = f.id"
            >{{ f.name }}</button>
            <div class="flex-1" />
            <UiButton v-if="!r.mode" size="sm" variant="secondary" icon="shopping-cart" @click="r.openTicket(null)">{{ t('Takeaway') }}</UiButton>
            <UiButton v-if="r.pos?.current?.ticket || !r.mode" size="sm" variant="ghost" icon="x" @click="r.mode ? r.cancelMode() : (r.view = null)">{{ r.mode ? t('Cancel') : t('Close') }}</UiButton>
        </div>
        <div v-if="r.mode" class="flex items-center gap-2 bg-info/10 px-4 py-2 text-sm font-medium text-info">
            <UiIcon name="move-right" :size="16" />
            {{ r.mode === 'move' ? t('Tap the table the guests move to.') : t('Tap the table whose bill this one joins.') }}
        </div>
        <div class="grid min-h-0 flex-1 gap-4 overflow-y-auto p-4 lg:grid-cols-[1fr_18rem]">
            <FloorView v-if="floor" :tables="floor.tables" :markers="floor.markers ?? []" :tickets="r.ticketsByTable" :now="now" @tap="tap" />
            <aside class="space-y-2">
                <h3 class="text-sm font-semibold text-muted">{{ t('Takeaway & other bills') }}</h3>
                <button
                    v-for="x in r.unattached"
                    :key="x.uuid"
                    type="button"
                    class="flex w-full items-center justify-between rounded-control border border-line bg-surface px-3 py-2 text-start hover:border-primary"
                    @click="r.mode ? r.finishMode(null, x.uuid) : r.openTicket(x.uuid)"
                >
                    <span class="font-medium">{{ x.name }}</span>
                    <span class="num text-sm">{{ money(x.total) }}</span>
                </button>
                <p v-if="!r.unattached.length" class="text-sm text-muted">{{ t('None') }}</p>
            </aside>
        </div>

        <div v-if="choosing" class="absolute inset-0 z-30 flex items-center justify-center bg-black/30 p-4" @click.self="choosing = null">
            <div class="w-full max-w-sm rounded-card bg-surface p-4 shadow-pop">
                <h3 class="mb-3 font-semibold">{{ choosing.name }}</h3>
                <button
                    v-for="x in r.ticketsByTable[choosing.id]"
                    :key="x.uuid"
                    type="button"
                    class="mb-2 flex w-full items-center justify-between rounded-control border border-line px-3 py-2 hover:border-primary"
                    @click="pick(x.uuid)"
                >
                    <span>{{ x.name }}</span><span class="num">{{ money(x.total) }}</span>
                </button>
                <UiButton block variant="secondary" icon="plus" @click="pick(null)">{{ t('New bill on this table') }}</UiButton>
            </div>
        </div>
    </div>

    <OptionPicker :product="r.picker?.product" :groups="r.picker?.groups ?? []" @done="r.closePicker" />
    <SplitModal />
</template>
