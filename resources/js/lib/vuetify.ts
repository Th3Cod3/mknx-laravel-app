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
  },
});
