<script setup lang="ts">
import { ref } from 'vue';

import { Head } from '@inertiajs/vue3';

import ThemeComponentGallery from '@/components/general/ThemeComponentGallery.vue';

import { theme as themePreview } from '@/wayfinder/routes/development';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Theme preview', href: themePreview() }],
  },
});

const previewTheme = ref<'light' | 'dark'>('light');
</script>

<template>
  <Head title="Theme preview" />

  <VContainer>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-semibold">Theme preview</h1>

        <p class="mt-1 text-muted-foreground">
          Review shared theme colors and component variants in light and dark mode.
        </p>
      </div>

      <VBtnToggle v-model="previewTheme" mandatory color="primary" variant="outlined" aria-label="Preview theme">
        <VBtn value="light" prepend-icon="mdi-white-balance-sunny">Light</VBtn>

        <VBtn value="dark" prepend-icon="mdi-weather-night">Dark</VBtn>
      </VBtnToggle>
    </div>

    <VThemeProvider :theme="previewTheme" with-background>
      <div class="rounded-lg p-4 md:p-6">
        <ThemeComponentGallery />
      </div>
    </VThemeProvider>
  </VContainer>
</template>
