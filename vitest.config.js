import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';

export default defineConfig({
    plugins: [vue()],
    resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)), '@modules': fileURLToPath(new URL('./modules', import.meta.url)) } },
    test: { include: ['tests/js/**/*.test.js', 'modules/*/Tests/js/**/*.test.js'], environment: 'node' },
});
