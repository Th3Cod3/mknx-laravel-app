<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import { formatCurrency } from '@/lib/formatters/number';
import { dashboard } from '@/wayfinder/routes';
import { pay } from '@/wayfinder/routes/checkout';
import type { Inertia } from '@/wayfinder/types';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
  },
});

// The resource collection is wrapped in data by Inertia.
defineProps<{
  pendingPayments: { data: Inertia.Pages.Members.Dashboard['pendingPayments'] };
}>();
</script>

<template>
  <Head title="Dashboard" />

  <VContainer class="grid gap-4">
    <VCard v-if="pendingPayments.data.length" title="Pending payments" variant="flat">
      <VCardText class="grid gap-4">
        <div
          v-for="payment in pendingPayments.data"
          :key="payment.id"
          class="flex flex-wrap items-center justify-between gap-3"
        >
          <div class="grid min-w-0 gap-1 wrap-anywhere">
            <strong>{{ payment.plan_name }} · {{ formatCurrency(payment.price, payment.currency.value) }}</strong>

            <span>For {{ payment.person_name }}</span>
          </div>

          <Link
            v-if="payment.checkout_id"
            :as="VBtn"
            :href="pay([payment.checkout_id, payment.id])"
            color="primary"
            :aria-label="`Review payment for ${payment.plan_name} · ${payment.person_name}`"
          >
            Review payment
          </Link>

          <span v-else>Contact staff to review this payment.</span>
        </div>
      </VCardText>
    </VCard>

    <VCard title="Welcome to MKNX Jiu-Jitsu" subtitle="Your account" variant="outlined">
      <VCardText>Use the Settings menu to manage your profile and security.</VCardText>
    </VCard>
  </VContainer>
</template>
