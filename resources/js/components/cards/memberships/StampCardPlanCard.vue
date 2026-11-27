<script setup lang="ts">
import { usePlanDisplay } from '@/composables/memberships/usePlanDisplay';

import { formatCurrency } from '@/lib/formatters/number';
import type { Plan } from '@/types/memberships';

const { plan } = defineProps<{
  plan: Plan;
}>();
const card = usePlanDisplay(() => plan);
</script>

<template>
  <VCard variant="flat">
    <VCardTitle>{{ plan.name }}</VCardTitle>

    <VCardSubtitle>{{ card.audienceLabel }}</VCardSubtitle>

    <VCardText class="flex flex-col gap-2">
      <p class="m-0">{{ plan.description }}</p>

      <div class="flex items-center justify-between gap-4 py-2">
        <strong class="text-3xl font-semibold">{{ formatCurrency(plan.price, plan.currency.value) }}</strong>

        <VIcon icon="mdi-ticket-confirmation-outline" size="40" color="primary" />
      </div>

      <div v-if="card.stampsLabel">
        <VChip prepend-icon="mdi-check-decagram-outline" color="primary" variant="tonal">
          {{ card.stampsLabel }}
        </VChip>
      </div>
    </VCardText>
  </VCard>
</template>
