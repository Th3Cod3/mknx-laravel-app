<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { VListItem } from 'vuetify/components';

import { dashboard } from '@/wayfinder/routes';
import { membership } from '@/wayfinder/routes';
import { index as identityReview } from '@/wayfinder/routes/identity';
import { index as plans } from '@/wayfinder/routes/plans';
import { index as staffPurchases } from '@/wayfinder/routes/purchases';

const page = usePage();
const canManagePlans = page.props.auth.permissions.includes('plan.list');
const canReviewPeople = page.props.auth.permissions.includes('person.review');
const canViewPurchases = page.props.auth.permissions.includes('purchase.list');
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
  </VList>
</template>
