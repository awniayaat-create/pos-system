import { computed } from 'vue';
import axios from 'axios';
import { useTrans } from '@/Composables/useTrans';

export const statusTone = { booked: 'warning', confirmed: 'primary', seated: 'success', completed: 'neutral', cancelled: 'danger', no_show: 'danger' };

export function useStatusLabels() {
    const { t } = useTrans();
    return computed(() => ({ booked: t('Booked'), confirmed: t('Confirmed'), seated: t('Seated'), completed: t('Completed'), cancelled: t('Cancelled'), no_show: t('No-show') })).value;
}

/** Moves a booking on; opens WhatsApp when the message could not go by itself. */
export async function changeStatus(id, status) {
    const { data } = await axios.post(route('admin.reservations.status', id), { status }, { headers: { Accept: 'application/json' } });
    if (data.whatsapp) window.open(data.whatsapp, '_blank');
    return data;
}
