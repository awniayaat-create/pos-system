import { computed } from 'vue';
import { useTrans } from '@/Composables/useTrans';

export const statusTone = { draft: 'neutral', sent: 'info', accepted: 'primary', declined: 'danger', invoiced: 'success', posted: 'warning', paid: 'success' };

export function useStatusLabels() {
    const { t } = useTrans();
    return computed(() => ({
        draft: t('Draft'), sent: t('Sent'), accepted: t('Accepted'), declined: t('Declined'), invoiced: t('Invoiced'), posted: t('Posted'), paid: t('Paid'),
    })).value;
}
