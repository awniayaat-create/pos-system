import { markRaw } from 'vue';
import DisplayButton from './pos/DisplayButton.vue';
import { startDisplay } from './pos/display';
import { display } from './pos/state';

/** The customer display (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'customer-display',
    enabled: (props) => !!props.customerDisplay,
    setup(pos, props) {
        display.data = props.customerDisplay;
        display.api = startDisplay(pos, props.customerDisplay, props.config.id);
        pos.afterPay.push((order, payments, priced) => {
            const tendered = payments.reduce((s, p) => s + p.amount, 0);
            const tip = order.refund_of ? 0 : order.tip || 0;
            display.api.paid({ total: priced.total, tip, change: order.refund_of ? 0 : Math.max(0, tendered - priced.total - tip) });
        });
    },
    HeaderButton: markRaw(DisplayButton),
};
