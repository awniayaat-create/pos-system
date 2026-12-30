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
                gold: { DEFAULT: token('gold'), fg: token('gold-fg') },
                wall: { DEFAULT: token('wall'), 2: token('wall-2'), fg: token('wall-fg'), muted: token('wall-muted') },
                spark: token('spark'),
                hue: Object.fromEntries(['blue', 'orange', 'green', 'violet', 'teal', 'rose', 'slate'].map((h) => [h, token(`hue-${h}`)])),
            },
            // Fills under white text; as text these colours are lighter at night.
            backgroundColor: { success: token('success-fill'), danger: token('danger-fill'), warning: token('warning-fill') },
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
            keyframes: {
                rise: { from: { opacity: 0, transform: 'translateY(10px)' } },
                pop: { from: { opacity: 0, transform: 'scale(.8)' } },
            },
            animation: { rise: 'rise .35s cubic-bezier(.2,.7,.2,1) backwards', pop: 'pop .3s cubic-bezier(.3,1.5,.5,1) backwards' },
            fontFamily: {
                sans: ['"IBM Plex Sans Arabic"', 'Inter', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
