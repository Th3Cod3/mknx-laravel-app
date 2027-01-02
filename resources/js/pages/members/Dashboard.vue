<script setup lang="ts">
import { computed } from 'vue';

import { Head, Link, usePage } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import Heading from '@/components/general/Heading.vue';
import PageContainer from '@/components/general/PageContainer.vue';

import { formatDate } from '@/lib/formatters/date';
import { formatCurrency } from '@/lib/formatters/number';
import { dashboard, membership } from '@/wayfinder/routes';
import { pay } from '@/wayfinder/routes/checkout';
import type { Inertia } from '@/wayfinder/types';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
  },
});

// The resource collection is wrapped in data by Inertia.
defineProps<{
  access: { data: Inertia.Pages.Members.Dashboard['access'] };
  pendingPayments: { data: Inertia.Pages.Members.Dashboard['pendingPayments'] };
}>();

const page = usePage();
const firstName = computed(() => page.props.auth.user?.person?.first_name?.trim());
</script>

<template>
  <Head title="Dashboard" />

  <PageContainer>
    <Heading :title="firstName ? `Welcome back, ${firstName}` : 'Member dashboard'">
      <template #actions>
        <Link :as="VBtn" :href="membership()" color="primary" variant="flat" append-icon="mdi-arrow-right">
          Plans & passes
        </Link>
      </template>
    </Heading>

    <VCard v-if="pendingPayments.data.length" variant="flat">
      <VCardText class="grid gap-3">
        <h2 class="m-0 flex items-center gap-2 text-base font-semibold">
          <VIcon icon="mdi-credit-card-outline" size="20" color="primary" />

          Pending payments
        </h2>

        <div
          v-for="payment in pendingPayments.data"
          :key="payment.id"
          class="flex flex-wrap items-center justify-between gap-3"
        >
          <div class="grid min-w-0 gap-1 wrap-anywhere">
            <strong class="text-base">
              {{ payment.plan_name }} ·
              <span class="whitespace-nowrap tabular-nums">{{
                formatCurrency(payment.price, payment.currency.value)
              }}</span>
            </strong>

            <span class="text-sm text-muted-foreground">For {{ payment.person_name }}</span>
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

    <section v-if="access.data.length" class="grid gap-3">
      <h2 class="m-0 text-xl font-semibold">Active memberships</h2>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        <VCard v-for="grant in access.data" :key="grant.id" variant="flat">
          <VCardText class="grid gap-2 wrap-anywhere [&>*]:m-0">
            <div class="flex items-center justify-between gap-3">
              <span class="text-sm">{{ grant.person.name }}</span>
              <VChip size="small" color="success" variant="tonal">Active</VChip>
            </div>
            <h3 class="m-0 text-lg font-semibold">{{ grant.plan_name }}</h3>
            <p v-if="grant.remaining_visits !== null" class="text-2xl font-semibold tabular-nums">
              {{ grant.remaining_visits }}
              <span class="text-sm font-normal"
                >{{ Number(grant.remaining_visits) === 1 ? 'visit' : 'visits' }} remaining</span
              >
            </p>

            <VProgressLinear
              v-if="grant.remaining_visits !== null && Number(grant.total_visits) >= Number(grant.remaining_visits)"
              :model-value="Number(grant.remaining_visits)"
              :max="Number(grant.total_visits)"
              :aria-label="`Visits remaining for ${grant.person.name} · ${grant.plan_name}`"
              :aria-valuetext="`${grant.remaining_visits} of ${grant.total_visits}`"
              color="primary"
              height="6"
              rounded
            />
            <div class="flex items-center gap-2 text-sm text-muted-foreground">
              <VIcon icon="mdi-calendar-outline" size="18" />
              <time v-if="grant.ends_at" :datetime="grant.ends_at"
                >Expires {{ formatDate(grant.ends_at, 'datetime') }}</time
              >
              <span v-else>No expiry date</span>
            </div>
          </VCardText>
        </VCard>
      </div>
    </section>

    <VCard v-else-if="!pendingPayments.data.length" variant="flat">
      <VCardText class="grid justify-items-center gap-3 py-8 text-center [&>*]:m-0">
        <VIcon icon="mdi-card-account-details-outline" size="48" color="primary" />

        <strong>No active memberships or passes</strong>
        <span class="text-muted-foreground">If you’ve already paid, contact the gym before buying another plan.</span>
      </VCardText>
    </VCard>
  </PageContainer>
</template>
