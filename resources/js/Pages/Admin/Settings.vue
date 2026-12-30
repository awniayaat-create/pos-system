<script setup>
import { computed, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiIcon, UiInput, UiPageHeader, UiSelect, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

/** One group of settings at a time: a list at the side (chips on phones), one form and one save for all of them. */
const props = defineProps({ groups: Object });
const { t } = useTrans();
const field = (key) => key.replaceAll('.', '__');
const values = {};
for (const settings of Object.values(props.groups)) for (const s of settings) values[field(s.key)] = s.value;
const form = useForm({ values });

const names = Object.keys(props.groups);
const icons = {
    Company: 'store', Appearance: 'palette', Sound: 'volume-2', Language: 'languages', Barcodes: 'scan-barcode', Sales: 'shopping-cart', Receipt: 'receipt', Hardware: 'printer',
    Inventory: 'warehouse', Purchasing: 'shopping-bag', Channels: 'webhook', Currencies: 'dollar-sign', 'Customer display': 'monitor', Delivery: 'bike', Loyalty: 'award',
    'Wameed delivery app': 'smartphone', Reservations: 'calendar-check', 'Self-ordering': 'qr-code',
};
const fromHash = decodeURIComponent(window.location.hash.slice(1));
const group = ref(names.includes(fromHash) ? fromHash : names[0]);
// The hash keeps the group after saving or reloading; Inertia's own history state must stay as it is.
const keepHash = () => window.history.replaceState(window.history.state, '', `#${encodeURIComponent(group.value)}`);
watch(group, keepHash);

const errorOf = (s) => form.errors[`values.${field(s.key)}`];
const wrong = computed(() => names.filter((name) => props.groups[name].some(errorOf)));
const options = (s) => Object.fromEntries(Object.entries(s.options ?? {}).map(([value, label]) => [value, t(label)]));
const save = () =>
    form.put(route('admin.settings.update'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            form.defaults();
            keepHash();
        },
        onError: () => wrong.value.length && !wrong.value.includes(group.value) && (group.value = wrong.value[0]),
    });
</script>

<template>
    <Head :title="t('Settings')" />
    <AdminLayout :title="t('Settings')">
        <UiPageHeader :title="t('Settings')" :description="t('What the shop is called, how it looks and how it works.')" />
        <form class="gap-6 lg:grid lg:grid-cols-[15rem_1fr] lg:items-start" @submit.prevent="save">
            <nav class="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] sm:-mx-6 sm:px-6 lg:sticky lg:top-24 lg:mx-0 lg:mb-0 lg:flex-col lg:gap-0.5 lg:rounded-card lg:border lg:border-line lg:bg-surface lg:p-2 lg:shadow-card" :aria-label="t('Settings')">
                <button
                    v-for="name in names"
                    :key="name"
                    type="button"
                    class="flex shrink-0 items-center gap-2.5 rounded-full px-4 py-2.5 text-start text-sm transition max-lg:border lg:rounded-control lg:px-3"
                    :class="group === name ? 'border-primary bg-primary font-bold text-primary-fg lg:bg-primary/10 lg:text-primary' : 'border-line bg-surface font-medium hover:bg-surface-2'"
                    :aria-current="group === name ? 'true' : null"
                    @click="group = name"
                >
                    <UiIcon :name="icons[name] ?? 'settings'" />{{ t(name) }}
                    <span v-if="wrong.includes(name)" class="ms-auto h-2 w-2 rounded-full bg-danger" />
                </button>
            </nav>
            <div class="min-w-0">
                <UiCard :title="t(group)">
                    <div :key="group" class="grid animate-rise gap-5 md:grid-cols-2">
                        <template v-for="s in groups[group]" :key="s.key">
                            <UiToggle v-if="s.type === 'boolean'" v-model="form.values[field(s.key)]" :label="s.label" class="rounded-control bg-surface-2/60 px-4 py-3 md:col-span-2" />
                            <UiSelect v-else-if="s.type === 'select'" v-model="form.values[field(s.key)]" :label="s.label" :options="options(s)" :error="errorOf(s)" />
                            <div v-else-if="s.type === 'color'">
                                <label :for="field(s.key)" class="ui-label">{{ s.label }}</label>
                                <div class="flex items-center gap-3">
                                    <input :id="field(s.key)" v-model="form.values[field(s.key)]" type="color" class="h-11 w-16 cursor-pointer rounded-control border border-line bg-surface p-1" />
                                    <code class="num text-sm text-muted">{{ form.values[field(s.key)] }}</code>
                                </div>
                            </div>
                            <UiInput v-else v-model="form.values[field(s.key)]" :type="s.type === 'number' ? 'number' : 'text'" :label="s.label" :error="errorOf(s)" />
                        </template>
                    </div>
                </UiCard>
                <div class="sticky bottom-20 z-10 mt-4 flex items-center justify-end gap-4 rounded-card border border-line bg-surface p-3 shadow-pop lg:bottom-4">
                    <span v-if="form.isDirty" class="ps-2 text-sm font-medium text-warning">{{ t('Changes not saved yet') }}</span>
                    <UiButton type="submit" icon="save" class="ms-auto" :loading="form.processing">{{ t('Save') }}</UiButton>
                </div>
            </div>
        </form>
    </AdminLayout>
</template>
