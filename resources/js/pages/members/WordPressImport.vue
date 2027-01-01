<script setup lang="ts">
import { ref, shallowRef, watch } from 'vue';

import { Head, useHttp } from '@inertiajs/vue3';

import Heading from '@/components/general/Heading.vue';
import PageContainer from '@/components/general/PageContainer.vue';
import WordPressRegistrationTable from '@/components/tables/members/WordPressRegistrationTable.vue';

import { displayPreview, labels, type DisplayPreview, type Preview, type Status } from '@/lib/wordpressPreview';
import { index, preview } from '@/wayfinder/routes/wordpress-import';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'WordPress import', href: index() }],
  },
});

const http = useHttp<{ file: File | null }, Preview>({ file: null });
const result = shallowRef<DisplayPreview | null>(null);
const error = ref('');
const filter = ref<Status | null>(null);

watch(
  () => http.file,
  () => {
    result.value = null;
    error.value = '';
    filter.value = null;
  }
);

async function checkFile() {
  if (http.processing) return;
  result.value = null;
  error.value = '';
  filter.value = null;
  if (!http.file || http.file.size > 2 * 1024 * 1024 || !http.file.name.toLowerCase().endsWith('.json')) {
    error.value = 'Choose a JSON file up to 2 MB.';
    return;
  }
  try {
    const file = http.file;
    const response = await http.submit(preview());
    const contents = await file.text();
    if (http.file !== file) return;
    result.value = displayPreview(response, contents);
  } catch {
    error.value = http.errors.file || 'Could not preview this file. Check your connection and try again.';
  }
}
</script>

<template>
  <PageContainer>
    <Head title="WordPress import" />

    <Heading
      title="WordPress import"
      description="Check a membership export against existing accounts and payments. Previewing a file saves no records and sends no emails."
    />

    <VCard variant="flat">
      <VCardText>
        <form class="grid grid-cols-1 items-start gap-4 md:grid-cols-[1fr_auto]" @submit.prevent="checkFile">
          <VFileInput
            v-model="http.file"
            label="WordPress export"
            accept=".json,application/json"
            hint="Version 1 JSON · 2 MB maximum · up to 1,000 registrations"
            persistent-hint
            show-size
            :disabled="http.processing"
            :error-messages="error"
          />

          <VBtn type="submit" color="primary" variant="flat" :loading="http.processing">Preview import</VBtn>
        </form>
      </VCardText>
    </VCard>

    <VCard v-if="result" variant="flat">
      <VCardTitle class="whitespace-normal" aria-live="polite">
        {{ result.rows.length }} {{ result.rows.length === 1 ? 'registration' : 'registrations' }} ·
        {{ result.uniqueEmails }} unique {{ result.uniqueEmails === 1 ? 'email' : 'emails' }}
      </VCardTitle>
      <VCardText class="grid gap-4">
        <dl class="grid gap-4 sm:grid-cols-3">
          <div>
            <dt class="font-medium">Registrations</dt>
            <dd>{{ result.totals.adult }} adult · {{ result.totals.child }} child</dd>
            <dd>{{ result.totals.none }} without a subscription</dd>
          </div>
          <div>
            <dt class="font-medium">Subscriptions · {{ result.totals.subscriptions }}</dt>
            <dd>{{ result.totals.active }} active · {{ result.totals.pending }} pending</dd>
          </div>
          <div>
            <dt class="font-medium">Payments · {{ result.totals.payments.toLocaleString() }}</dt>
            <dd>{{ result.totals.paid.toLocaleString() }} paid</dd>
          </div>
        </dl>
        <p v-if="result.counts.invalid">Invalid rows are excluded from membership, subscription and payment totals.</p>
        <p v-if="result.counts.incomplete">
          Incomplete registrations have no subscription and only expired, failed or cancelled payments. They stay in the
          totals and are excluded from identity matching.
        </p>
        <VDivider />
        <p>Each row is a WordPress registration. Expand a row to review its details and payment history.</p>
        <VChipGroup v-model="filter" column color="primary" aria-label="Filter by status">
          <VChip
            v-for="(label, status) in labels"
            :key="status"
            :value="status"
            :disabled="!result.counts[status]"
            filter
          >
            {{ label }} · {{ result.counts[status] }}
          </VChip>
        </VChipGroup>
      </VCardText>
      <WordPressRegistrationTable :rows="result.rows.filter((row) => !filter || row.status === filter)" />
    </VCard>
  </PageContainer>
</template>
