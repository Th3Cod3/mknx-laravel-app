<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import Heading from '@/components/general/Heading.vue';
import PageContainer from '@/components/general/PageContainer.vue';

import { membership } from '@/wayfinder/routes';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Plans & passes', href: membership() }],
  },
});

const categories = [
  {
    key: 'subscription',
    title: 'Adult memberships',
    action: 'View memberships',
    icon: 'mdi-calendar-refresh',
    description: 'Train regularly with a recurring or fixed-term membership.',
  },
  {
    key: 'kids',
    title: 'Kids memberships',
    action: 'View kids plans',
    icon: 'mdi-human-male-child',
    description: 'Choose a plan for your child and manage it as their guardian.',
  },
  {
    key: 'stamp_card',
    title: 'Stamp cards',
    action: 'View stamp cards',
    icon: 'mdi-ticket-outline',
    description: 'Pay for a set number of visits. Each training session uses one stamp.',
  },
] as const;
</script>

<template>
  <Head title="Plans & passes" />

  <PageContainer>
    <Heading title="Plans & passes" description="Choose who’s training or browse passes by visit." />

    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
      <VCard v-for="category in categories" :key="category.key" variant="flat">
        <VCardText class="flex h-full flex-col items-start gap-4">
          <VIcon :icon="category.icon" color="primary" size="32" />
          <div class="grid grow content-start gap-2">
            <h2 class="m-0 text-xl font-semibold">{{ category.title }}</h2>
            <span class="text-muted-foreground">{{ category.description }}</span>
          </div>
          <Link
            :as="VBtn"
            :href="membership({ query: { category: category.key } })"
            color="primary"
            variant="tonal"
            append-icon="mdi-arrow-right"
          >
            {{ category.action }}
          </Link>
        </VCardText>
      </VCard>
    </div>
  </PageContainer>
</template>
