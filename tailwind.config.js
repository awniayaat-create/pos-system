import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

const token = (name) => `rgb(var(--color-${name}) / <alpha-value>)`;

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.{vue,js}',
        './modules/*/resources/js/**/*.{vue,js}',
    ],

    theme: {
        extend: {
            colors: {
                primary: { DEFAULT: token('primary'), fg: token('primary-fg') },
                success: token('success'),
                warning: token('warning'),
                danger: token('danger'),
                info: token('info'),
                bg: token('bg'),
                surface: { DEFAULT: token('surface'), 2: token('surface-2') },
                line: token('border'),
                ink: token('text'),
                muted: token('muted'),
            },
            borderRadius: {
                control: 'var(--radius-control)',
                card: 'var(--radius-card)',
            },
            boxShadow: {
                card: 'var(--shadow-card)',
                pop: 'var(--shadow-pop)',
            },
            minHeight: { touch: 'var(--touch-target)' },
            minWidth: { touch: 'var(--touch-target)' },
            fontFamily: {
                sans: ['Inter', '"IBM Plex Sans Arabic"', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
