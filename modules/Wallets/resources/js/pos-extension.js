import { markRaw } from 'vue';
import WalletLayer from './pos/WalletLayer.vue';
import { useWallets } from './pos/wallets';

/** Qi Card, ZainCash and other wallets on the cashier screen (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'wallets',
    enabled: (props) => !!props.wallets,
    setup(pos, props) {
        useWallets().init(pos, props.wallets);
    },
    paymentTypes: {
        transfer: (ctx) => useWallets().transfer(ctx),
    },
    Layer: markRaw(WalletLayer),
};
