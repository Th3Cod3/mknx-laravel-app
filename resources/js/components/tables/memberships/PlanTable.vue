<script setup lang="ts">
import { formatCurrency } from '@/lib/formatters/number';
import type { Plan } from '@/types/memberships';

defineEmits<{
  edit: [plan: Plan];
}>();

defineProps<{
  plans: Plan[];
}>();

const headers = [
  { title: 'Plan or pass', key: 'name', sortable: false },
  { title: 'Type', key: 'kind.name', sortable: false },
  { title: 'Audience', key: 'audience.name', sortable: false },
  { title: 'Price', key: 'price', align: 'end' as const, sortable: false },
  { title: 'Billing', key: 'billing_interval', sortable: false },
  { title: 'Status', key: 'active', sortable: false },
  { title: 'Actions', key: 'actions', align: 'end' as const, sortable: false },
];
</script>

<template>
  <VDataTable :headers="headers" :items="plans" item-value="id" no-data-text="No memberships or stamp cards yet.">
    <template #item.name="{ item }">
      <strong class="wrap-anywhere">{{ item.name }}</strong>
    </template>
    <template #item.price="{ item }">
      <span class="whitespace-nowrap tabular-nums">{{ formatCurrency(item.price, item.currency.value) }}</span>
    </template>
    <template #item.billing_interval="{ item }">{{
      item.billing_interval ? `Every ${item.billing_interval}` : 'One-time'
    }}</template>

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
