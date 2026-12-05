import { markRaw } from 'vue';
import DeliveryLayer from './pos/DeliveryLayer.vue';
import DeliveryButton from './pos/DeliveryButton.vue';
import ChannelBar from './pos/ChannelBar.vue';
import { useChannels } from './pos/channels';

/** Delivery apps and phone orders on the cashier screen (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'channels',
    enabled: (props) => !!props.channels,
    setup(pos, props) {
        const tr = (key) => props.translations?.[key] ?? key;
        useChannels().init(pos, props.channels, { newOrder: tr('New delivery order'), settled: tr('Settled'), offline: tr('No connection: try again.') });
    },
    Layer: markRaw(DeliveryLayer),
    HeaderButton: markRaw(DeliveryButton),
    OrderBar: markRaw(ChannelBar),
};
