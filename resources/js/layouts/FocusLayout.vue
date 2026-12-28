<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import ImpersonationBanner from '@/components/auth/ImpersonationBanner.vue';
import AppLogoIcon from '@/components/branding/AppLogoIcon.vue';
import AppearanceMenu from '@/components/general/AppearanceMenu.vue';
import Toaster from '@/components/general/Toaster.vue';

import { home } from '@/wayfinder/routes';

withDefaults(
  defineProps<{
    maxWidth?: number;
  }>(),
  {
    maxWidth: 448,
  }
);
</script>

<template>
  <VApp>
    <VMain class="relative flex items-center justify-center bg-muted p-6 text-foreground md:p-10">
      <VContainer :max-width="maxWidth" class="p-0">
        <ImpersonationBanner />

        <Link :href="home()" aria-label="Home" class="mx-auto flex w-fit">
          <AppLogoIcon class="size-32 fill-current" />
        </Link>

        <slot />

        <div class="mt-4 flex justify-center">
          <AppearanceMenu />
        </div>
      </VContainer>
    </VMain>

    <Toaster />
  </VApp>
</template>
