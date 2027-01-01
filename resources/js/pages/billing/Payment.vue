<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import { Head, useForm, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';

import Heading from '@/components/general/Heading.vue';

import { formatCurrency } from '@/lib/formatters/number';
import { begin, cancel } from '@/wayfinder/routes/checkout';
import type { Inertia } from '@/wayfinder/types';

defineOptions({
  inheritAttrs: false,
  layout: {
    maxWidth: 672,
  },
});

const { purchase, checkoutId } = defineProps<Pick<Inertia.Pages.Billing.Payment, 'purchase' | 'checkoutId'>>();
const page = usePage();
const form = useForm({});
const confirmingCancellation = ref(false);
const planIcon = computed(() => {
  if (purchase.kind.value === 'stamp_card') {
    return 'mdi-ticket-confirmation-outline';
  }
  if (purchase.kind.value === 'fixed') {
    return 'mdi-calendar-range';
  }
  return 'mdi-calendar-refresh';
});
const paymentLabel = computed(() => {
  if (purchase.kind.value === 'recurring') {
    return purchase.billing_interval ? `Recurring every ${purchase.billing_interval}` : 'Recurring subscription';
  }
  return 'One-time payment';
});

watch(
  () => page.props.errors,
  (errors) => {
    const messages = [...new Set(Object.values(errors))].filter(
      (message) => typeof message === 'string' && message.length > 0
    );
    if (messages.length > 0) {
      toast.error(messages.join(' '));
    }
  },
  { immediate: true }
);

function pay() {
  form.post(begin.url([checkoutId, purchase.id]));
}

function cancelCheckout() {
  form.delete(cancel.url([checkoutId, purchase.id]), {
    onFinish: () => {
      confirmingCancellation.value = false;
    },
  });
}
</script>

<template>
  <Head title="Complete your purchase" />

  <VCard tag="form" variant="flat" rounded="xl" @submit.prevent="pay">
    <VCardItem>
      <Heading title="Complete your purchase" class="text-center" />
    </VCardItem>

    <VCardItem :prepend-icon="planIcon" :title="purchase.plan_name" :subtitle="paymentLabel" />

    <VList bg-color="transparent" :lines="false" slim>
      <VListItem prepend-icon="mdi-account-outline" title="Access for" :subtitle="purchase.person.name" />
    </VList>

    <VDivider />

    <VCardItem title="Total to pay">
      <template #append>
        <strong>{{ formatCurrency(purchase.price, purchase.currency.value) }}</strong>
      </template>
    </VCardItem>

    <VCardText>
      <VRow>
        <VCol cols="12">
          <VBtn
            v-if="!confirmingCancellation"
            type="submit"
            color="primary"
            variant="flat"
            prepend-icon="mdi-lock-outline"
            block
            :loading="form.processing"
            :disabled="form.processing"
          >
            Continue to secure payment
          </VBtn>

          <template v-if="purchase.kind.value === 'recurring'">
            <VAlert v-if="confirmingCancellation" type="warning" variant="tonal">
              Cancel this unpaid checkout for {{ purchase.person.name }}? You’ll need to select a plan again.

              <div class="mt-3 flex flex-wrap gap-2">
                <VBtn type="button" color="error" :loading="form.processing" @click="cancelCheckout">
                  Confirm cancellation
                </VBtn>

                <VBtn type="button" variant="text" :disabled="form.processing" @click="confirmingCancellation = false">
                  Keep checkout
                </VBtn>
              </div>
            </VAlert>

            <VBtn
              v-else
              type="button"
              variant="text"
              block
              :disabled="form.processing"
              @click="confirmingCancellation = true"
            >
              Cancel unpaid checkout
            </VBtn>
          </template>
        </VCol>
      </VRow>
    </VCardText>
  </VCard>
</template>
