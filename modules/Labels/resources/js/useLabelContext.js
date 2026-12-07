import { usePage } from '@inertiajs/vue3';
import { formatMoney } from '@/pos-app/engine/money';
import { useTrans } from '@/Composables/useTrans';
import { scaleBarcode } from './symbology';
import { formatItem } from './layout';

/** What every label needs from the page: money format, units, the dollar rate, the shop name. */
export function useLabelContext(props) {
    const page = usePage();
    const { t } = useTrans();
    const currency = () => page.props.app?.currency ?? { decimals: 0, symbol: 'IQD' };
    const uoms = { kg: t('kg'), g: t('g'), l: t('l'), m: t('m'), unit: t('Unit') };
    const ctx = () => ({
        t,
        shop: props.company ?? page.props.app?.company?.name ?? '',
        money: (v) => formatMoney(v, currency().decimals, currency().symbol, 'en'),
        moneyPlain: (v) => formatMoney(v, currency().decimals, '', 'en'),
        decimals: currency().decimals,
        usd: props.usd ?? null,
        uom: (code) => uoms[code] ?? code,
    });

    /** A queue row → the texts on its label (weighed rows get their scale barcode). */
    function itemFor(row, template) {
        const extra = { ...row };
        if (row.product.weighable && row.grams > 0) {
            const value = props.scale?.mode === 'price' ? Math.round((row.product.price * row.grams) / 1000) : row.grams;
            extra.scale_barcode = scaleBarcode(row.product.scale_code, value);
        }
        return formatItem(row.product, extra, ctx(), template.design);
    }

    const sample = () => ({
        product: { id: 0, name: t('Sample product name'), name_alt: 'Sample product', variant: t('Large'), sku: 'SKU-1001', price: 15000, uom: 'unit', barcode: '6291041500213', category: t('Category') },
        quantity: 1, old_price: 18000, date: new Date().toISOString().slice(0, 10),
    });

    return { ctx, itemFor, sample, t };
}
