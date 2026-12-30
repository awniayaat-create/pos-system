<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect, UiStatCard, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/** The customers' delivery app: its stores (each sells some categories of the catalog), banners and codes. */
const props = defineProps({ stores: Array, banners: Array, coupons: Array, categories: Array, users: Array, art: Array, kinds: Array, stats: Object, waiting: Number, sellers: Number });
const { t } = useTrans();
const { money } = useMoney();
const tab = ref('stores');
const tabs = computed(() => [
    { key: 'stores', label: t('Restaurants and stores'), icon: 'store', count: props.stores.length },
    { key: 'banners', label: t('Banners'), icon: 'image', count: props.banners.length },
    { key: 'coupons', label: t('Discount codes'), icon: 'badge-percent', count: props.coupons.length },
]);
const kindLabels = computed(() => ({ restaurant: t('Restaurant'), market: t('Supermarket'), sweets: t('Sweets shop'), cafe: t('Café'), pharmacy: t('Pharmacy'), shop: t('Shop') }));
const days = computed(() => [t('Sunday'), t('Monday'), t('Tuesday'), t('Wednesday'), t('Thursday'), t('Friday'), t('Saturday')]);
const storeName = (id) => props.stores.find((s) => s.id === id)?.name ?? t('All stores');

// ---- stores ----
const store = ref(null);
const blankStore = {
    name: '', kind: 'restaurant', tags: '', description: '', art: 'burger', color: '#b5402a', phone: '', address: '', lat: '', lng: '', category_ids: [], user_ids: [],
    is_active: true, is_featured: false, min_order: 0, delivery_fee: 1000, base_km: 3, fee_per_km: 250, max_km: '', free_over: '', offer_percent: 0, offer_min: 0, offer_max: 0, offer_ends_on: '', prep_min: 20, prep_max: 40, sort: 0,
    hours: null, logo_file: null, cover_file: null,
};
const storeForm = useForm({ ...blankStore });
const allDay = ref(true);
const hours = ref([]);
function editStore(row = null) {
    store.value = row ?? {};
    storeForm.clearErrors();
    const values = { ...blankStore };
    if (row) for (const key of Object.keys(blankStore)) if (key in row) values[key] = row[key] ?? (Array.isArray(blankStore[key]) ? [] : '');
    values.tags = (row?.tags ?? []).join('، ');
    storeForm.defaults(values);
    storeForm.reset();
    allDay.value = !row?.hours;
    hours.value = days.value.map((_, i) => ({ open: row?.hours ? !!row.hours[i] : true, from: row?.hours?.[i]?.[0] ?? '10:00', to: row?.hours?.[i]?.[1] ?? '23:30' }));
}
function saveStore() {
    storeForm
        .transform((d) => ({
            ...d,
            tags: d.tags.split(/[،,]/).map((s) => s.trim()).filter(Boolean),
            hours: allDay.value ? null : hours.value.map((h) => (h.open ? [h.from, h.to] : null)),
            is_active: d.is_active ? 1 : 0,
            is_featured: d.is_featured ? 1 : 0,
        }))
        .post(route('admin.market.stores.save', store.value.id ?? undefined), { forceFormData: true, preserveScroll: true, onSuccess: () => (store.value = null) });
}
const toggleIn = (list, id) => (list.includes(id) ? list.filter((x) => x !== id) : [...list, id]);
function destroy(name, id, question) {
    if (confirm(question)) router.delete(route(name, id), { preserveScroll: true, onSuccess: () => (store.value = banner.value = coupon.value = null) });
}

// ---- banners ----
const banner = ref(null);
const blankBanner = { title: '', subtitle: '', art: 'gift', color: '#b5402a', store_id: null, ends_on: '', is_active: true, sort: 0, image_file: null };
const bannerForm = useForm({ ...blankBanner });
function editBanner(row = null) {
    banner.value = row ?? {};
    bannerForm.clearErrors();
    bannerForm.defaults(row ? Object.fromEntries(Object.keys(blankBanner).map((k) => [k, row[k] ?? (k === 'store_id' || k === 'image_file' ? null : '')])) : { ...blankBanner });
    bannerForm.reset();
}
function saveBanner() {
    bannerForm
        .transform((d) => ({ ...d, is_active: d.is_active ? 1 : 0 }))
        .post(route('admin.market.banners.save', banner.value.id ?? undefined), { forceFormData: true, preserveScroll: true, onSuccess: () => (banner.value = null) });
}

// ---- codes ----
const coupon = ref(null);
const blankCoupon = { code: '', title: '', gives: 'delivery', fee: 0, percent: 0, amount: 0, min_order: 0, store_id: null, max_uses: '', per_account: 1, ends_on: '', is_active: true };
const couponForm = useForm({ ...blankCoupon });
function editCoupon(row = null) {
    coupon.value = row ?? {};
    couponForm.clearErrors();
    couponForm.defaults(row ? Object.fromEntries(Object.keys(blankCoupon).map((k) => [k, row[k] ?? (k === 'store_id' ? null : '')])) : { ...blankCoupon });
    couponForm.reset();
}
function saveCoupon() {
    couponForm.post(route('admin.market.coupons.save', coupon.value.id ?? undefined), { preserveScroll: true, onSuccess: () => (coupon.value = null) });
}
</script>

<template>
    <Head :title="t('Wameed delivery app')" />
    <AdminLayout :title="t('Wameed delivery app')">
        <UiPageHeader :title="t('Wameed delivery app')" :description="t('What customers see in the delivery app. Orders reach the cashier’s delivery board, the kitchen and the drivers like any delivery order.')">
            <Link :href="route('admin.market.sellers.index')" class="inline-flex h-10 items-center gap-2 rounded-control border border-line px-4 text-sm font-medium hover:bg-ink/5">
                <UiIcon name="store" :size="16" /> {{ t('Sellers') }} <UiBadge v-if="sellers" tone="warning"><span class="num">{{ sellers }}</span></UiBadge>
            </Link>
            <Link :href="route('admin.market.services')" class="inline-flex h-10 items-center gap-2 rounded-control border border-line px-4 text-sm font-medium hover:bg-ink/5">
                <UiIcon name="handshake" :size="16" /> {{ t('App services') }} <UiBadge v-if="waiting" tone="warning"><span class="num">{{ waiting }}</span></UiBadge>
            </Link>
            <UiButton v-if="tab === 'stores'" icon="plus" data-test="new-store" @click="editStore()">{{ t('New store') }}</UiButton>
            <UiButton v-else-if="tab === 'banners'" icon="plus" @click="editBanner()">{{ t('New banner') }}</UiButton>
            <UiButton v-else icon="plus" @click="editCoupon()">{{ t('New code') }}</UiButton>
        </UiPageHeader>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <UiStatCard :label="t('App customers')" :value="String(stats.customers)" icon="users-round" />
            <UiStatCard :label="t('App orders today')" :value="String(stats.orders)" icon="shopping-bag" />
            <UiStatCard :label="t('Open now')" :value="String(stores.filter((s) => s.open).length)" icon="store" />
        </div>

        <div class="mb-4 flex gap-2 overflow-x-auto">
            <button v-for="x in tabs" :key="x.key" type="button" class="flex shrink-0 items-center gap-2 rounded-control px-4 py-2 text-sm font-medium" :class="tab === x.key ? 'bg-primary text-primary-fg' : 'bg-surface text-muted'" @click="tab = x.key">
                <UiIcon :name="x.icon" :size="16" /> {{ x.label }} <span class="num opacity-70">{{ x.count }}</span>
            </button>
        </div>

        <UiCard v-if="tab === 'stores'" :padded="false">
            <UiTable :rows="stores" :columns="[{ key: 'name', label: t('Store') }, { key: 'fee', label: t('Delivery') }, { key: 'state', label: t('Status') }, { key: 'actions', label: '', align: 'end' }]" @row-click="editStore">
                <template #cell-name="{ row }">
                    <div class="flex items-center gap-3">
                        <img v-if="row.logo" :src="row.logo" alt="" class="h-10 w-10 rounded-control object-cover" />
                        <span v-else class="flex h-10 w-10 items-center justify-center rounded-control font-bold text-white" :style="{ background: row.color ?? '#64748b' }">{{ row.name.charAt(0) }}</span>
                        <div><p class="font-medium">{{ row.name }}</p><p class="text-xs text-muted">{{ kindLabels[row.kind] }}<template v-if="row.rating"> · ★ <span class="num">{{ row.rating }}</span> ({{ row.rating_count }})</template></p></div>
                    </div>
                </template>
                <template #cell-fee="{ row }"><span class="num text-sm">{{ money(row.delivery_fee) }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="!row.is_active ? 'neutral' : row.open ? 'success' : 'warning'">{{ !row.is_active ? t('Hidden') : row.open ? t('Open now') : t('Closed now') }}</UiBadge></template>
                <template #cell-actions="{ row }"><Link :href="route('admin.market.menu', row.id)" class="text-sm font-medium text-primary" @click.stop>{{ t('Menu in the app') }}</Link></template>
                <template #empty><UiEmptyState icon="store" :title="t('No stores yet')" :description="t('Add your restaurant or shop, pick the product categories it sells, and it shows in the app.')" /></template>
            </UiTable>
        </UiCard>

        <UiCard v-else-if="tab === 'banners'" :padded="false">
            <UiTable :rows="banners" :columns="[{ key: 'title', label: t('Title') }, { key: 'store', label: t('Opens') }, { key: 'state', label: t('Status') }]" @row-click="editBanner">
                <template #cell-title="{ row }"><p class="font-medium">{{ row.title }}</p><p class="text-xs text-muted">{{ row.subtitle }}</p></template>
                <template #cell-store="{ row }">{{ row.store_id ? storeName(row.store_id) : '—' }}</template>
                <template #cell-state="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Hidden') }}</UiBadge></template>
                <template #empty><UiEmptyState icon="image" :title="t('No banners yet')" /></template>
            </UiTable>
        </UiCard>

        <UiCard v-else :padded="false">
            <UiTable :rows="coupons" :columns="[{ key: 'code', label: t('Code') }, { key: 'fee', label: t('Gives') }, { key: 'used', label: t('Used') }, { key: 'state', label: t('Status') }]" @row-click="editCoupon">
                <template #cell-code="{ row }"><p class="num font-semibold">{{ row.code }}</p><p class="text-xs text-muted">{{ row.title }} · {{ storeName(row.store_id) }}</p></template>
                <template #cell-fee="{ row }">
                    <template v-if="row.gives === 'food'"><span class="num">{{ row.percent ? `${row.percent}%` : money(row.amount) }}</span> {{ t('off the food') }}</template>
                    <template v-else>{{ t('Delivery costs') }}: <span class="num">{{ row.fee ? money(row.fee) : t('Free') }}</span></template>
                </template>
                <template #cell-used="{ row }"><span class="num">{{ row.orders_count }}<template v-if="row.max_uses"> / {{ row.max_uses }}</template></span></template>
                <template #cell-state="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Off') }}</UiBadge></template>
                <template #empty><UiEmptyState icon="badge-percent" :title="t('No codes yet')" /></template>
            </UiTable>
        </UiCard>

        <!-- store -->
        <UiModal :model-value="!!store" size="lg" :title="store?.id ? store.name : t('New store')" @update:model-value="store = null">
            <form id="store-form" class="space-y-5" @submit.prevent="saveStore">
                <div class="grid gap-4 sm:grid-cols-2">
                    <UiInput v-model="storeForm.name" :label="t('Name')" :error="storeForm.errors.name" required />
                    <UiSelect v-model="storeForm.kind" :label="t('Kind')" :options="kinds.map((k) => ({ value: k, label: kindLabels[k] }))" />
                    <UiInput v-model="storeForm.description" class="sm:col-span-2" :label="t('Short description')" :error="storeForm.errors.description" />
                    <UiInput v-model="storeForm.tags" class="sm:col-span-2" :label="t('Tags')" :hint="t('Separated by commas: customers filter by them on the home page.')" :error="storeForm.errors.tags" />
                    <label class="text-sm"><span class="ui-label">{{ t('Logo') }}</span><input type="file" accept="image/*" class="block w-full text-sm" @change="storeForm.logo_file = $event.target.files[0] ?? null" /><span class="text-danger">{{ storeForm.errors.logo_file }}</span></label>
                    <label class="text-sm"><span class="ui-label">{{ t('Cover photo') }}</span><input type="file" accept="image/*" class="block w-full text-sm" @change="storeForm.cover_file = $event.target.files[0] ?? null" /><span class="text-danger">{{ storeForm.errors.cover_file }}</span></label>
                    <UiSelect v-model="storeForm.art" :label="t('Drawing (without a photo)')" :options="art" />
                    <UiInput v-model="storeForm.color" type="color" :label="t('Colour')" />
                </div>

                <div>
                    <p class="ui-label">{{ t('Product categories it sells') }}</p>
                    <p class="mb-2 text-sm text-muted">{{ t('None picked = every product in the catalog.') }}</p>
                    <div class="flex max-h-40 flex-wrap gap-2 overflow-y-auto">
                        <button v-for="c in categories" :key="c.id" type="button" class="rounded-full border px-3 py-1.5 text-sm" :class="storeForm.category_ids.includes(c.id) ? 'border-primary bg-primary/10 text-primary' : 'border-line'" @click="storeForm.category_ids = toggleIn(storeForm.category_ids, c.id)">{{ c.name }}</button>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <UiInput v-model="storeForm.min_order" type="number" :label="t('Smallest order')" :error="storeForm.errors.min_order" />
                    <UiInput v-model="storeForm.delivery_fee" type="number" :label="t('Delivery fee')" :error="storeForm.errors.delivery_fee" />
                    <UiInput v-model="storeForm.free_over" type="number" :label="t('Free delivery over')" :error="storeForm.errors.free_over" />
                    <UiInput v-model="storeForm.base_km" type="number" step="0.1" :label="t('Kilometres the fee covers')" :error="storeForm.errors.base_km" />
                    <UiInput v-model="storeForm.fee_per_km" type="number" :label="t('Each kilometre after')" :error="storeForm.errors.fee_per_km" />
                    <UiInput v-model="storeForm.max_km" type="number" step="0.1" :label="t('Farthest delivery (km)')" :error="storeForm.errors.max_km" />
                    <UiInput v-model="storeForm.prep_min" type="number" :label="t('Ready from (minutes)')" :error="storeForm.errors.prep_min" />
                    <UiInput v-model="storeForm.prep_max" type="number" :label="t('Ready within (minutes)')" :error="storeForm.errors.prep_max" />
                    <UiInput v-model="storeForm.phone" type="tel" dir="ltr" :label="t('Phone')" :error="storeForm.errors.phone" />
                    <UiInput v-model="storeForm.address" class="sm:col-span-3" :label="t('Address')" :error="storeForm.errors.address" />
                    <UiInput v-model="storeForm.lat" dir="ltr" :label="t('Latitude')" :hint="t('From Google Maps: long press on the place. The fee by distance needs it.')" :error="storeForm.errors.lat" />
                    <UiInput v-model="storeForm.lng" dir="ltr" :label="t('Longitude')" :error="storeForm.errors.lng" />
                    <UiInput v-model="storeForm.sort" type="number" :label="t('Order in the list')" />
                </div>

                <div>
                    <p class="ui-label">{{ t('Offer on the food') }}</p>
                    <p class="mb-2 text-sm text-muted">{{ t('Shown on the store in the app and taken off at the cart without a code. 0 = no offer.') }}</p>
                    <div class="grid gap-4 sm:grid-cols-4">
                        <UiInput v-model="storeForm.offer_percent" type="number" min="0" max="90" :label="t('Percent off')" :error="storeForm.errors.offer_percent" />
                        <UiInput v-model="storeForm.offer_min" type="number" :label="t('Smallest order')" :error="storeForm.errors.offer_min" />
                        <UiInput v-model="storeForm.offer_max" type="number" :label="t('At most (0 = no limit)')" :error="storeForm.errors.offer_max" />
                        <UiInput v-model="storeForm.offer_ends_on" type="date" :label="t('Last day (optional)')" :error="storeForm.errors.offer_ends_on" />
                    </div>
                </div>

                <div>
                    <UiToggle v-model="allDay" :label="t('Always open')" />
                    <div v-if="!allDay" class="mt-3 space-y-2">
                        <div v-for="(h, i) in hours" :key="i" class="flex items-center gap-3 text-sm">
                            <label class="flex w-28 items-center gap-2"><input v-model="h.open" type="checkbox" /> {{ days[i] }}</label>
                            <template v-if="h.open"><input v-model="h.from" type="time" class="ui-field h-9 w-28" /> <span>–</span> <input v-model="h.to" type="time" class="ui-field h-9 w-28" /></template>
                            <span v-else class="text-muted">{{ t('Closed') }}</span>
                        </div>
                    </div>
                </div>

                <div>
                    <p class="ui-label">{{ t('Who runs it in the partners’ app') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="u in users" :key="u.id" type="button" class="rounded-full border px-3 py-1.5 text-sm" :class="storeForm.user_ids.includes(u.id) ? 'border-primary bg-primary/10 text-primary' : 'border-line'" @click="storeForm.user_ids = toggleIn(storeForm.user_ids, u.id)">{{ u.name }}</button>
                    </div>
                </div>
                <UiToggle v-model="storeForm.is_active" :label="t('Shown in the app')" />
                <UiToggle v-model="storeForm.is_featured" :label="t('Featured: first on the home page')" />
            </form>
            <template #footer>
                <UiButton v-if="store?.id" variant="ghost" icon="trash-2" class="me-auto" @click="destroy('admin.market.stores.destroy', store.id, t('Delete this store from the app? Its products stay in the catalog.'))">{{ t('Delete') }}</UiButton>
                <UiButton variant="ghost" @click="store = null">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="store-form" icon="save" :loading="storeForm.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>

        <!-- banner -->
        <UiModal :model-value="!!banner" :title="banner?.id ? banner.title : t('New banner')" @update:model-value="banner = null">
            <form id="banner-form" class="space-y-4" @submit.prevent="saveBanner">
                <UiInput v-model="bannerForm.title" :label="t('Title')" :error="bannerForm.errors.title" required />
                <UiInput v-model="bannerForm.subtitle" :label="t('Second line')" :error="bannerForm.errors.subtitle" />
                <label class="block text-sm"><span class="ui-label">{{ t('Photo') }}</span><input type="file" accept="image/*" class="block w-full text-sm" @change="bannerForm.image_file = $event.target.files[0] ?? null" /><span class="text-danger">{{ bannerForm.errors.image_file }}</span></label>
                <div class="grid grid-cols-2 gap-4">
                    <UiSelect v-model="bannerForm.art" :label="t('Drawing (without a photo)')" :options="art" />
                    <UiInput v-model="bannerForm.color" type="color" :label="t('Colour')" />
                </div>
                <UiSelect v-model="bannerForm.store_id" :label="t('Opens')" :options="stores.map((s) => ({ value: s.id, label: s.name }))" placeholder="—" />
                <UiInput v-model="bannerForm.ends_on" type="date" :label="t('Last day (optional)')" :error="bannerForm.errors.ends_on" />
                <UiToggle v-model="bannerForm.is_active" :label="t('Shown in the app')" />
            </form>
            <template #footer>
                <UiButton v-if="banner?.id" variant="ghost" icon="trash-2" class="me-auto" @click="destroy('admin.market.banners.destroy', banner.id, t('Delete this banner?'))">{{ t('Delete') }}</UiButton>
                <UiButton type="submit" form="banner-form" icon="save" :loading="bannerForm.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>

        <!-- code -->
        <UiModal :model-value="!!coupon" :title="coupon?.id ? coupon.code : t('New code')" @update:model-value="coupon = null">
            <form id="coupon-form" class="space-y-4" @submit.prevent="saveCoupon">
                <div class="grid grid-cols-2 gap-4">
                    <UiInput v-model="couponForm.code" dir="ltr" :label="t('Code')" :error="couponForm.errors.code" required />
                    <UiInput v-model="couponForm.title" :label="t('Title')" :error="couponForm.errors.title" required />
                    <UiSelect v-model="couponForm.gives" :label="t('Gives')" :options="[{ value: 'delivery', label: t('Cheaper delivery') }, { value: 'food', label: t('Money off the food') }]" />
                    <UiInput v-if="couponForm.gives === 'delivery'" v-model="couponForm.fee" type="number" :label="t('Delivery costs')" :hint="t('0 = free delivery')" :error="couponForm.errors.fee" />
                    <template v-else>
                        <UiInput v-model="couponForm.percent" type="number" :label="t('Percent off')" :hint="t('0 = a fixed amount')" :error="couponForm.errors.percent" />
                        <UiInput v-model="couponForm.amount" type="number" :label="Number(couponForm.percent) ? t('At most (0 = no limit)') : t('Amount off')" :error="couponForm.errors.amount" />
                    </template>
                    <UiInput v-model="couponForm.min_order" type="number" :label="t('Smallest order')" :error="couponForm.errors.min_order" />
                    <UiInput v-model="couponForm.per_account" type="number" :label="t('Times per customer')" :error="couponForm.errors.per_account" />
                    <UiInput v-model="couponForm.max_uses" type="number" :label="t('Times in all (empty = no limit)')" :error="couponForm.errors.max_uses" />
                </div>
                <UiSelect v-model="couponForm.store_id" :label="t('Store')" :options="stores.map((s) => ({ value: s.id, label: s.name }))" :placeholder="t('All stores')" />
                <UiInput v-model="couponForm.ends_on" type="date" :label="t('Last day (optional)')" :error="couponForm.errors.ends_on" />
                <UiToggle v-model="couponForm.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton v-if="coupon?.id" variant="ghost" icon="trash-2" class="me-auto" @click="destroy('admin.market.coupons.destroy', coupon.id, t('Delete this code?'))">{{ t('Delete') }}</UiButton>
                <UiButton type="submit" form="coupon-form" icon="save" :loading="couponForm.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
