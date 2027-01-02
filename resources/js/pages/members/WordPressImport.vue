<script setup lang="ts">
import { ref, shallowRef, watch } from 'vue';

import { Head, router, useHttp, usePage } from '@inertiajs/vue3';

import Heading from '@/components/general/Heading.vue';
import PageContainer from '@/components/general/PageContainer.vue';
import WordPressRegistrationTable from '@/components/tables/members/WordPressRegistrationTable.vue';
import WordPressReview from '@/components/tables/members/WordPressReview.vue';

import { displayPreview, labels, type DisplayPreview, type Preview, type Status } from '@/lib/wordpressPreview';
import { index, preview, store, sync } from '@/wayfinder/routes/wordpress-import';
import type { App, Inertia } from '@/wayfinder/types';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'WordPress import', href: index() }],
  },
});

defineProps<Pick<Inertia.Pages.Members.WordPressImport, 'syncReport'>>();
const page = usePage();
const syncRequest = useHttp<
  Record<string, never>,
  App.Http.Controllers.Members.WordPressImportController.Sync.Response
>({});
const syncMessage = ref('');

async function requestSync() {
  try {
    await syncRequest.submit(sync());
    syncMessage.value = 'Requested. The scheduler checks for requests every minute.';
  } catch {
    syncMessage.value = 'Could not request a sync. Refresh the page and try again.';
  }
}

const http = useHttp<{ file: File | null }, Preview>({ file: null });
const save = useHttp<
  { file: File | null; confirmation: string; confirmed: boolean },
  { inserted: number; skipped: number; linked: number; refreshed?: number }
>({
  file: null,
  confirmation: '',
  confirmed: true,
});
const confirming = ref(false);
const receipt = ref('');
const saveError = ref('');
const result = shallowRef<DisplayPreview | null>(null);
const error = ref('');
const filter = ref<Status | null>(null);

watch(
  () => http.file,
  () => {
    result.value = null;
    error.value = '';
    filter.value = null;
    receipt.value = '';
    saveError.value = '';
    confirming.value = false;
  }
);

async function confirmImport() {
  if (!result.value || !http.file || save.processing) return;
  save.file = http.file;
  save.confirmation = result.value.confirmation;
  saveError.value = '';
  try {
    const response = await save.submit(store());
    receipt.value = `${response.inserted} registrations saved · ${response.linked} linked · ${response.skipped} already saved.`;
    if (response.refreshed) receipt.value += ` ${response.refreshed} archived billing histories refreshed.`;
    result.value = null;
    confirming.value = false;
  } catch {
    saveError.value = save.errors.file || 'Could not confirm the import. Preview the file again.';
  } finally {
    save.file = null;
    save.confirmation = '';
  }
}

async function checkFile() {
  if (http.processing || save.processing) return;
  receipt.value = '';
  saveError.value = '';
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

    <VCard v-if="page.props.features.migrationMode" variant="outlined" title="Mollie verification">
      <VCardText>
        <p>Every hour Laravel checks linked WordPress subscriptions and payments. Training access stays on hold.</p>
        <p role="status">{{ syncMessage || syncReport || 'No recent sync report.' }}</p>
      </VCardText>
      <VCardActions>
        <VBtn color="primary" :loading="syncRequest.processing" @click="requestSync">Request sync</VBtn>
        <VBtn
          @click="
            router.reload({
              only: ['syncReport'],
              onSuccess: () => {
                syncMessage = '';
              },
            })
          "
          >Refresh status</VBtn
        >
      </VCardActions>
    </VCard>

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
            :disabled="http.processing || save.processing"
            :error-messages="error"
          />

          <VBtn type="submit" color="primary" variant="flat" :loading="http.processing">Preview import</VBtn>
        </form>
      </VCardText>
    </VCard>

    <VAlert v-if="receipt" type="success" variant="tonal" role="status">{{ receipt }}</VAlert>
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
        <p v-if="result.counts.invalid">Fix invalid registrations before confirming.</p>
        <div v-else>
          <VBtn color="primary" variant="flat" @click="confirming = true">Import registrations</VBtn>
          <VDialog v-model="confirming" max-width="480" :persistent="save.processing">
            <VCard title="Confirm import">
              <VCardText class="grid gap-3">
                <p>
                  Save {{ result.rows.length }} registrations from {{ http.file?.name }}? Eligible adult registrations
                  will create or link accounts and memberships. Children and uncertain matches stay in review.
                </p>
                <p>
                  Estimated training periods are saved without granting access. Billing stays with WordPress and no
                  emails are sent.
                </p>
                <VAlert v-if="saveError" type="error" variant="tonal">{{ saveError }}</VAlert>
              </VCardText>
              <VCardActions>
                <VBtn :disabled="save.processing" @click="confirming = false">Cancel</VBtn>
                <VBtn color="primary" variant="flat" :loading="save.processing" @click="confirmImport"
                  >Confirm import</VBtn
                >
              </VCardActions>
            </VCard>
          </VDialog>
        </div>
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
    <WordPressReview v-if="!result" :key="receipt" />
  </PageContainer>
</template>
