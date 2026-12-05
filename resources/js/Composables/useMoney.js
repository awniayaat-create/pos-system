import { usePage } from '@inertiajs/vue3';
import { formatMoney, toMajor } from '@/pos-app/engine/money';

/** Shows integer minor-unit amounts in the shop's currency. */
export function useMoney() {
    const page = usePage();
    const currency = () => page.props.app?.currency ?? { code: 'IQD', decimals: 0, symbol: 'IQD' };

    return {
        money: (minor) => formatMoney(minor, currency().decimals, currency().symbol, page.props.app?.locale),
        major: (minor) => toMajor(minor, currency().decimals),
        currency,
    };
}
