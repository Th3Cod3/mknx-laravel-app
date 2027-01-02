<script setup lang="ts">
import { ref } from 'vue';

import { Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import Heading from '@/components/general/Heading.vue';
import PageContainer from '@/components/general/PageContainer.vue';
import PlanFormModal from '@/components/modals/memberships/PlanFormModal.vue';
import PlanTable from '@/components/tables/memberships/PlanTable.vue';

import type { Plan } from '@/types/memberships';
import { membership } from '@/wayfinder/routes';
import type { Inertia } from '@/wayfinder/types';

type PlansPage = Inertia.Pages.Memberships.Plans;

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
  <Head title="Manage plans & passes" />

  <PageContainer>
    <Heading
      title="Manage plans & passes"
      description="Members can see published plans. Drafts are visible only to staff."
    >
      <template #actions>
        <Link :as="VBtn" :href="membership()" variant="text" prepend-icon="mdi-eye-outline">Member view</Link>
        <VBtn variant="flat" color="secondary" prepend-icon="mdi-plus" @click="openPlanForm()"> Add plan or pass </VBtn>
      </template>
    </Heading>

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
  </PageContainer>
</template>
