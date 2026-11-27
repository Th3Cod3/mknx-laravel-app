<script setup lang="ts">
import { ref, watch } from 'vue';

import { Link, usePage } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

import ImpersonationBanner from '@/components/auth/ImpersonationBanner.vue';
import AppLogoIcon from '@/components/branding/AppLogoIcon.vue';
import AppearanceMenu from '@/components/general/AppearanceMenu.vue';
import Toaster from '@/components/general/Toaster.vue';
import AppSidebarAccountMenu from '@/components/navigation/AppSidebarAccountMenu.vue';
import AppSidebarNavigation from '@/components/navigation/AppSidebarNavigation.vue';

import { home } from '@/wayfinder/routes';
import type { BreadcrumbItem } from '@/types';

withDefaults(
  defineProps<{
    breadcrumbs?: BreadcrumbItem[];
  }>(),
  {
    breadcrumbs: () => [],
  }
);

const page = usePage();
const { mobile } = useDisplay();
const desktopOpen = ref(page.props.sidebarOpen);
const drawer = ref(false);

watch(
  mobile,
  (isMobile) => {
    drawer.value = isMobile ? false : desktopOpen.value;
  },
  { immediate: true }
);

watch(
  () => page.url,
  () => {
    closeMobileDrawer();
  }
);

function toggleDrawer() {
  drawer.value = !drawer.value;

  if (!mobile.value) {
    desktopOpen.value = drawer.value;
    document.cookie = `sidebar_state=${drawer.value};path=/;max-age=604800;SameSite=Lax`;
  }
}

function closeMobileDrawer() {
  if (mobile.value) {
    drawer.value = false;
  }
}
</script>

<template>
  <VApp>
    <VNavigationDrawer
      v-model="drawer"
      :temporary="mobile"
      :disable-resize-watcher="true"
      width="256"
      color="surface"
      border
    >
      <template #prepend>
        <Link
          :href="home()"
          class="flex items-center gap-3 px-4 py-5 text-foreground no-underline"
          aria-label="MKNX Jiu-Jitsu home"
        >
          <AppLogoIcon class="size-10" />

          <span class="font-semibold">MKNX Jiu-Jitsu</span>
        </Link>
      </template>

      <AppSidebarNavigation />

      <template #append>
        <VDivider />

        <AppSidebarAccountMenu />
      </template>
    </VNavigationDrawer>

    <VAppBar flat border color="surface">
      <VBtn icon="mdi-menu" variant="text" aria-label="Toggle navigation" @click="toggleDrawer" />

      <VBreadcrumbs v-if="breadcrumbs.length" :items="breadcrumbs.map(({ title }) => title)" class="min-w-0 px-2">
        <template #item="{ item, index }">
          <li class="v-breadcrumbs-item min-w-0">
            <Link
              v-if="index < breadcrumbs.length - 1"
              :href="breadcrumbs[index]!.href"
              class="text-foreground no-underline"
            >
              {{ item.title }}
            </Link>

            <span v-else class="truncate" aria-current="page">{{ item.title }}</span>
          </li>
        </template>
      </VBreadcrumbs>

      <span v-else class="font-semibold">Dashboard</span>

      <VSpacer />

      <AppearanceMenu />
    </VAppBar>

    <VMain class="min-w-0 overflow-x-clip">
      <ImpersonationBanner />

      <slot />
    </VMain>

    <Toaster />
  </VApp>
</template>
