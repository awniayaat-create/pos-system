import { markRaw } from 'vue';
import WhatsAppReceipt from './pos/WhatsAppReceipt.vue';
import { settings } from './pos/state';

/** A WhatsApp button after each payment: the customer gets a link to their receipt. */
export default {
    key: 'messaging',
    enabled: (props) => !!props.messaging,
    setup(pos, props) {
        settings.value = props.messaging;
    },
    ReceiptActions: markRaw(WhatsAppReceipt),
};
