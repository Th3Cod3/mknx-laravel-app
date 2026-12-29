<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import Heading from '@/components/general/Heading.vue';
import PageContainer from '@/components/general/PageContainer.vue';

import { home } from '@/wayfinder/routes';

defineProps<{
  title: string;
}>();
</script>

<template>
  <Head :title="title" />

  <PageContainer narrow class="min-h-[calc(100svh-var(--v-layout-top))] place-items-center">
    <VCard variant="outlined" rounded="xl" class="w-full max-w-lg text-center">
      <VCardText class="grid justify-items-center gap-6 px-6 py-8">
        <VIcon icon="mdi-hammer-wrench" size="48" color="primary" />

        <Heading :title="title" description="This page is being prepared. Check back soon." />

        <Link :as="VBtn" :href="home()" color="primary" class="text-primary-foreground">Back to home</Link>
      </VCardText>
    </VCard>
  </PageContainer>
</template>
