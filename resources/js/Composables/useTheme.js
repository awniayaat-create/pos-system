import { ref } from 'vue';

const theme = ref(localStorage.getItem('theme') ?? 'system');

function apply() {
    const dark = theme.value === 'dark' || (theme.value === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
}

export function useTheme() {
    function set(value) {
        theme.value = value;
        value === 'system' ? localStorage.removeItem('theme') : localStorage.setItem('theme', value);
        apply();
    }
    const toggle = () => set(document.documentElement.classList.contains('dark') ? 'light' : 'dark');
    return { theme, set, toggle };
}
