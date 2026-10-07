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
