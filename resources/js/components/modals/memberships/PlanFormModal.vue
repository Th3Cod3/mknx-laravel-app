<script setup lang="ts">
import { computed, watch } from 'vue';

import { useForm } from '@inertiajs/vue3';

import type { Plan } from '@/types/memberships';
import { store, update } from '@/wayfinder/routes/plans';
import type { Inertia } from '@/wayfinder/types';

type PlansPage = Inertia.Pages.Memberships.Plans;
type Props = Pick<PlansPage, 'kinds' | 'audiences' | 'currencies'> & { plan: Plan | null };

const isOpen = defineModel<boolean>('isOpen', { required: true });
const { plan } = defineProps<Props>();

const billingUnits = [
  { title: 'Days', value: 'day', max: 365 },
  { title: 'Weeks', value: 'week', max: 52 },
  { title: 'Months', value: 'month', max: 12 },
];
const form = useForm(formValues(null));
const maxFrequency = computed(() => billingUnits.find((unit) => unit.value === form.billing_interval.unit)?.max);
const billingInterval = computed(() => {
  const { count, unit } = form.billing_interval;
  if (count === null) {
    return null;
  }
  if (plan?.billing_interval === '1 year' && count === 12 && unit === 'month') {
    return '1 year';
  }
  return `${count} ${unit}${count === 1 ? '' : 's'}`;
});
const productLabel = computed(() => (form.kind === 'stamp_card' ? 'stamp card' : 'membership'));

watch(isOpen, (open) => {
  if (open) {
    form.defaults(formValues(plan)).resetAndClearErrors();
  }
});

function formValues(plan: Plan | null) {
  const interval = plan?.billing_interval === '1 year' ? '12 months' : (plan?.billing_interval ?? '1 month');
  const [count, unit] = interval.split(' ');
  return {
    name: plan?.name ?? '',
    description: plan?.description ?? '',
    terms: plan?.terms ?? '',
    kind: plan?.kind.value ?? 'recurring',
    audience: plan?.audience.value ?? 'adult',
    price: plan ? Number(plan.price) : 40,
    currency: plan?.currency.value ?? 'EUR',
    billing_interval: { count: Number(count) as number | null, unit: unit.replace(/s$/, '') },
    duration_days: plan?.duration_days ?? null,
    visits: plan?.visits ?? null,
    weekly_limit: plan?.weekly_limit ?? null,
    active: plan?.active ?? false,
  };
}

function save(asNew = false) {
  form.transform((data) => ({
    ...data,
    billing_interval: data.kind === 'recurring' ? billingInterval.value : null,
    active: data.active ? 1 : 0,
  }));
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

        <VNumberInput
          v-model="form.price"
          :min="0.01"
          :max="99999999.99"
          :step="1"
          :precision="2"
          :label="`Price (${form.currency})`"
          hint="Price for new purchases."
          persistent-hint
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

        <VRow v-if="form.kind === 'recurring'" dense>
          <VCol cols="6">
            <VNumberInput
              v-model="form.billing_interval.count"
              label="Bill every"
              :min="1"
              :max="maxFrequency"
              :precision="0"
              :error-messages="form.errors.billing_interval"
              required
            />
          </VCol>
          <VCol cols="6">
            <VSelect v-model="form.billing_interval.unit" label="Billing unit" :items="billingUnits" required />
          </VCol>
        </VRow>

        <VNumberInput
          v-else
          v-model="form.duration_days"
          :min="1"
          label="Validity (days)"
          :error-messages="form.errors.duration_days"
        />

        <VNumberInput
          v-if="form.kind === 'stamp_card'"
          v-model="form.visits"
          :min="1"
          label="Included visits"
          :error-messages="form.errors.visits"
        />

        <VNumberInput
          v-else
          v-model="form.weekly_limit"
          :min="1"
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
