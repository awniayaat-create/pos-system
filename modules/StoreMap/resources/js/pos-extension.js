import { markRaw } from 'vue';
import WhereButton from './pos/WhereButton.vue';
import { where } from './pos/where';

/** "Where is it?" on the cashier screen (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'storemap',
    enabled: (props) => !!props.storemap,
    setup(pos, props) {
        where.urls = props.storemap;
    },
    HeaderButton: markRaw(WhereButton),
};
