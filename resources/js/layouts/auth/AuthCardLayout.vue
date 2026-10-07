<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import AppearanceMenu from '@/components/AppearanceMenu.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
  title?: string;
  description?: string;
}>();
</script>

<template>
  <VApp>
    <VMain
      class="relative flex items-center justify-center bg-muted p-6 text-foreground md:p-10"
    >
      <div class="absolute top-4 right-4 z-10">
        <AppearanceMenu />
      </div>

      <VContainer class="max-w-md p-0">
        <Link :href="home()" aria-label="Home" class="mx-auto mb-2 flex w-fit">
          <AppLogoIcon class="size-32 fill-current" />
        </Link>

        <VCard rounded="xl">
          <VCardItem class="px-10 pt-8 pb-0 text-center">
            <VCardTitle tag="h1">{{ title }}</VCardTitle>

            <VCardSubtitle v-if="description">{{ description }}</VCardSubtitle>
          </VCardItem>

          <VCardText class="px-10 py-8">
            <slot />
          </VCardText>
        </VCard>
      </VContainer>
    </VMain>
  </VApp>
</template>
