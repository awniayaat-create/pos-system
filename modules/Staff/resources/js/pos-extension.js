import { markRaw } from 'vue';
import ClockButton from './pos/ClockButton.vue';

/** Clock in / out on the cashier screen (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'staff',
    enabled: (props) => !!props.attendance,
    HeaderButton: markRaw(ClockButton),
};
