<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { VBtn } from 'vuetify/components';

import CheckoutPlanCard from '@/components/cards/memberships/CheckoutPlanCard.vue';
import CheckoutChildrenSection from '@/components/forms/memberships/CheckoutChildrenSection.vue';
import Heading from '@/components/general/Heading.vue';
import PostContent from '@/components/posts/PostContent.vue';

import { usePlanDisplay } from '@/composables/memberships/usePlanDisplay';

import { formatCurrency } from '@/lib/formatters/number';
import type { CheckoutChild, Plan } from '@/types/memberships';
import { dashboard } from '@/wayfinder/routes';
import { store } from '@/wayfinder/routes/checkout';
import { edit as editProfile } from '@/wayfinder/routes/profile';

type Guardian = {
  name: string;
  email: string;
};

defineOptions({
  inheritAttrs: false,
  layout: {
    maxWidth: 1024,
  },
});

const { plan, checkoutToken, termsSignature } = defineProps<{
  plan: Plan;
  guardian: Guardian;
  children: { data: CheckoutChild[] };
  checkoutToken: string;
  termsSignature: string;
  termsHtml: string | null;
}>();

const form = useForm({
  plan_id: plan.id,
  checkout_token: checkoutToken,
  terms_signature: termsSignature,
  children: [] as CheckoutChild[],
  accepted_terms: false,
});

watch(
  () => termsSignature,
  (signature) => {
    form.plan_id = plan.id;
    form.terms_signature = signature;
    form.checkout_token = checkoutToken;
    form.accepted_terms = false;
  }
);

const page = usePage();
const editingChild = ref(false);
const consentReset = ref(false);
const planDisplay = usePlanDisplay(() => plan);
const isChildPlan = computed(() => plan.audience.value === 'child');
const recipientCount = computed(() => {
  if (isChildPlan.value) {
    return form.children.length;
  }
  return 1;
});
const total = computed(() => (recipientCount.value * Math.round(Number(plan.price) * 100)) / 100);
const paymentError = computed(() => (form.errors as Record<string, string>).payment);
const memberError = computed(
  () =>
    (form.errors as Record<string, string>).member ||
    (!page.props.auth.user?.person ? 'Complete your member details before checkout.' : '')
);
const canPay = computed(() => !editingChild.value && recipientCount.value > 0 && !memberError.value);
const paymentSummary = computed(() => {
  if (plan.kind.value === 'recurring') {
    if (isChildPlan.value) {
      return 'The first payment authorizes recurring payments. Each child receives a separate subscription.';
    }
    return 'The first payment authorizes recurring payments for your subscription.';
  }
  return '';
});

watch(
  () => form.children,
  (children, previous) => {
    if (form.accepted_terms) {
      consentReset.value = true;
    }
    form.accepted_terms = false;

    // The editor replaces only the changed child. Follow unchanged rows across removals.
    const remapped: Record<string, string> = {};
    for (const [key, message] of Object.entries(form.errors)) {
      const match = /^children\.(\d+)(.*)$/.exec(key);
      if (!match) {
        continue;
      }
      const index = children.indexOf(previous[Number(match[1])]);
      if (index >= 0) {
        remapped[`children.${index}${match[2]}`] = message;
      }
      form.clearErrors(key as keyof typeof form.errors);
    }
    form.clearErrors('children', 'accepted_terms');
    form.setError(remapped);
  }
);

function submit() {
  if (!canPay.value || form.processing) {
    return;
  }
  form.post(store.url(), {
    onError(errors) {
      const messages = [...new Set(Object.values(errors))];
      toast.error(messages.join(' '));
    },
  });
}
</script>

<template>
  <Head title="Review your purchase" />

  <div class="grid grid-cols-1 gap-6">
    <Heading title="Review your purchase" class="text-center" />

    <VRow>
      <VCol cols="12" md="5">
        <CheckoutPlanCard :plan="plan" />
      </VCol>

      <VCol cols="12" md="7">
        <VCard variant="flat" rounded="xl">
          <VCardItem title="Buyer details" />

          <VCardText>
            <VRow>
              <VCol cols="12">
                <VListItem
                  slim
                  prepend-icon="mdi-account-circle-outline"
                  :title="guardian.name"
                  :subtitle="guardian.email"
                />
              </VCol>

              <VCol v-if="memberError" cols="12">
                <VAlert type="error" variant="tonal">
                  {{ memberError }}
                  <Link :href="editProfile()" class="underline">Complete profile</Link>
                </VAlert>
              </VCol>
            </VRow>
          </VCardText>

          <template v-if="isChildPlan">
            <VDivider />

            <CheckoutChildrenSection
              v-model="form.children"
              :available-children="children.data"
              :errors="form.errors"
              :disabled="form.processing"
              @editing="editingChild = $event"
            />
          </template>

          <VDivider v-if="recipientCount || termsHtml" />

          <VCardText v-if="recipientCount || termsHtml" tag="form" @submit.prevent="submit">
            <VRow>
              <VCol v-if="recipientCount" cols="12" aria-live="polite">
                <div class="flex flex-wrap justify-between gap-2 text-base font-semibold">
                  <span>Total</span>
                  <span>
                    {{ formatCurrency(total, plan.currency.value) }}
                    {{ plan.kind.value === 'recurring' ? `per ${planDisplay.billingLabel}` : 'one time' }}
                  </span>
                </div>

                <p v-if="recipientCount > 1" class="mt-2">
                  For {{ recipientCount }} children, you’ll make {{ recipientCount }} separate payments of
                  {{ formatCurrency(plan.price, plan.currency.value) }} each.
                </p>

                <p v-if="paymentSummary" class="mt-2">{{ paymentSummary }}</p>
              </VCol>

              <VCol cols="12">
                <VDialog v-if="termsHtml" max-width="640" scrollable aria-labelledby="checkout-terms-title">
                  <template #activator="{ props }">
                    <VBtn
                      v-bind="props"
                      type="button"
                      variant="text"
                      color="primary"
                      prepend-icon="mdi-file-document-outline"
                    >
                      Terms and conditions
                    </VBtn>
                  </template>

                  <template #default="{ isActive }">
                    <VCard>
                      <VCardTitle id="checkout-terms-title" tag="h2" class="whitespace-normal">
                        Terms and conditions
                      </VCardTitle>

                      <VDivider />

                      <VCardText tabindex="0">
                        <PostContent :html="termsHtml" />
                      </VCardText>

                      <VDivider />

                      <VCardActions>
                        <VBtn type="button" color="primary" @click="isActive.value = false">Close</VBtn>
                      </VCardActions>
                    </VCard>
                  </template>
                </VDialog>

                <p v-if="recipientCount && consentReset" role="status" class="mt-2 text-sm">
                  Your selection changed. Please confirm the updated total.
                </p>

                <VCheckbox
                  v-if="recipientCount"
                  v-model="form.accepted_terms"
                  @update:model-value="consentReset = false"
                  required
                  :disabled="!canPay || form.processing"
                  :label="
                    termsHtml ? 'I agree to the price and the terms and conditions' : 'I agree to the price shown'
                  "
                  :error-messages="form.errors.terms_signature || form.errors.accepted_terms"
                />
              </VCol>

              <VCol v-if="paymentError || form.errors.plan_id" cols="12">
                <VAlert type="error" variant="tonal">
                  {{ paymentError || form.errors.plan_id }}
                  <Link v-if="plan.kind.value === 'recurring'" :href="dashboard()" class="underline">Dashboard</Link>
                </VAlert>
              </VCol>

              <VCol v-if="recipientCount" cols="12">
                <VBtn
                  type="submit"
                  variant="flat"
                  color="primary"
                  prepend-icon="mdi-lock-outline"
                  block
                  :text="recipientCount > 1 ? 'Continue to first payment' : 'Continue to secure payment'"
                  :loading="form.processing"
                  :disabled="!canPay || form.processing"
                />

                <p v-if="editingChild" class="mt-1 text-sm">Save or cancel the child’s details to continue.</p>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
