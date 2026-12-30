<script setup>
// <UiTable :columns="[{ key: 'name', label: 'Name' }, { key: 'total', label: 'Total', align: 'end' }]" :rows="rows">
//   <template #cell-total="{ row }">{{ money(row.total) }}</template>
// </UiTable>
defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    rowKey: { type: String, default: 'id' },
    clickable: Boolean,
});
defineEmits(['row-click']);
</script>

<template>
    <div class="overflow-x-auto first:rounded-t-card last:rounded-b-card">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="bg-surface-2/70 text-muted">
                    <th v-for="c in columns" :key="c.key" class="whitespace-nowrap px-4 py-3 text-xs font-semibold" :class="c.align === 'end' ? 'text-end' : 'text-start'">{{ c.label }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in rows"
                    :key="row[rowKey]"
                    class="border-b border-line/60 last:border-0"
                    :class="clickable ? 'cursor-pointer transition hover:bg-primary/5' : ''"
                    @click="$emit('row-click', row)"
                >
                    <td v-for="c in columns" :key="c.key" class="px-4 py-3.5" :class="c.align === 'end' ? 'num text-end' : 'text-start'">
                        <slot :name="`cell-${c.key}`" :row="row" :value="row[c.key]">{{ row[c.key] }}</slot>
                    </td>
                </tr>
            </tbody>
        </table>
        <slot v-if="!rows.length" name="empty" />
    </div>
</template>
