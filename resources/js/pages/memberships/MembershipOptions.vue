<script setup lang="ts">
import type { Component } from 'vue';

import { Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import FixedPlanCard from '@/components/cards/memberships/FixedPlanCard.vue';
import RecurringPlanCard from '@/components/cards/memberships/RecurringPlanCard.vue';
import StampCardPlanCard from '@/components/cards/memberships/StampCardPlanCard.vue';
import Heading from '@/components/general/Heading.vue';
import PageContainer from '@/components/general/PageContainer.vue';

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

  <PageContainer>
    <div class="grid gap-4">
      <Link
        :as="VBtn"
        :href="membership()"
        prepend-icon="mdi-arrow-left"
        color="primary"
        variant="text"
        class="justify-self-start"
      >
        All access categories
      </Link>

      <Heading :title="headings[category]" />
    </div>

    <VAlert v-if="plans.data.length === 0" type="info" variant="tonal">
      No {{ headings[category].toLowerCase() }} are currently available. Please check back soon.
    </VAlert>

    <div v-else class="grid grid-cols-1 items-start gap-4 md:grid-cols-2">
      <component v-for="plan in plans.data" :is="planCards[plan.kind.value]" :key="plan.id" :plan="plan" />
    </div>
  </PageContainer>
</template>
