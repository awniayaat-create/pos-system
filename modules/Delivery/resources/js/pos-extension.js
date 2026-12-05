import axios from 'axios';
import { useChannels } from '@modules/Channels/resources/js/pos/channels';

/** The shop's drivers on the cashier's delivery board (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'delivery',
    enabled: (props) => !!props.delivery && !!props.channels,
    setup(pos, props) {
        const board = useChannels();
        board.couriers = props.delivery.drivers ?? [];
        board.assignCourier = async (order, driver) => {
            const { data } = await axios.post(route('pos.delivery.assign', order.uuid), { driver_id: driver.id });
            const d = board.couriers.find((x) => x.id === driver.id);
            if (d) d.out = (d.out ?? 0) + 1;
            return { ...order, ...data.order };
        };
    },
};
