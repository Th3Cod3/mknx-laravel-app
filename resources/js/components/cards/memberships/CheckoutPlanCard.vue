<script setup lang="ts">
import { computed } from 'vue';

import { Link } from '@inertiajs/vue3';

import { usePlanDisplay } from '@/composables/memberships/usePlanDisplay';

import { formatCurrency } from '@/lib/formatters/number';
import type { Plan } from '@/types/memberships';
import { membership } from '@/wayfinder/routes';

const { plan } = defineProps<{
  plan: Plan;
}>();

const planDisplay = usePlanDisplay(() => plan);
const isChildPlan = computed(() => plan.audience.value === 'child');
const billingSummary = computed(() => {
  if (plan.kind.value === 'recurring') {
    if (isChildPlan.value) {
      return `per ${planDisplay.value.billingLabel} per child`;
    }
    return `per ${planDisplay.value.billingLabel}`;
  }
  return isChildPlan.value ? 'one-time payment per child' : 'one-time payment';
});
</script>

<template>
  <VCard variant="flat" rounded="xl">
    <VCardItem
      prepend-icon="mdi-ticket-confirmation-outline"
      :title="plan.name"
      :subtitle="planDisplay.audienceLabel"
    />

    <VCardText class="flex flex-wrap items-baseline gap-x-2">
      <strong class="text-xl">{{ formatCurrency(plan.price, plan.currency.value) }}</strong>

      <span class="text-base">{{ billingSummary }}</span>
    </VCardText>

    <VList class="mt-4" :lines="false" bg-color="transparent" slim>
      <VListItem
        v-if="planDisplay.stampsLabel"
        prepend-icon="mdi-ticket-confirmation-outline"
        title="Included visits"
        :subtitle="planDisplay.stampsLabel"
      />

      <VListItem
        v-if="planDisplay.validityLabel"
        prepend-icon="mdi-clock-outline"
        title="Validity"
        :subtitle="planDisplay.validityLabel"
      />

      <VListItem
        v-if="plan.weekly_limit"
        prepend-icon="mdi-calendar-week-outline"
        title="Weekly limit"
        :subtitle="`Up to ${plan.weekly_limit} ${plan.weekly_limit === 1 ? 'visit' : 'visits'} per week`"
      />

      <VListItem v-if="isChildPlan" prepend-icon="mdi-account-child-outline">
        Each child gets a separate membership.
      </VListItem>
    </VList>

    <VCardText>
      <Link :href="membership()" class="underline">Change plan</Link>
    </VCardText>
  </VCard>
</template>
