<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { VListItem } from 'vuetify/components';

import { logout } from '@/routes';
import { edit as profile } from '@/routes/profile';

const page = usePage();

function handleLogout() {
  router.flushAll();
  router.post(logout.url());
}
</script>

<template>
  <VList nav>
    <VMenu location="top end">
      <template #activator="{ props }">
        <VListItem
          v-bind="props"
          :title="page.props.auth.user?.name"
          :subtitle="page.props.auth.user?.email"
          append-icon="mdi-chevron-up"
          rounded="lg"
          data-test="sidebar-menu-button"
        >
          <template #prepend>
            <VAvatar color="surface-variant" size="36">
              <VIcon icon="mdi-account" color="primary" />
            </VAvatar>
          </template>
        </VListItem>
      </template>

      <VList aria-label="Account" class="min-w-52">
        <Link :as="VListItem" :href="profile()" title="Settings" prepend-icon="mdi-cog-outline" />
        <VDivider />
        <VListItem
          type="button"
          tag="button"
          title="Log out"
          prepend-icon="mdi-logout"
          data-test="logout-button"
          @click="handleLogout"
        />
      </VList>
    </VMenu>
  </VList>
</template>
