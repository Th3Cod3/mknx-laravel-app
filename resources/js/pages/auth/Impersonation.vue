<script setup lang="ts">
import { ref, watch } from 'vue';

import { Head, router } from '@inertiajs/vue3';

import ImpersonationUserTable from '@/components/tables/auth/ImpersonationUserTable.vue';

import type { ImpersonationUserPage } from '@/types/impersonation';
import { index, store } from '@/wayfinder/routes/impersonation';
import { App, type Inertia } from '@/wayfinder/types';

import ImpersonationController = App.Http.Controllers.Auth.ImpersonationController;

type Props = Pick<Inertia.Pages.Auth.Impersonation, 'filters'> & { users: ImpersonationUserPage };
type IndexRequest = ImpersonationController.Index.Request;
type StoreRequest = ImpersonationController.Store.Request;

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Impersonate user', href: index() }],
  },
});

const { filters } = defineProps<Props>();

const search = ref(filters.search);
const loading = ref(false);
const processing = ref(false);

watch(
  () => filters.search,
  (appliedSearch) => {
    search.value = appliedSearch;
  }
);

function loadUsers(query: IndexRequest, only?: string[]) {
  router.get(index.url(), query, {
    only,
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onStart: () => {
      loading.value = true;
    },
    onFinish: () => {
      loading.value = false;
    },
  });
}

function applySearch() {
  loadUsers({ search: search.value ?? '' });
}

function resetSearch() {
  search.value = '';
  applySearch();
}

function paginate(page: number) {
  loadUsers({ search: filters.search, page }, ['users']);
}

function impersonate(userId: StoreRequest['user_id']) {
  const data: StoreRequest = { user_id: userId };

  router.flushAll();
  router.post(store.url(), data, {
    onStart: () => {
      processing.value = true;
    },
    onFinish: () => {
      processing.value = false;
    },
  });
}
</script>

<template>
  <Head title="Impersonate user" />

  <VContainer class="max-w-6xl py-10">
    <h1 class="mb-2 text-3xl font-bold">Impersonate user</h1>

    <p class="mb-6 text-muted-foreground">
      View the app with a user's access and permissions, then return to your admin account. Admin and developer accounts
      are excluded.
    </p>

    <VCard variant="flat" class="mb-6">
      <VCardText>
        <form class="grid gap-4" @submit.prevent="applySearch">
          <VTextField
            v-model="search"
            label="Search users"
            placeholder="Name or email"
            prepend-inner-icon="mdi-magnify"
            maxlength="100"
            clearable
            hide-details
            @click:clear="search = ''"
          />

          <div class="flex gap-2">
            <VBtn type="submit" color="primary" variant="flat" :loading="loading">Search</VBtn>

            <VBtn variant="text" :disabled="loading" @click="resetSearch">Clear search</VBtn>
          </div>
        </form>
      </VCardText>
    </VCard>

    <VCard variant="flat">
      <ImpersonationUserTable
        :users="users"
        :loading="loading"
        :processing="processing"
        @page="paginate"
        @impersonate="impersonate"
      />
    </VCard>
  </VContainer>
</template>
