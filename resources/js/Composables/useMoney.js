import { usePage } from '@inertiajs/vue3';
import { formatMoney, toMajor } from '@/pos-app/engine/money';

/** Shows integer minor-unit amounts in the shop's currency. */
export function useMoney() {
    const page = usePage();
    const currency = () => page.props.app?.currency ?? { code: 'IQD', decimals: 0, symbol: 'IQD' };

    /** An amount in another currency (USD minor units) as "$20.00". */
    const foreignMoney = (minor, code) => {
        const spec = page.props.app?.foreignCurrencies?.[code] ?? { decimals: 2, symbol: code };
        return formatMoney(minor, spec.decimals, spec.symbol, 'en');
    };

    return {
        foreignMoney,
        money: (minor) => formatMoney(minor, currency().decimals, currency().symbol, page.props.app?.locale),
        major: (minor) => toMajor(minor, currency().decimals),
        currency,
    };
}
