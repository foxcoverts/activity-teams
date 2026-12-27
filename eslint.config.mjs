import js from '@eslint/js';
import { defineConfig } from 'eslint/config';
import globals from 'globals';
import { dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import tseslint from 'typescript-eslint';

const tsconfigRootDir = dirname(fileURLToPath(import.meta.url));

export default defineConfig(
    { ignores: ['public/js/**', 'public/build/**', 'vendor/**', 'node_modules/**'] },
    js.configs.recommended,
    ...tseslint.configs.strictTypeChecked,
    ...tseslint.configs.stylisticTypeChecked,
    {
        files: ['resources/js/**/*.ts', 'vite.config.ts', 'vitest.config.ts'],
        languageOptions: {
            parserOptions: {
                projectService: true,
                tsconfigRootDir,
            },
            globals: {
                ...globals.browser,
            },
        },
    },
    {
        files: ['vite.config.ts', 'vitest.config.ts'],
        languageOptions: {
            globals: {
                ...globals.node,
            },
        },
    },
    {
        files: ['eslint.config.mjs'],
        extends: [tseslint.configs.disableTypeChecked],
        languageOptions: {
            globals: {
                ...globals.node,
            },
        },
    },
    {
        files: ['public/sw.js'],
        languageOptions: {
            parserOptions: {
                project: './tsconfig.sw.json',
                tsconfigRootDir,
            },
            globals: {
                ...globals.serviceworker,
            },
        },
    },
);
