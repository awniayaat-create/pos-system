<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiPageHeader } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ roles: Array, groups: Object, matrix: Object });
const { t } = useTrans();
const form = useForm({ matrix: JSON.parse(JSON.stringify(props.matrix)) });
const save = () => form.put(route('admin.roles.update'), { preserveScroll: true });
</script>

<template>
    <Head :title="t('Roles & permissions')" />
    <AdminLayout :title="t('Roles & permissions')">
        <UiPageHeader :title="t('Roles & permissions')" :description="t('What each role may do. The owner can always do everything.')">
            <UiButton icon="save" :loading="form.processing" @click="save">{{ t('Save') }}</UiButton>
        </UiPageHeader>
        <div class="space-y-6">
            <UiCard v-for="(permissions, group) in groups" :key="group" :title="t(group)" :padded="false">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-line text-muted">
                                <th class="px-4 py-3 text-start font-medium">{{ t('Permission') }}</th>
                                <th v-for="r in roles" :key="r" class="px-4 py-3 text-center font-medium">{{ t(`role.${r}`) }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in permissions" :key="p.key" class="border-b border-line/60 last:border-0">
                                <td class="px-4 py-2.5">
                                    <span class="block">{{ p.label }}</span>
                                    <code class="text-xs text-muted">{{ p.key }}</code>
                                </td>
                                <td v-for="r in roles" :key="r" class="px-4 py-2.5 text-center">
                                    <input v-model="form.matrix[r][p.key]" type="checkbox" class="h-5 w-5 rounded border-line text-primary focus:ring-primary" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </UiCard>
        </div>
    </AdminLayout>
</template>
