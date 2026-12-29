<script setup lang="ts">
import { ref } from 'vue';

import { Head } from '@inertiajs/vue3';

import Heading from '@/components/general/Heading.vue';
import PageContainer from '@/components/general/PageContainer.vue';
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

  <PageContainer>
    <Heading
      title="Theme preview"
      description="Review shared theme colors and component variants in light and dark mode."
    >
      <template #actions>
        <VBtnToggle v-model="previewTheme" mandatory color="primary" variant="outlined" aria-label="Preview theme">
          <VBtn value="light" prepend-icon="mdi-white-balance-sunny">Light</VBtn>

          <VBtn value="dark" prepend-icon="mdi-weather-night">Dark</VBtn>
        </VBtnToggle>
      </template>
    </Heading>

    <VThemeProvider :theme="previewTheme" with-background>
      <ThemeComponentGallery />
    </VThemeProvider>
  </PageContainer>
</template>
