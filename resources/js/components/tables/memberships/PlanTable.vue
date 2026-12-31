<script setup lang="ts">
import { formatCurrency } from '@/lib/formatters/number';
import type { Inertia } from '@/wayfinder/types';

type Plan = Inertia.Pages.Memberships.Plans['plans'][number];

defineEmits<{
  edit: [plan: Plan];
}>();

defineProps<{
  plans: Plan[];
}>();

const headers = [
  { title: 'Name', key: 'name', sortable: false },
  { title: 'Kind', key: 'kind.name', sortable: false },
  { title: 'Audience', key: 'audience.name', sortable: false },
  { title: 'Price', key: 'price', sortable: false },
  { title: 'Bill every', key: 'billing_interval', sortable: false },
  { title: 'Status', key: 'active', sortable: false },
  { title: 'Actions', key: 'actions', align: 'end' as const, sortable: false },
];
</script>

<template>
  <VDataTable :headers="headers" :items="plans" item-value="id" no-data-text="No memberships or stamp cards yet.">
    <template #item.price="{ item }">{{ formatCurrency(item.price, item.currency.value) }}</template>
    <template #item.billing_interval="{ item }">{{ item.billing_interval ?? 'One-time' }}</template>

    <template #item.active="{ item }">
      <VChip :color="item.active ? 'success' : undefined" size="small" variant="tonal">
        {{ item.active ? 'Published' : 'Draft' }}
      </VChip>
    </template>

    <template #item.actions="{ item }">
      <VBtn variant="text" color="primary" size="small" :aria-label="`Edit ${item.name}`" @click="$emit('edit', item)">
        Edit
      </VBtn>
    </template>
  </VDataTable>
</template>
