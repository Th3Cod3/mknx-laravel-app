import { createInertiaApp } from '@inertiajs/vue3';

import '@fontsource/roboto/400.css';
import '@fontsource/roboto/500.css';
import '@fontsource/roboto/700.css';
import '@mdi/font/css/materialdesignicons.css';
import 'vuetify/styles';

import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import FocusLayout from '@/layouts/FocusLayout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeGates, vueGatesPlugin } from '@/lib/gates';
import { vuetify } from '@/lib/vuetify';
import type { Auth } from '@/types/auth';

const appName = import.meta.env.VITE_APP_NAME || 'MKNX Jiu-Jitsu';

void createInertiaApp({
  title: (title) => (title ? `${title} - ${appName}` : appName),
  layout: (name, page) => {
    switch (true) {
      case name === 'memberships/Membership' || name === 'memberships/MembershipOptions':
        return (page.props.auth as Auth).user ? AppLayout : PublicLayout;
      case name === 'Welcome' || name === 'Pending':
        return PublicLayout;
      case name === 'auth/Impersonation':
        return AppLayout;
      case name.startsWith('auth/') ||
        name === 'memberships/Checkout' ||
        name === 'billing/Payment':
        return FocusLayout;
      case name.startsWith('settings/'):
        return [AppLayout, SettingsLayout];
      default:
        return AppLayout;
    }
  },
  withApp: (app, { page, ssr }) => {
    app.use(vuetify);
    app.use(vueGatesPlugin);
    initializeGates(app, page.props.auth, ssr);

    app.directive('focus', {
      mounted: (el: HTMLElement, shouldFocus) => {
        if (shouldFocus.value !== false) {
          el.focus();
        }
      },
    });
  },
  progress: {
    color: '#4B5563',
  },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
