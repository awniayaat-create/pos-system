<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiInput, UiPageHeader, UiSelect, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ groups: Object });
const { t } = useTrans();
const field = (key) => key.replaceAll('.', '__');
const values = {};
for (const settings of Object.values(props.groups)) for (const s of settings) values[field(s.key)] = s.value;
const form = useForm({ values });
const save = () => form.put(route('admin.settings.update'), { preserveScroll: true });
</script>

<template>
    <Head :title="t('Settings')" />
    <AdminLayout :title="t('Settings')">
        <UiPageHeader :title="t('Settings')">
            <UiButton icon="save" :loading="form.processing" @click="save">{{ t('Save') }}</UiButton>
        </UiPageHeader>
        <form class="space-y-6" @submit.prevent="save">
            <UiCard v-for="(settings, group) in groups" :key="group" :title="t(group)">
                <div class="grid gap-4 md:grid-cols-2">
                    <template v-for="s in settings" :key="s.key">
                        <UiToggle v-if="s.type === 'boolean'" v-model="form.values[field(s.key)]" :label="s.label" class="md:col-span-2" />
                        <UiSelect v-else-if="s.type === 'select'" v-model="form.values[field(s.key)]" :label="s.label" :options="s.options" :error="form.errors[`values.${field(s.key)}`]" />
                        <div v-else-if="s.type === 'color'">
                            <label class="ui-label">{{ s.label }}</label>
                            <div class="flex items-center gap-3">
                                <input v-model="form.values[field(s.key)]" type="color" class="h-10 w-14 cursor-pointer rounded-control border border-line bg-surface" />
                                <code class="num text-sm text-muted">{{ form.values[field(s.key)] }}</code>
                            </div>
                        </div>
                        <UiInput v-else v-model="form.values[field(s.key)]" :type="s.type === 'number' ? 'number' : 'text'" :label="s.label" :error="form.errors[`values.${field(s.key)}`]" />
                    </template>
                </div>
            </UiCard>
        </form>
    </AdminLayout>
</template>
