import { markRaw } from 'vue';
import LoyaltyLayer from './pos/LoyaltyLayer.vue';
import PointsBadge from './pos/PointsBadge.vue';
import { useLoyalty } from './pos/loyalty';

/** Points and gift cards on the cashier screen (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'loyalty',
    enabled: (props) => !!props.loyalty,
    setup(pos, props) {
        const tr = (key) => props.translations?.[key] ?? key;
        useLoyalty().init(pos, props.loyalty, { notEnough: tr('The customer needs at least :n points.') });
    },
    paymentTypes: {
        voucher: (ctx) => useLoyalty().voucher(ctx),
        points: (ctx) => useLoyalty().points_(ctx),
    },
    Layer: markRaw(LoyaltyLayer),
    CustomerInfo: markRaw(PointsBadge),
};
