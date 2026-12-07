import { markRaw } from 'vue';
import SerialLayer from './pos/SerialLayer.vue';
import SerialLineInfo from './pos/SerialLineInfo.vue';
import { payCheck, serials } from './serials';

/** Serial / IMEI numbers on the cashier screen (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'serials',
    enabled: (props) => !!props.serial_products && Object.keys(props.serial_products).length > 0,
    setup(pos, props) {
        serials.products = props.serial_products;
        pos.payChecks.push(payCheck);
    },
    Layer: markRaw(SerialLayer),
    LineInfo: markRaw(SerialLineInfo),
};
