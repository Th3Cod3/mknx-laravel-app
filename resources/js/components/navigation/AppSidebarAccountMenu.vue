<script setup lang="ts">
import { computed } from 'vue';

import { Link, router, usePage } from '@inertiajs/vue3';
import { VListItem } from 'vuetify/components';

import AppearanceMenuOptions from '@/components/general/AppearanceMenuOptions.vue';

import { logout } from '@/wayfinder/routes';
import { theme as themePreview } from '@/wayfinder/routes/development';
import { edit as profile } from '@/wayfinder/routes/profile';
import { edit as security } from '@/wayfinder/routes/security';

const page = usePage();
const canPreviewTheme = computed(() => page.props.auth.roles.some((role) => role === 'admin' || role === 'developer'));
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

        <VMenu submenu>
          <template #activator="{ props }">
            <VListItem
              v-bind="props"
              title="Tools"
              prepend-icon="mdi-tune-variant"
              append-icon="mdi-chevron-right"
              role="button"
              link
            />
          </template>

          <VList role="menu" aria-label="Tools" class="min-w-52">
            <div role="group" aria-label="Theme">
              <VListSubheader>Theme</VListSubheader>

              <AppearanceMenuOptions />
            </div>

            <template v-if="canPreviewTheme">
              <VDivider />

              <div role="group" aria-label="Developer tools">
                <VListSubheader>Developer tools</VListSubheader>

                <Link
                  :as="VListItem"
                  :href="themePreview()"
                  title="Theme preview"
                  prepend-icon="mdi-palette-outline"
                  color="primary"
                  role="menuitem"
                  :active="page.url.startsWith(themePreview.url())"
                />
              </div>
            </template>
          </VList>
        </VMenu>

        <VDivider />

        <VListItem title="Log out" prepend-icon="mdi-logout" data-test="logout-button" @click="handleLogout" />
      </VList>
    </VMenu>
  </VList>
</template>
