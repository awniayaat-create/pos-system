import { markRaw } from 'vue';
import DollarTotal from './pos/DollarTotal.vue';
import { dollarLine, rates } from './pos/dollars';

const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));

/** Dollars at the cashier: the total in dollars, and paying with dollar banknotes at the day's rate. */
export default {
    key: 'currencies',
    enabled: (props) => !!props.currencies,
    setup(pos, props) {
        rates.value = { ...props.currencies, localDecimals: props.app?.currency?.decimals ?? 0 };
        rates.value.noRate = props.translations?.['No exchange rate is set. Ask a manager to set today\'s rate.'] ?? 'No exchange rate is set.';
    },
    paymentTypes: {
        foreign_cash: ({ pos, method, remaining, isRefund }) => {
            const line = dollarLine({ method, remaining, isRefund }, rates.value, rates.value.localDecimals);
            if (!line) toast('warning', rates.value?.noRate);
            return line;
        },
    },
    TotalInfo: markRaw(DollarTotal),
};
