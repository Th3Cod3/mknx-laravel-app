<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { VListItem } from 'vuetify/components';

import { dashboard } from '@/routes';
import { edit as profile } from '@/routes/profile';
import { edit as security } from '@/routes/security';

const page = usePage();
const opened = ref<string[]>(page.url.startsWith('/settings/') ? ['settings'] : []);

watch(
  () => page.url,
  (url) => {
    if (url.startsWith('/settings/')) opened.value = ['settings'];
  }
);
</script>

<template>
  <VList v-model:opened="opened" nav aria-label="Main navigation">
    <Link
      :as="VListItem"
      :href="dashboard()"
      title="Dashboard"
      prepend-icon="mdi-view-dashboard-outline"
      color="primary"
      :active="page.url.startsWith(dashboard.url())"
    />
    <VListGroup value="settings">
      <template #activator="{ props }">
        <VListItem
          v-bind="props"
          title="Settings"
          prepend-icon="mdi-cog-outline"
          color="primary"
          :active="page.url.startsWith('/settings/')"
        />
      </template>
      <Link
        :as="VListItem"
        :href="profile()"
        title="Profile"
        color="primary"
        :active="page.url.startsWith(profile.url())"
      />
      <Link
        :as="VListItem"
        :href="security()"
        title="Security"
        color="primary"
        :active="page.url.startsWith(security.url())"
      />
    </VListGroup>
  </VList>
</template>
