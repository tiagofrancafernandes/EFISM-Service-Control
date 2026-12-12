import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        vue({
            template: {
                compilerOptions: {
                    isCustomElement: (tag: string) => tag === 'iconify-icon',
                },
            },
        }),
    ],
    resolve: {
        alias: {
            '#imports': fileURLToPath(new URL('./tests/stubs/imports.ts', import.meta.url)),
        },
    },
    test: {
        environment: 'happy-dom',
        globals: true,
        include: ['tests/**/*.spec.ts'],
    },
});
