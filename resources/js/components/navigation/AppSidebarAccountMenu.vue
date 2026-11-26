<script setup lang="ts">
import { computed } from 'vue';

import { Link, router, usePage } from '@inertiajs/vue3';
import { VListItem } from 'vuetify/components';

import { logout } from '@/wayfinder/routes';
import { edit as profile } from '@/wayfinder/routes/profile';
import { edit as security } from '@/wayfinder/routes/security';

const page = usePage();
const memberName = computed(() => {
  const person = page.props.auth.user?.person;
  return [person?.first_name, person?.last_name].filter(Boolean).join(' ') || 'Your account';
});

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
          :title="memberName"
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
        <Link
          :as="VListItem"
          :href="profile()"
          title="Profile"
          prepend-icon="mdi-account-outline"
          color="primary"
          :active="page.url.startsWith(profile.url())"
        />

        <Link
          :as="VListItem"
          :href="security()"
          title="Security"
          prepend-icon="mdi-shield-lock-outline"
          color="primary"
          :active="page.url.startsWith(security.url())"
        />

        <VDivider />

        <VListItem title="Log out" prepend-icon="mdi-logout" data-test="logout-button" @click="handleLogout" />
      </VList>
    </VMenu>
  </VList>
</template>
