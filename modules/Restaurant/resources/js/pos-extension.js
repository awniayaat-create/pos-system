import { markRaw } from 'vue';
import RestaurantLayer from './pos/RestaurantLayer.vue';
import TablesButton from './pos/TablesButton.vue';
import TicketBar from './pos/TicketBar.vue';
import { useRestaurant } from './pos/restaurant';

/** The cashier screen's restaurant part (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'restaurant',
    enabled: (props) => !!props.restaurant,
    setup(pos, props) {
        const tr = (key) => props.translations?.[key] ?? key;
        useRestaurant().init(pos, props.restaurant, props.config, {
            takeaway: tr('Takeaway'), sent: tr('Sent to the kitchen'), offline: tr('No connection: the bill cannot be opened.'),
            notSaved: tr('Not saved: no connection'), pickOpen: tr('Pick a table with an open bill'), void: tr('VOID'),
        });
    },
    Layer: markRaw(RestaurantLayer),
    HeaderButton: markRaw(TablesButton),
    OrderBar: markRaw(TicketBar),
};
