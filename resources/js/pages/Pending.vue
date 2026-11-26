<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import { home } from '@/wayfinder/routes';

defineProps<{
  title: string;
}>();
</script>

<template>
  <Head :title="title" />

  <VContainer class="flex min-h-[calc(100svh-var(--v-layout-top))] items-center justify-center px-5 py-16">
    <VCard variant="outlined" rounded="xl" class="w-full max-w-lg text-center">
      <VCardText class="px-6 py-12">
        <VIcon icon="mdi-hammer-wrench" size="48" color="primary" class="mb-5" />

        <h1 class="mb-3 text-3xl font-bold">{{ title }}</h1>

        <p class="mb-6 text-muted-foreground">This page is being prepared. Check back soon.</p>

        <Link :as="VBtn" :href="home()" color="primary" class="text-primary-foreground">Back to home</Link>
      </VCardText>
    </VCard>
  </VContainer>
</template>
