<script setup lang="ts">
import type { Component } from 'vue';

import { Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import FixedPlanCard from '@/components/cards/memberships/FixedPlanCard.vue';
import RecurringPlanCard from '@/components/cards/memberships/RecurringPlanCard.vue';
import StampCardPlanCard from '@/components/cards/memberships/StampCardPlanCard.vue';

import type { Plan } from '@/types/memberships';
import { membership } from '@/wayfinder/routes';

type Category = 'stamp_card' | 'subscription' | 'kids';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Memberships', href: membership() }],
  },
});

defineProps<{
  category: Category;
  plans: { data: Plan[] };
}>();
const headings: Record<Category, string> = {
  stamp_card: 'Stamp cards',
  subscription: 'Memberships',
  kids: 'Kids memberships',
};
const planCards: Record<string, Component> = {
  stamp_card: StampCardPlanCard,
  recurring: RecurringPlanCard,
  fixed: FixedPlanCard,
};
</script>

<template>
  <Head :title="headings[category]" />

  <VContainer>
    <Link :as="VBtn" :href="membership()" prepend-icon="mdi-arrow-left" color="primary" variant="text">
      All access categories
    </Link>

    <h1 class="mx-0 mt-4 mb-6 text-2xl leading-tight font-normal">{{ headings[category] }}</h1>

    <VAlert v-if="plans.data.length === 0" type="info" variant="tonal">
      No {{ headings[category].toLowerCase() }} are currently available. Please check back soon.
    </VAlert>

    <VRow v-else>
      <VCol v-for="plan in plans.data" :key="plan.id" cols="12" md="6">
        <component :is="planCards[plan.kind.value]" :plan="plan" />
      </VCol>
    </VRow>
  </VContainer>
</template>
