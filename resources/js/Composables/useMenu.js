import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { activeItem, findScreens, groupMenu } from '@/ui/spaces';
import { useTrans } from './useTrans';

const RECENT = 'recent-screens';
const readRecent = () => {
    try {
        const list = JSON.parse(localStorage.getItem(RECENT));
        return Array.isArray(list) ? list : [];
    } catch {
        return [];
    }
};

/** The back office menu as spaces, where we are in it, and the screens this device opened last. */
export function useMenu() {
    const page = usePage();
    const { t } = useTrans();
    const menu = computed(() => page.props.menu ?? []);
    const spaces = computed(() => groupMenu(menu.value).map((s) => ({ ...s, label: t(s.label) })));
    const active = computed(() => (page.url, activeItem(menu.value, route().current())));
    const space = computed(() => spaces.value.find((s) => s.key === active.value?.group) ?? null);
    const labelOf = (group) => spaces.value.find((s) => s.key === group)?.label ?? '';

    return {
        menu, spaces, active, space, labelOf,
        find: (query) => findScreens(menu.value, query, labelOf),
        recent: () => readRecent().map((key) => menu.value.find((i) => i.key === key)).filter(Boolean),
        remember() {
            const key = active.value?.key;
            if (!key || key === 'dashboard') return;
            localStorage.setItem(RECENT, JSON.stringify([key, ...readRecent().filter((k) => k !== key)].slice(0, 6)));
        },
    };
}
