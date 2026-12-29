<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import Heading from '@/components/general/Heading.vue';
import PageContainer from '@/components/general/PageContainer.vue';

import { membership } from '@/wayfinder/routes';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Memberships', href: membership() }],
  },
});

const categories = [
  {
    key: 'stamp_card',
    title: 'Stamp cards',
    action: 'View stamp cards',
    icon: 'mdi-ticket-outline',
    description: 'Choose a stamp card with one or more training visits.',
  },
  {
    key: 'subscription',
    title: 'Memberships',
    action: 'View memberships',
    icon: 'mdi-calendar-refresh',
    description: 'Explore ongoing and fixed-duration memberships for adults.',
  },
  {
    key: 'kids',
    title: 'Kids memberships',
    action: 'View Kids memberships',
    icon: 'mdi-human-male-child',
    description: 'Find access for children, purchased and managed by a guardian.',
  },
] as const;
</script>

<template>
  <Head title="Memberships and stamp cards" />

  <PageContainer>
    <Heading
      title="Choose your access"
      description="What kind of access are you looking for? Choose a category to explore memberships and stamp cards."
    />

    <div class="grid gap-4 md:grid-cols-3">
      <VCard v-for="category in categories" :key="category.key" variant="flat" class="flex flex-col">
        <VCardItem :prepend-icon="category.icon" :title="category.title" />

        <VCardText class="grow">{{ category.description }}</VCardText>

        <VCardActions>
          <Link :as="VBtn" :href="membership({ query: { category: category.key } })" color="primary" variant="flat">
            {{ category.action }}
          </Link>
        </VCardActions>
      </VCard>
    </div>
  </PageContainer>
</template>
