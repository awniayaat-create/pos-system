import { markRaw } from 'vue';
import ComboLayer from './pos/ComboLayer.vue';
import { combos, pickCombo } from './pos/combos';

/** Combos on the cashier screen (see modules/Orders/resources/js/pos/extensions.js). */
export default {
    key: 'combos',
    enabled: (props) => !!props.combos && Object.keys(props.combos).length > 0,
    setup(pos, props) {
        combos.menus = props.combos;
        pos.comboPicker = (product) => pickCombo(pos, product);
    },
    Layer: markRaw(ComboLayer),
};
