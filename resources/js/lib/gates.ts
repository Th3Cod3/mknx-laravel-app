import { router } from '@inertiajs/vue3';
import type { App, Plugin } from 'vue';
import VueGates from 'vue-gates';

import type { Auth } from '@/types/auth';

export const vueGatesPlugin = VueGates as unknown as Plugin;

export function initializeGates(app: App, auth: Auth, ssr: boolean): void {
  const hydrateGates = (auth: Auth) => {
    app.config.globalProperties.$gates.setPermissions(auth.permissions);
    app.config.globalProperties.$gates.setRoles(auth.roles);
  };

  hydrateGates(auth);
  if (!ssr) {
    router.on('navigate', (event) => hydrateGates(event.detail.page.props.auth));
  }
}
