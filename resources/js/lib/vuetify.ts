import { createVuetify } from 'vuetify';

export const vuetify = createVuetify({
  defaults: {
    global: { density: 'compact' },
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
          background: '#f6efce',
          'on-background': '#302216',
          surface: '#fffaf0',
          'on-surface': '#302216',
          'surface-variant': '#eadfc9',
          'on-surface-variant': '#48372c',
          primary: '#923541',
          'on-primary': '#ffffff',
          secondary: '#c7ad9f',
          'on-secondary': '#302216',
        },
      },
      dark: {
        dark: true,
        colors: {
          background: '#211b1d',
          'on-background': '#f6efce',
          surface: '#30272a',
          'on-surface': '#f6efce',
          'surface-variant': '#47343c',
          'on-surface-variant': '#f6efce',
          primary: '#d58a93',
          'on-primary': '#211b1d',
          secondary: '#e8c9ad',
          'on-secondary': '#211b1d',
        },
      },
    },
  },
});
