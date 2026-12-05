import { usePage } from '@inertiajs/vue3';

/**
 * Translations from lang/{locale}.json (and each module's lang folder),
 * shared on every page. Keys are the English text, so a missing key shows English.
 */
export function useTrans() {
    const page = usePage();

    function t(key, replace = {}) {
        let value = page.props.translations?.[key] ?? key;
        for (const [name, replacement] of Object.entries(replace)) {
            value = value.replaceAll(`:${name}`, replacement);
        }
        return value;
    }

    return { t };
}
