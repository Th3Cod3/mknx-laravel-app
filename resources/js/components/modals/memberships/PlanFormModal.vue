<script setup lang="ts">
import { computed, watch } from 'vue';

import { useForm } from '@inertiajs/vue3';

import { store, update } from '@/wayfinder/routes/plans';
import type { Inertia } from '@/wayfinder/types';

type PlansPage = Inertia.Pages.Memberships.Plans;
type Plan = PlansPage['plans'][number];
type Props = Pick<PlansPage, 'kinds' | 'audiences' | 'currencies'> & { plan: Plan | null };

const isOpen = defineModel<boolean>('isOpen', { required: true });
const { plan } = defineProps<Props>();

const form = useForm(formValues(null));
const productLabel = computed(() => (form.kind === 'stamp_card' ? 'stamp card' : 'membership'));

watch(isOpen, (open) => {
  if (open) {
    form.defaults(formValues(plan)).resetAndClearErrors();
  }
});

function formValues(plan: Plan | null) {
  return {
    name: plan?.name ?? '',
    description: plan?.description ?? '',
    terms: plan?.terms ?? '',
    kind: plan?.kind.value ?? 'recurring',
    audience: plan?.audience.value ?? 'adult',
    price: plan ? Number(plan.price) : 40,
    currency: plan?.currency.value ?? 'EUR',
    billing_interval: plan ? plan.billing_interval : '1 month',
    duration_days: plan?.duration_days ?? null,
    visits: plan?.visits ?? null,
    weekly_limit: plan?.weekly_limit ?? null,
    active: plan?.active ?? false,
  };
}

function save(asNew = false) {
  form.transform((data) => ({ ...data, active: data.active ? 1 : 0 }));
  form.submit(!asNew && plan ? update(plan.id) : store(), {
    preserveScroll: true,
    onSuccess: () => {
      isOpen.value = false;
    },
  });
}
</script>

<template>
  <VDialog v-model="isOpen" :persistent="form.processing" max-width="720" scrollable aria-labelledby="plan-form-title">
    <VCard tag="form" @submit.prevent="save()">
      <VCardTitle id="plan-form-title" tag="h2">{{ plan ? 'Edit' : 'Create' }} {{ productLabel }}</VCardTitle>

      <VCardText class="flex flex-col gap-3">
        <VTextField v-model="form.name" label="Name" :error-messages="form.errors.name" autofocus required />

        <VTextarea v-model="form.description" label="Description" :error-messages="form.errors.description" />

        <VTextarea v-model="form.terms" label="Payment and cancellation terms" :error-messages="form.errors.terms" />

        <VSelect v-model="form.kind" label="Kind" :items="kinds" item-title="name" :error-messages="form.errors.kind" />

        <VSelect
          v-model="form.audience"
          label="Audience"
          :items="audiences"
          item-title="name"
          :error-messages="form.errors.audience"
        />

        <VTextField
          v-model.number="form.price"
          type="number"
          min="0.01"
          step="0.01"
          :label="`Price (${form.currency})`"
          :error-messages="form.errors.price"
          required
        />

        <VSelect
          v-model="form.currency"
          label="Currency"
          :items="currencies"
          item-title="name"
          :error-messages="form.errors.currency"
        />

        <VSelect
          v-if="form.kind === 'recurring'"
          v-model="form.billing_interval"
          label="Billing interval"
          :items="['1 month', '1 year']"
          :error-messages="form.errors.billing_interval"
        />

        <VTextField
          v-else
          v-model.number="form.duration_days"
          type="number"
          min="1"
          label="Validity (days)"
          :error-messages="form.errors.duration_days"
        />

        <VTextField
          v-if="form.kind === 'stamp_card'"
          v-model.number="form.visits"
          type="number"
          min="1"
          label="Included visits"
          :error-messages="form.errors.visits"
        />

        <VTextField
          v-else
          v-model.number="form.weekly_limit"
          type="number"
          min="1"
          label="Weekly class limit (blank for unlimited)"
          :error-messages="form.errors.weekly_limit"
        />

        <VCheckbox v-model="form.active" label="Available for purchase" />
      </VCardText>

      <VCardActions class="flex-wrap">
        <VBtn
          v-if="plan"
          type="button"
          variant="flat"
          color="secondary"
          :disabled="form.processing"
          @click="save(true)"
        >
          Create as new
        </VBtn>

        <VSpacer />

        <VBtn type="button" variant="text" :disabled="form.processing" @click="isOpen = false">Cancel</VBtn>

        <VBtn type="submit" variant="flat" color="primary" :loading="form.processing" :disabled="form.processing">
          {{ plan ? 'Save changes' : `Create ${productLabel}` }}
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
