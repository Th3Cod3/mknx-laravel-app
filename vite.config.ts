import path from 'node:path';

import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { loadEnv } from 'vite';
import vuetify from 'vite-plugin-vuetify';
import { defineConfig, lazyPlugins } from 'vite-plus';

const getHmrAddress = (env: Record<string, string>) => {
  const hmrUrl = new URL(env.HMR_URL || env.APP_URL || 'http://localhost');

  return {
    host: hmrUrl.hostname,
    port: Number(env.HMR_PORT || (env.HMR_URL ? hmrUrl.port : '') || '5173'),
  };
};

export default defineConfig(({ mode }) => {
  const hmrAddress = getHmrAddress(loadEnv(mode, process.cwd(), ''));

  return {
    plugins: lazyPlugins(() => [
      tailwindcss(),
      laravel({
        input: ['resources/css/layers.css', 'resources/css/app.css', 'resources/js/app.ts'],
        refresh: true,
        fonts: [
          bunny('Instrument Sans', {
            weights: [400, 500, 600],
          }),
        ],
      }),
      inertia(),
      vue({
        template: {
          transformAssetUrls: {
            base: null,
            includeAbsolute: false,
          },
        },
      }),
      vuetify({
        autoImport: true,
        styles: { configFile: 'resources/css/settings.scss' },
      }),
      wayfinder(),
    ]),
    server: {
      host: '0.0.0.0',
      port: hmrAddress.port,
      strictPort: true,
      hmr: {
        host: hmrAddress.host,
        clientPort: hmrAddress.port,
      },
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
      tabWidth: 2,
      trailingComma: 'es5',
      singleQuote: true,
      semi: true,
      proseWrap: 'always',
      sortImports: true,
      singleAttributePerLine: false,
      htmlWhitespaceSensitivity: 'css',
      overrides: [
        {
          files: ['resources/js/**/*.vue'],
          options: {
            sortImports: {
              customGroups: [
                { groupName: 'vue', elementNamePattern: ['vue'] },
                { groupName: 'components', elementNamePattern: ['@/components/**', '@/layouts/**'] },
                { groupName: 'enums', elementNamePattern: ['@/enums/**'] },
                { groupName: 'composables', elementNamePattern: ['@/composables/**'] },
              ],
              groups: [
                'vue',
                ['value-builtin', 'value-external', 'type-external'],
                'components',
                'enums',
                'composables',
                ['value-internal', 'type-internal', 'type-import'],
                ['value-parent', 'value-sibling', 'value-index', 'type-parent', 'type-sibling', 'type-index'],
                'unknown',
              ],
            },
          },
        },
      ],
      ignorePatterns: [
        '.ai/**',
        'docs/**',
        '.github/**',
        'composer.json',
        'resources/js/components/ui/*',
        'resources/views/mail/*',
      ],
      sortTailwindcss: {
        stylesheet: 'resources/css/app.css',
      },
    },
  };
});
