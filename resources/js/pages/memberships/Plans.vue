<script setup lang="ts">
import { ref } from 'vue';

import { Head } from '@inertiajs/vue3';

import PlanFormModal from '@/components/modals/memberships/PlanFormModal.vue';
import PlanTable from '@/components/tables/memberships/PlanTable.vue';

import type { Inertia } from '@/wayfinder/types';

type PlansPage = Inertia.Pages.Memberships.Plans;
type Plan = PlansPage['plans'][number];

// Inertia sends Laravel's data wrapper, while Wayfinder generates the resource rows.
type Props = Pick<PlansPage, 'kinds' | 'audiences' | 'currencies'> & { plans: { data: PlansPage['plans'] } };

defineProps<Props>();

const selectedPlan = ref<Plan | null>(null);
const planFormOpen = ref(false);

function openPlanForm(plan: Plan | null = null) {
  selectedPlan.value = plan;
  planFormOpen.value = true;
}
</script>

<template>
  <Head title="Manage memberships & stamp cards" />

  <VContainer class="max-w-6xl py-10">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
      <h1 class="text-3xl font-bold">Memberships & stamp cards</h1>

      <VBtn variant="flat" color="secondary" prepend-icon="mdi-plus" @click="openPlanForm()">
        Add membership or stamp card
      </VBtn>
    </div>

    <VCard variant="flat">
      <PlanTable :plans="plans.data" @edit="openPlanForm" />
    </VCard>

    <PlanFormModal
      v-model:is-open="planFormOpen"
      :plan="selectedPlan"
      :kinds="kinds"
      :audiences="audiences"
      :currencies="currencies"
    />
  </VContainer>
</template>
