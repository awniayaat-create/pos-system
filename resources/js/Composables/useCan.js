import { usePage } from '@inertiajs/vue3';

/** Hides what the user may not do. The server checks every action again. */
export function useCan() {
    const page = usePage();
    const can = (permission) => page.props.auth?.user?.role === 'owner' || (page.props.auth?.can ?? []).includes(permission);
    return { can };
}
