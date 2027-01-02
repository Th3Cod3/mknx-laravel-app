import { createVuetify } from 'vuetify';

import { ITEMS_PER_PAGE_OPTIONS } from '@/lib/tablePagination';

export const vuetify = createVuetify({
  defaults: {
    global: { density: 'compact' },
    VBtn: { density: 'default' },
    VDataTable: {
      itemsPerPage: ITEMS_PER_PAGE_OPTIONS[0],
      itemsPerPageOptions: ITEMS_PER_PAGE_OPTIONS,
    },
    VDataTableServer: {
      itemsPerPageOptions: ITEMS_PER_PAGE_OPTIONS,
    },
  },
  display: {
    mobileBreakpoint: 'md',
    thresholds: {
      xs: 0,
      sm: 600,
      md: 960,
      lg: 1280,
      xl: 1920,
      xxl: 2560,
    },
  },
  theme: {
    defaultTheme: 'system',
    utilities: false,
    themes: {
      light: {
        dark: false,
        colors: {
          background: '#f1eadf',
          'on-background': '#302216',
          surface: '#e5d7c3',
          'on-surface': '#302216',
          'surface-variant': '#d8c5aa',
          'on-surface-variant': '#807060',
          primary: '#302216',
          'on-primary': '#f6efce',
          secondary: '#c7ad8b',
          'on-secondary': '#302216',
          success: '#566b50',
          'on-success': '#fffaf2',
          error: '#a0463e',
          'on-error': '#fffaf2',
          warning: '#87682f',
          'on-warning': '#fffaf2',
          info: '#4d6f7a',
          'on-info': '#fffaf2',
        },
      },
      dark: {
        dark: true,
        colors: {
          background: '#181c1b',
          'on-background': '#f3efe5',
          surface: '#242a28',
          'on-surface': '#f3efe5',
          'surface-variant': '#353e3a',
          'on-surface-variant': '#d5ddd5',
          primary: '#d1b079',
          'on-primary': '#1b1d1a',
          secondary: '#a9b8ac',
          'on-secondary': '#1b1d1a',
        },
      },
    },
  },
});
