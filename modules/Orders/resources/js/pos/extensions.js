/**
 * Modules add parts to the cashier screen with a file
 * modules/<Name>/resources/js/pos-extension.js that exports:
 *
 *   export default {
 *       key: 'restaurant',
 *       enabled: (pageProps) => boolean,     // e.g. only when the register has tables
 *       setup: (pos, pageProps) => void,     // once, after the store has booted
 *       Layer,          // component mounted over the screen's body (views, modals)
 *       HeaderButton,   // component in the top bar
 *       OrderBar,       // component at the top of the order panel
 *       LineInfo,       // component under each order line (prop: line), e.g. its serial numbers
 *       CustomerInfo,   // component beside the order's customer (prop: customer)
 *       ReceiptActions, // component under the buttons after a payment (prop: receipt, with uid and customer_phone)
 *       TotalInfo,      // component under the order total (prop: total), e.g. the total in dollars
 *       paymentTypes: { // payment method types the module handles (gift cards, points…)
 *           voucher: async ({ pos, method, remaining }) => ({ amount, reference, label, max }) | null,
 *           // A line may also carry: decimals and fromInput(buffer) => ({ amount, label, ... }) when the
 *           // keypad types another unit (dollars), foreign_amount + rate, and givesChange.
 *       },
 *   }
 *
 * The Orders module does not know which modules exist: Vite finds the files.
 */
const found = import.meta.glob('../../../../*/resources/js/pos-extension.js', { eager: true });

export function loadExtensions(pageProps) {
    return Object.keys(found)
        .sort()
        .map((path) => found[path].default)
        .filter((ext) => ext && (!ext.enabled || ext.enabled(pageProps)));
}
