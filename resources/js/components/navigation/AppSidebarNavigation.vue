<script setup lang="ts">
import { computed } from 'vue';

import { Link, usePage } from '@inertiajs/vue3';
import { VListItem } from 'vuetify/components';

import { dashboard, membership, schedule } from '@/wayfinder/routes';
import { index as impersonation } from '@/wayfinder/routes/impersonation';
import { index as plans } from '@/wayfinder/routes/plans';
import { index as wordpressImport } from '@/wayfinder/routes/wordpress-import';

const page = usePage();
const currentPath = computed(() => page.url.split(/[?#]/, 1)[0]);

const canImpersonate = computed(() => page.props.auth.roles.includes('admin') && !page.props.auth.impersonating);

const sections = computed(() => {
  const { permissions } = page.props.auth;

  return [
    {
      title: 'My account',
      links: [
        { title: 'Dashboard', route: dashboard(), icon: 'mdi-view-dashboard-outline', visible: true },
        { title: 'Schedule', route: schedule(), icon: 'mdi-calendar-outline', visible: true },
        { title: 'Plans & passes', route: membership(), icon: 'mdi-card-account-details-outline', visible: true },
      ],
    },
    {
      title: 'Plans & billing',
      links: [
        {
          title: 'Manage plans & passes',
          route: plans(),
          icon: 'mdi-cog-outline',
          visible: permissions.includes('plan.list'),
        },
        {
          title: 'WordPress import',
          route: wordpressImport(),
          icon: 'mdi-file-import-outline',
          visible: page.props.auth.roles.includes('admin') && !page.props.auth.impersonating,
        },
      ],
    },
  ]
    .map((section) => ({ ...section, links: section.links.filter((link) => link.visible) }))
    .filter((section) => section.links.length > 0);
});

function isActive(url: string) {
  return currentPath.value === url || currentPath.value?.startsWith(`${url}/`);
}
</script>

<template>
  <nav aria-label="Main navigation">
    <VList v-for="section in sections" :key="section.title" :aria-label="section.title" nav density="compact">
      <VListSubheader>{{ section.title }}</VListSubheader>

      <Link
        v-for="link in section.links"
        :key="link.route.url"
        :as="VListItem"
        :href="link.route"
        :title="link.title"
        :prepend-icon="link.icon"
        color="primary"
        :active="isActive(link.route.url)"
        :aria-current="isActive(link.route.url) ? 'page' : undefined"
      />
    </VList>

    <VList v-if="canImpersonate" nav>
      <Link
        :as="VListItem"
        :href="impersonation()"
        title="Impersonate user"
        prepend-icon="mdi-account-switch-outline"
        color="primary"
        :active="page.url.startsWith(impersonation.url())"
      />
    </VList>
  </nav>
</template>
