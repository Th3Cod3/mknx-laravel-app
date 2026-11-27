<script setup lang="ts">
import { computed } from 'vue';

import { Link, usePage } from '@inertiajs/vue3';
import { VListItem } from 'vuetify/components';

import { dashboard } from '@/wayfinder/routes';
import { membership } from '@/wayfinder/routes';
import { theme as themePreview } from '@/wayfinder/routes/development';
import { index as identityReview } from '@/wayfinder/routes/identity';
import { index as impersonation } from '@/wayfinder/routes/impersonation';
import { index as plans } from '@/wayfinder/routes/plans';
import { index as staffPurchases } from '@/wayfinder/routes/purchases';

const page = usePage();
const canManagePlans = computed(() => page.props.auth.permissions.includes('plan.list'));
const canReviewPeople = computed(() => page.props.auth.permissions.includes('person.review'));
const canViewPurchases = computed(() => page.props.auth.permissions.includes('purchase.list'));
const canPreviewTheme = computed(() => page.props.auth.roles.some((role) => ['admin', 'developer'].includes(role)));
const canImpersonate = computed(() => page.props.auth.roles.includes('admin') && !page.props.auth.impersonating);
</script>

<template>
  <VList nav aria-label="Main navigation">
    <Link
      :as="VListItem"
      :href="dashboard()"
      title="Dashboard"
      prepend-icon="mdi-view-dashboard-outline"
      color="primary"
      :active="page.url.startsWith(dashboard.url())"
    />

    <Link
      :as="VListItem"
      :href="membership()"
      title="Memberships"
      prepend-icon="mdi-card-account-details-outline"
      color="primary"
    />

    <Link
      v-if="canManagePlans"
      :as="VListItem"
      :href="plans()"
      title="Manage options"
      prepend-icon="mdi-cog-outline"
      color="primary"
    />

    <Link
      v-if="canReviewPeople"
      :as="VListItem"
      :href="identityReview()"
      title="Identity review"
      prepend-icon="mdi-account-check-outline"
      color="primary"
    />

    <Link
      v-if="canViewPurchases"
      :as="VListItem"
      :href="staffPurchases()"
      title="Purchase history"
      prepend-icon="mdi-receipt-text-outline"
      color="primary"
    />

    <Link
      v-if="canPreviewTheme"
      :as="VListItem"
      :href="themePreview()"
      title="Theme preview"
      prepend-icon="mdi-palette-outline"
      color="primary"
      :active="page.url.startsWith(themePreview.url())"
    />
    <Link
      v-if="canImpersonate"
      :as="VListItem"
      :href="impersonation()"
      title="Impersonate user"
      prepend-icon="mdi-account-switch-outline"
      color="primary"
      :active="page.url.startsWith(impersonation.url())"
    />
  </VList>
</template>
