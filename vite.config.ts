import path from 'node:path'

import inertia from '@inertiajs/vite'
import { wayfinder } from '@laravel/vite-plugin-wayfinder'
import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import laravel from 'laravel-vite-plugin'
import { bunny } from 'laravel-vite-plugin/fonts'
import { loadEnv } from 'vite'
import vuetify from 'vite-plugin-vuetify'
import { defineConfig, lazyPlugins } from 'vite-plus'

const getHmrAddress = (env: Record<string, string>) => {
    const hmrUrl = new URL(env.HMR_URL || env.APP_URL || 'http://localhost')

    return {
        host: hmrUrl.hostname,
        port: Number(env.HMR_PORT || (env.HMR_URL ? hmrUrl.port : '') || '5173'),
    }
}

export default defineConfig(({ mode }) => {
    const hmrAddress = getHmrAddress(loadEnv(mode, process.cwd(), ''))

    return {
        plugins: lazyPlugins(() => [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.ts'],
                refresh: true,
                fonts: [
                    bunny('Instrument Sans', {
                        weights: [400, 500, 600],
                    }),
                ],
            }),
            inertia(),
            tailwindcss(),
            vue({
                template: {
                    transformAssetUrls: {
                        base: null,
                        includeAbsolute: false,
                    },
                },
            }),
            vuetify({ autoImport: true }),
            wayfinder({
                formVariants: true,
            }),
        ]),
        server: {
            ...hmrAddress,
            watch: {
                ignored: [
                    '**/.agents/**',
                    '**/.claude/**',
                    '**/.cursor/**',
                    '**/.idea/**',
                    '**/.junie/**',
                    '**/node_modules/**',
                    '**/storage/framework/**',
                    '**/tests/**',
                    '**/vendor/**',
                    '**/*.php',
                    '**/*.md',
                ],
            },
        },
        resolve: {
            alias: {
                '@css': path.resolve(__dirname, './resources/css'),
                '@images': path.resolve(__dirname, './resources/images'),
            },
        },
        lint: {
            ignorePatterns: [
                '.ai/**',
                'docs/**',
                'vendor/**',
                'node_modules/**',
                'public/**',
                'bootstrap/ssr/**',
                'tailwind.config.js',
                'resources/js/actions/**',
                'resources/js/components/ui/*',
                'resources/js/routes/**',
                'resources/js/wayfinder/**',
            ],
            options: {
                denyWarnings: true,
                typeAware: true,
            },
        },
        fmt: {
            printWidth: 120,
            tabWidth: 4,
            singleQuote: true,
            semi: false,
            sortImports: true,
            singleAttributePerLine: true,
            htmlWhitespaceSensitivity: 'css',
            ignorePatterns: [
                '.ai/**',
                'docs/**',
                '.github/**',
                'composer.json',
                'resources/js/components/ui/*',
                'resources/views/mail/*',
            ],
            sortTailwindcss: {
                functions: ['clsx', 'cn', 'cva'],
                stylesheet: 'resources/css/app.css',
            },
        },
    }
})
