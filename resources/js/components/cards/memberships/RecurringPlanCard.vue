<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import { usePlanDisplay } from '@/composables/memberships/usePlanDisplay';

import { formatCurrency } from '@/lib/formatters/number';
import type { Plan } from '@/types/memberships';
import { start as startCheckout } from '@/wayfinder/routes/checkout';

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
        <div>
          <strong class="text-3xl font-semibold">{{ formatCurrency(plan.price, plan.currency.value) }}</strong>

          <span v-if="card.billingLabel" class="text-muted-foreground"> / {{ card.billingLabel }}</span>
        </div>

        <VIcon icon="mdi-calendar-refresh" size="40" color="primary" />
      </div>

      <div>
        <VChip prepend-icon="mdi-calendar-refresh" color="primary" variant="tonal"> Recurring subscription </VChip>
      </div>
    </VCardText>

    <VCardActions>
      <Link :as="VBtn" :href="startCheckout({ query: { plan_id: plan.id } })" color="primary" variant="flat">
        Choose {{ plan.name }}
      </Link>
    </VCardActions>
  </VCard>
</template>
