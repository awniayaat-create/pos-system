<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ product: Object, categories: Array, taxes: Array, types: Array, uoms: Array });
const { t } = useTrans();
const { currency, money } = useMoney();
const p = props.product;

const variant = useForm({ variant: '', sku: '', barcode: '', price: '' });
function addVariant() {
    variant.post(route('admin.products.variants.store', p.id), { preserveScroll: true, onSuccess: () => variant.reset() });
}

const form = useForm({
    name: p?.name ?? '',
    name_alt: p?.name_alt ?? '',
    sku: p?.sku ?? '',
    category_id: p?.category_id ?? null,
    type: p?.type ?? 'stockable',
    uom: p?.uom ?? 'unit',
    price: p?.price ?? '',
    cost: p?.cost ?? '',
    color: p?.color ?? null,
    is_active: p?.is_active ?? true,
    pos_visible: p?.pos_visible ?? true,
    weighable: p?.weighable ?? false,
    tax_ids: p?.tax_ids ?? [],
    barcodes: p?.barcodes?.length ? p.barcodes : [{ barcode: '', quantity: '1' }],
    image: null,
    remove_image: false,
});
const preview = ref(p?.image ?? null);
const confirmDelete = ref(false);

function pickImage(e) {
    const file = e.target.files[0];
    form.image = file ?? null;
    form.remove_image = false;
    preview.value = file ? URL.createObjectURL(file) : null;
}
function removeImage() {
    form.image = null;
    form.remove_image = true;
    preview.value = null;
}
function save() {
    form.transform((data) => ({ ...data, barcodes: data.barcodes.filter((b) => b.barcode?.trim()) }))
        .post(p ? route('admin.products.update', p.id) : route('admin.products.store'), { forceFormData: true, preserveScroll: true });
}
const destroy = () => router.delete(route('admin.products.destroy', p.id));
const margin = () => {
    const price = parseFloat(form.price), cost = parseFloat(form.cost);
    return price > 0 && cost >= 0 ? Math.round(((price - cost) / price) * 100) : null;
};
const uomLabel = { unit: 'Unit', kg: 'Kilogram', g: 'Gram', l: 'Litre', m: 'Metre' };
const typeLabel = { stockable: 'Stockable', consumable: 'Consumable', service: 'Service' };
</script>

<template>
    <Head :title="p ? p.name : t('New product')" />
    <AdminLayout :title="t('Products')">
        <UiPageHeader :title="p ? p.name : t('New product')">
            <UiButton variant="secondary" icon="arrow-left" :href="route('admin.products.index')" class="[&_svg]:rtl:-scale-x-100">{{ t('Back') }}</UiButton>
            <UiButton v-if="p" variant="ghost" icon="trash-2" class="text-danger" @click="confirmDelete = true">{{ t('Delete') }}</UiButton>
            <UiButton icon="save" :loading="form.processing" @click="save">{{ t('Save') }}</UiButton>
        </UiPageHeader>

        <form class="grid gap-6 lg:grid-cols-3" @submit.prevent="save">
            <div class="space-y-6 lg:col-span-2">
                <UiCard :title="t('General')">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required class="sm:col-span-2" />
                        <UiInput v-model="form.name_alt" :label="t('Name in the other language')" :error="form.errors.name_alt" />
                        <UiInput v-model="form.sku" :label="t('Internal reference (SKU)')" :error="form.errors.sku" />
                        <UiSelect v-model="form.category_id" :label="t('Category')" :options="categories.map((c) => ({ value: c.id, label: c.name }))" :placeholder="t('No category')" />
                        <UiSelect v-model="form.type" :label="t('Type')" :options="types.map((v) => ({ value: v, label: t(typeLabel[v]) }))" />
                        <UiSelect v-model="form.uom" :label="t('Unit of measure')" :options="uoms.map((v) => ({ value: v, label: t(uomLabel[v]) }))" />
                    </div>
                </UiCard>

                <UiCard :title="t('Price')">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <UiInput v-model="form.price" inputmode="decimal" :label="`${t('Sale price')} (${currency().symbol})`" :error="form.errors.price" required />
                        <UiInput v-model="form.cost" inputmode="decimal" :label="`${t('Cost')} (${currency().symbol})`" :error="form.errors.cost" />
                        <div>
                            <p class="ui-label">{{ t('Margin') }}</p>
                            <p class="num flex h-10 items-center text-lg font-semibold" :class="margin() < 0 ? 'text-danger' : 'text-success'">{{ margin() === null ? '—' : `${margin()}%` }}</p>
                        </div>
                    </div>
                    <div v-if="taxes.length" class="mt-5">
                        <p class="ui-label">{{ t('Taxes') }}</p>
                        <div class="flex flex-wrap gap-2">
                            <label v-for="tax in taxes" :key="tax.id" class="flex cursor-pointer items-center gap-2 rounded-control border border-line px-3 py-2 text-sm" :class="{ 'opacity-50': !tax.is_active }">
                                <input v-model="form.tax_ids" type="checkbox" :value="tax.id" class="rounded border-line text-primary focus:ring-primary" />
                                {{ tax.name }}
                            </label>
                        </div>
                    </div>
                </UiCard>

                <UiCard :title="t('Barcodes')" :description="t('A carton barcode can sell several units at once.')">
                    <div class="space-y-3">
                        <div v-for="(b, i) in form.barcodes" :key="i" class="flex items-start gap-3">
                            <UiInput v-model="b.barcode" :placeholder="t('Scan or type a barcode')" :error="form.errors[`barcodes.${i}.barcode`]" class="flex-1" />
                            <UiInput v-model="b.quantity" inputmode="decimal" class="w-28" :placeholder="t('Qty')" />
                            <UiButton variant="ghost" icon="x" :aria-label="t('Remove')" @click="form.barcodes.splice(i, 1)" />
                        </div>
                        <UiButton variant="secondary" size="sm" icon="plus" @click="form.barcodes.push({ barcode: '', quantity: '1' })">{{ t('Add barcode') }}</UiButton>
                    </div>
                </UiCard>
                <UiCard v-if="p?.id && !p.parent" :title="t('Variants')" :description="t('Sizes or colours, each with its own SKU, barcode, price and stock. The cashier taps the product and picks one.')">
                    <ul v-if="p.variants.length" class="mb-4 divide-y divide-line rounded-control border border-line">
                        <li v-for="v in p.variants" :key="v.id" class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                            <Link :href="route('admin.products.edit', v.id)" class="font-medium hover:text-primary">{{ v.variant }}</Link>
                            <span class="num text-muted">{{ v.sku ?? '' }} {{ v.barcode ? '· ' + v.barcode : '' }}</span>
                            <span class="num ms-auto">{{ money(v.price) }}</span>
                        </li>
                    </ul>
                    <div class="grid gap-3 sm:grid-cols-4">
                        <UiInput v-model="variant.variant" :placeholder="t('e.g. Large, Red / M')" :error="variant.errors.variant" class="sm:col-span-2" />
                        <UiInput v-model="variant.sku" dir="ltr" :placeholder="t('SKU')" :error="variant.errors.sku" />
                        <UiInput v-model="variant.price" inputmode="decimal" dir="ltr" :placeholder="t('Price')" :error="variant.errors.price" />
                        <UiInput v-model="variant.barcode" dir="ltr" :placeholder="t('Scan or type a barcode')" :error="variant.errors.barcode" class="sm:col-span-3" />
                        <UiButton variant="secondary" icon="plus" :loading="variant.processing" :disabled="!variant.variant" @click="addVariant">{{ t('Add variant') }}</UiButton>
                    </div>
                </UiCard>
                <p v-if="p?.parent" class="text-sm text-muted">{{ t('A variant of') }} <Link :href="route('admin.products.edit', p.parent.id)" class="font-medium text-primary">{{ p.parent.name }}</Link></p>
            </div>

            <div class="space-y-6">
                <UiCard :title="t('Image')">
                    <div class="flex aspect-square items-center justify-center overflow-hidden rounded-card border border-dashed border-line bg-surface-2">
                        <img v-if="preview" :src="preview" class="h-full w-full object-cover" alt="" />
                        <UiIcon v-else name="image" :size="40" class="text-muted" />
                    </div>
                    <div class="mt-3 flex gap-2">
                        <label class="inline-flex h-9 flex-1 cursor-pointer items-center justify-center rounded-control border border-line text-sm font-medium hover:bg-surface-2">
                            {{ t('Choose image') }}<input type="file" accept="image/*" class="hidden" @change="pickImage" />
                        </label>
                        <UiButton v-if="preview" variant="ghost" size="sm" icon="trash-2" @click="removeImage" />
                    </div>
                    <p v-if="form.errors.image" class="mt-1 text-sm text-danger">{{ form.errors.image }}</p>
                    <div class="mt-4 flex items-center gap-3">
                        <label class="ui-label mb-0">{{ t('Tile colour') }}</label>
                        <input v-model="form.color" type="color" class="h-9 w-12 cursor-pointer rounded-control border border-line bg-surface" />
                    </div>
                </UiCard>
                <UiCard :title="t('Availability')">
                    <div class="space-y-4">
                        <UiToggle v-model="form.is_active" :label="t('Active')" :description="t('Inactive products cannot be sold.')" />
                        <UiToggle v-model="form.pos_visible" :label="t('Show on the cashier screen')" />
                        <UiToggle v-model="form.weighable" :label="t('Sold by weight')" :description="t('Read the quantity from a scale or a scale barcode.')" />
                    </div>
                </UiCard>
            </div>
        </form>

        <UiModal v-model="confirmDelete" :title="t('Delete product')" size="sm">
            <p class="text-sm text-muted">{{ t('The product disappears from the catalog. Past orders keep showing it.') }}</p>
            <template #footer>
                <UiButton variant="secondary" @click="confirmDelete = false">{{ t('Cancel') }}</UiButton>
                <UiButton variant="danger" @click="destroy">{{ t('Delete') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
