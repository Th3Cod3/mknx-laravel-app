<script setup lang="ts">
import type { ImpersonationUserPage } from '@/types/impersonation';

defineEmits<{
  page: [value: number];
  impersonate: [userId: string];
}>();

defineProps<{
  users: ImpersonationUserPage;
  loading: boolean;
  processing: boolean;
}>();

const headers = [
  { title: 'Name', key: 'name', sortable: false },
  { title: 'Email', key: 'email', sortable: false },
  { title: 'Actions', key: 'actions', align: 'end' as const, sortable: false },
];
</script>

<template>
  <VDataTableServer
    :headers="headers"
    :items="users.data"
    :items-length="users.meta.total"
    :page="users.meta.current_page"
    :items-per-page="users.meta.per_page"
    :items-per-page-options="[users.meta.per_page]"
    :loading="loading"
    item-value="id"
    no-data-text="No users match this search."
    @update:page="$emit('page', $event)"
  >
    <template #item.name="{ item }">{{ item.name || 'User without a profile' }}</template>

    <template #item.actions="{ item }">
      <VBtn
        color="primary"
        variant="tonal"
        size="small"
        :disabled="loading || processing"
        @click="$emit('impersonate', item.id)"
      >
        Impersonate
      </VBtn>
    </template>
  </VDataTableServer>
</template>
