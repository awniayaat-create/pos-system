import { markRaw } from 'vue';
import PricingBar from './pos/PricingBar.vue';
import { install } from './pos/pricing';

/** Price lists and order types on the cashier screen (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'pricelists',
    enabled: (props) => !!props.pricing && (props.pricing.pricelists?.length > 0 || props.pricing.order_types?.length > 0),
    setup(pos, props) {
        install(pos, props.pricing);
    },
    OrderBar: markRaw(PricingBar),
};
