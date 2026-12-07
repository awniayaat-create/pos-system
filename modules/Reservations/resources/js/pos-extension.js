import { markRaw } from 'vue';
import BookingsButton from './pos/BookingsButton.vue';
import { bookings } from './pos/bookings';

/** Today's table bookings on the cashier screen (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'reservations',
    enabled: (props) => !!props.reservations?.enabled,
    setup(pos, props) {
        bookings.today = props.reservations.today;
    },
    HeaderButton: markRaw(BookingsButton),
};
