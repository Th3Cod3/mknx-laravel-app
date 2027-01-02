<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';

import { useHttp } from '@inertiajs/vue3';

import { formatCurrency } from '@/lib/formatters/number';
import type { Registration } from '@/lib/wordpressPreview';
import { bulk, details, payer, registrations, resolve } from '@/wayfinder/routes/wordpress-import';
import type { App } from '@/wayfinder/types';

type Summary = App.Http.Controllers.Members.WordPressRegistrationController.Index.Response;
type Details = App.Http.Controllers.Members.WordPressRegistrationController.Show.Response;
type Decision = App.Http.Controllers.Members.WordPressRegistrationController.Update.Request;
type Batch = App.Http.Controllers.Members.WordPressRegistrationController.Bulk.Request;
type Group = App.Http.Controllers.Members.WordPressRegistrationController.Payer.Request;
type Row = Summary['data'][number];

const statuses: Record<string, string> = {
  review: 'Needs review',
  confirmed: 'Confirmed',
  resolved: 'Resolved',
  historical: 'Historical',
  duplicate: 'Duplicate',
  ignored: 'Ignored',
  incomplete: 'Incomplete',
};
const headers = [
  { title: 'ID', key: 'registration_id' },
  { title: 'Name', key: 'name' },
  { title: 'Payer email', key: 'email' },
  { title: 'Membership', key: 'membership' },
  { title: 'Payments (paid / total)', key: 'payment_count', align: 'end' as const },
  { title: 'Subscription', key: 'subscription' },
  { title: 'Status', key: 'status' },
  { title: '', key: 'actions', sortable: false },
];
const actions = [
  { title: 'Link membership', value: 'link' },
  { title: 'Keep as historical', value: 'historical' },
  { title: 'Mark as duplicate', value: 'duplicate' },
  { title: 'Ignore registration', value: 'ignored' },
];
const group = useHttp<Group, { saved: number }>({
  rows: [],
  notes: '',
  verified: false,
  guardian_first_name: '',
  guardian_last_name: '',
});
const recovered = ref<string[]>([]);
const groupOpen = ref(false);
const groupRows = computed(() => {
  if (!selected.value) return [];
  return [selected.value.data, ...selected.value.peers].map((row) => ({ ...row, record: row.record as Registration }));
});
const linkingChildren = computed(() =>
  group.rows.some((d, i) => d.action === 'link' && groupRows.value[i]?.membership === 'Child')
);
const separateAdults = computed(() => group.rows.some((row) => row.action === 'paid_for_adult'));
const samePerson = computed(() => group.rows.some((row) => row.action === 'same_person'));
const payerRows = computed(() =>
  groupRows.value.filter((row, i) => row.membership === 'Adult' && group.rows[i]?.action === 'link')
);
const payerError = computed(() => {
  if (payerRows.value.length > 1)
    return 'Choose one payer profile. For a second subscription, select “Same person — additional subscription”.';
  if ((samePerson.value || separateAdults.value) && !selected.value?.payer && !payerRows.value.length)
    return 'Choose “Payer’s own membership” for the person who owns this email.';
  return '';
});

function payerActions(row: Row) {
  const skip = { title: 'Leave open', value: 'skip' };
  if (row.membership !== 'Adult') return [skip, ...actions];
  return [
    skip,
    { title: 'Payer’s own membership', value: 'link' },
    { title: 'Same person — additional subscription', value: 'same_person' },
    { title: 'Pay for another adult · Create separate profile', value: 'paid_for_adult' },
    ...actions.filter((item) => item.value !== 'link'),
  ];
}
const list = useHttp<Record<string, never>, Summary>({});
const batch = useHttp<Batch, { saved: number }>({ rows: [], action: 'historical', notes: '' });
const checked = ref<string[]>([]);
const reason = ref<string | null>(null);
const batchOpen = ref(false);
const batchError = ref('');
const detail = useHttp<Record<string, never>, Details>({});
const decision = useHttp<Decision>({
  revision: 0,
  action: 'historical',
  notes: '',
  verified: false,
  guardian_first_name: '',
  guardian_last_name: '',
  child: null,
});
const entries = shallowRef<Summary['data'] | null>(null);
const selected = shallowRef<Details | null>(null);
const record = computed(() => selected.value?.data.record as Registration | undefined);
const related = computed(() => {
  const email = record.value?.email.toLowerCase();
  return entries.value?.filter(
    (item) => item.id !== selected.value?.data.id && String(item.email).toLowerCase() === email
  );
});
const filter = ref<string | null>('review');
const search = ref('');
const open = ref(false);
const error = ref('');
const message = ref('');
const saveError = ref('');
const canReopen = computed(() => ['historical', 'ignored', 'duplicate'].includes(selected.value?.data.status ?? ''));
const reasons = computed(() => {
  const counts = new Map<string, number>();
  for (const row of entries.value ?? []) {
    if (row.status === 'review') counts.set(row.reason, (counts.get(row.reason) ?? 0) + 1);
  }
  return [...counts].map(([value, n]) => ({ title: `${value} (${n})`, value }));
});
const visible = computed(() => {
  const query = search.value?.trim().toLowerCase() ?? '';
  return (entries.value ?? []).filter(
    (row) =>
      (!filter.value || row.status === filter.value) &&
      (!reason.value || row.reason === reason.value) &&
      `${row.registration_id} ${row.name} ${row.email}`.toLowerCase().includes(query)
  );
});
const reviewHeaders = [
  { title: 'Payer email', key: 'email' },
  { title: 'Registration · member', key: 'name' },
  { title: 'Payments (paid / total)', key: 'payment_count', align: 'end' as const },
  { title: 'Subscription', key: 'subscription' },
  { title: 'Review reason', key: 'reason' },
  { title: '', key: 'actions', sortable: false },
];
const tableRows = computed(() => {
  const grouped = new Map<string, Row[]>();
  for (const row of visible.value) {
    const key = filter.value === 'review' ? String(row.email).toLowerCase() : row.id;
    if (!grouped.has(key)) grouped.set(key, []);
    grouped.get(key)!.push(row);
  }
  return [...grouped.values()].map((rows) => ({
    ...rows[0],
    rows,
    payment_count: rows.reduce((sum, r) => sum + r.payment_count, 0),
    paid_count: rows.reduce((sum, r) => sum + r.paid_count, 0),
    reason: [...new Set(rows.map((r) => r.reason))].join(' '),
    subscription: [...new Set(rows.map((r) => String(r.subscription)))].join(' / '),
  }));
});
const selection = computed(() =>
  tableRows.value.filter((row) => checked.value.includes(row.id)).flatMap((row) => row.rows)
);
const batchRows = computed(() =>
  batch.action === 'recover' ? (entries.value ?? []).filter((r) => recovered.value.includes(r.id)) : selection.value
);
watch(filter, () => {
  reason.value = null;
});
watch([filter, reason, search, entries], () => {
  checked.value = [];
});

function confirmBatch(action: Batch['action']) {
  batch.action = action;
  batch.notes = action === 'recover' ? 'Later successful payment after a chargeback. Historical records only.' : '';
  batchError.value = '';
  batchOpen.value = true;
}

async function submitBatch() {
  if (!batchRows.value.length || batch.processing) return;
  batch.rows = batchRows.value.map(({ id, revision }) => ({ id, revision: Number(revision) }));
  try {
    const result = await batch.submit(bulk());
    message.value =
      batch.action === 'recover'
        ? `${result.saved} memberships linked.`
        : `${result.saved} registrations marked as ${statuses[batch.action].toLowerCase()}.`;
    batchOpen.value = false;
    reason.value = null;
    await load();
  } catch {
    batchError.value = Object.values(batch.errors)[0] || 'Could not save these decisions. Refresh and try again.';
  }
}

async function load() {
  error.value = '';
  try {
    const response = await list.submit(registrations());
    entries.value = response.data;
    recovered.value = response.recoverable;
  } catch {
    entries.value = null;
    error.value = 'Could not load saved registrations. Try again.';
  }
}

async function inspect(id: string) {
  error.value = '';
  message.value = '';
  saveError.value = '';
  decision.reset();
  decision.clearErrors();
  try {
    selected.value = await detail.submit(details(id));
    if (
      selected.value.data.status === 'review' &&
      (selected.value.peers.length || (selected.value.payer && selected.value.data.membership === 'Adult'))
    ) {
      group.reset();
      group.clearErrors();
      group.rows = groupRows.value.map((row) => ({
        id: row.id,
        revision: Number(row.revision),
        action: 'skip',
        child: null,
      }));
      const adults = groupRows.value.filter((r) => r.membership === 'Adult');
      if (adults.length === 1) {
        group.guardian_first_name = adults[0].record.first_name;
        group.guardian_last_name = adults[0].record.last_name;
      }
      groupOpen.value = true;
      return;
    }
    decision.revision = Number(selected.value.data.revision);
    if (canReopen.value) decision.action = 'reopen';
    open.value = true;
  } catch {
    error.value = 'Could not open this registration. Refresh the list and try again.';
  }
}

function suggestion(row: Row, record: Registration) {
  if (row.subscription !== 'active') return 'Check the current subscription in Mollie. Leave open until verified.';
  if (record.payments.some((p) => ['charged_back', 'refunded', 'open', 'pending', 'authorized'].includes(p.status)))
    return 'Verify reversals and outstanding payments in Mollie before linking.';
  if (row.membership === 'Child') return 'Verify the guardian, name and birthdate before choosing a child.';
  const first = record.first_name.trim().toLowerCase();
  if (
    groupRows.value.some((other) => {
      const name = other.record.first_name.trim().toLowerCase();
      return (
        other.id !== row.id &&
        other.membership === 'Adult' &&
        other.record.last_name.toLowerCase() === record.last_name.toLowerCase() &&
        (name.startsWith(`${first} `) || first.startsWith(`${name} `))
      );
    })
  )
    return 'Possible middle name difference. If verified, choose the payer’s own membership once and “Same person” for the other subscription.';
  if (groupRows.value.filter((r) => r.membership === 'Adult').length > 1)
    return 'Check who trained under this registration. A shared email can cover different adults.';
  return 'Check the adult identity and billing history before linking.';
}

async function submitPayer() {
  if (group.processing) return;
  saveError.value = '';
  try {
    const result = await group.submit(payer());
    message.value = `Saved ${result.saved} decisions for this payer.`;
    groupOpen.value = false;
    await load();
  } catch {
    saveError.value = Object.values(group.errors)[0] || 'Could not save this group. Refresh and retry.';
  }
}

async function submit() {
  if (!selected.value || decision.processing) return;
  saveError.value = '';
  try {
    await decision.submit(resolve(selected.value.data.id));
    message.value = `Decision saved for registration ${selected.value.data.registration_id}.`;
    open.value = false;
    await load();
  } catch {
    saveError.value =
      Object.values(decision.errors)[0] || 'Could not save this decision. Refresh the list and try again.';
  }
}
</script>

<template>
  <VCard variant="flat">
    <VCardText class="grid gap-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold">Migration review</h2>
        <VBtn variant="tonal" :loading="list.processing" @click="load">
          {{ entries ? 'Refresh list' : 'View saved registrations' }}
        </VBtn>
      </div>
      <p v-if="!entries">Review saved payment histories, verify family members and record decisions here.</p>
      <VAlert v-if="error" type="error" variant="tonal">{{ error }}</VAlert>
      <VAlert v-if="message" type="success" variant="tonal" role="status">{{ message }}</VAlert>
      <template v-if="entries?.length">
        <VTextField v-model="search" label="Find a name, email or registration ID" clearable hide-details />
        <VChipGroup v-model="filter" column color="primary" aria-label="Filter saved registrations">
          <VChip v-for="(label, key) in statuses" :key="key" :value="key" filter>
            {{ label }} · {{ entries.filter((row) => row.status === key).length }}
          </VChip>
        </VChipGroup>
        <template v-if="filter === 'review' && reasons.length">
          <VSelect v-model="reason" label="Review reason" :items="reasons" clearable hide-details />
          <p>
            {{ visible.length }} registrations · {{ tableRows.length }} payer emails. Opening a payer shows all their
            pending reviews, including those outside the filter.
          </p>
          <VAlert v-if="recovered.length" variant="tonal" type="info">
            {{ recovered.length }} adults have a later successful payment after a chargeback. Review these matches
            across all filters before linking.
            <VBtn variant="text" @click="confirmBatch('recover')">Review matches</VBtn>
          </VAlert>
          <div v-if="selection.length" class="flex flex-wrap items-center gap-3">
            <strong>{{ selection.length }} selected</strong>
            <VBtn variant="tonal" @click="confirmBatch('historical')">Keep as historical</VBtn>
            <VBtn variant="tonal" @click="confirmBatch('ignored')">Ignore selected</VBtn>
            <VBtn variant="text" @click="checked = []">Clear selection</VBtn>
          </div>
        </template>
      </template>
      <p v-else-if="entries">No registrations saved yet. Preview a file above to start.</p>
    </VCardText>
    <VDataTable
      v-if="entries?.length"
      :items="tableRows"
      :headers="filter === 'review' ? reviewHeaders : headers"
      v-model="checked"
      :show-select="filter === 'review'"
      select-strategy="all"
      item-value="id"
      :loading="detail.processing"
      no-data-text="No matching registrations. Clear the status filter or search."
    >
      <template #item.name="{ item }">
        <div v-for="row in item.rows" :key="row.id" class="py-1">
          <span v-if="filter === 'review'">#{{ row.registration_id }} · {{ row.membership }} · </span>
          <span>{{ row.name }}</span>
        </div>
      </template>
      <template #item.reason="{ item }"
        ><div class="min-w-48 py-2">{{ item.reason }}</div></template
      >
      <template #item.payment_count="{ item }">
        <span class="whitespace-nowrap tabular-nums">{{ item.paid_count }} / {{ item.payment_count }}</span>
      </template>
      <template #item.status="{ item }">{{ statuses[item.status] }}</template>
      <template #item.actions="{ item }">
        <VBtn
          :disabled="detail.processing"
          variant="text"
          color="primary"
          :aria-label="
            filter === 'review'
              ? `Review payer for registration ${item.registration_id}`
              : `View registration ${item.registration_id}`
          "
          @click="inspect(item.id)"
          >{{ filter === 'review' ? 'Review' : 'View' }}</VBtn
        >
      </template>
    </VDataTable>
    <VDialog v-model="batchOpen" max-width="540" scrollable :persistent="batch.processing">
      <VCard
        :title="
          batch.action === 'recover'
            ? 'Link recovered memberships?'
            : batch.action === 'historical'
              ? 'Keep as historical?'
              : 'Ignore registrations?'
        "
      >
        <VCardText class="grid gap-3">
          <p v-if="batch.action === 'recover'">
            Recheck and link these adult accounts and memberships, preserving reversed payments. No access, email or
            billing changes. This link cannot be undone here.
          </p>
          <p v-else>
            This applies to {{ batchRows.length }} selected registrations across all pages. No memberships or billing
            will change. You can reopen each decision later.
          </p>
          <ul class="max-h-48 overflow-auto wrap-anywhere">
            <li v-for="row in batchRows" :key="row.id">
              #{{ row.registration_id }} · {{ row.name }} · {{ row.membership }}
            </li>
          </ul>
          <VTextarea
            v-model="batch.notes"
            label="Reason for all selected records (optional)"
            rows="2"
            maxlength="1000"
          />
        </VCardText>
        <div v-if="batchError" class="mx-4 max-h-[30dvh] flex-none overflow-auto wrap-anywhere">
          <VAlert type="error" variant="tonal">{{ batchError }}</VAlert>
        </div>
        <VCardActions>
          <VBtn :disabled="batch.processing" @click="batchOpen = false">Cancel</VBtn>
          <VBtn
            color="primary"
            variant="flat"
            :loading="batch.processing"
            :disabled="!batchRows.length"
            @click="submitBatch"
          >
            {{ batch.action === 'recover' ? 'Link' : 'Confirm' }} {{ batchRows.length }}
            {{ batch.action === 'recover' ? 'memberships' : 'decisions' }}
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
    <VDialog v-model="groupOpen" max-width="820" scrollable :persistent="group.processing">
      <VCard v-if="selected && groupOpen" title="Review payer">
        <VCardText class="grid auto-rows-max gap-3 wrap-anywhere">
          <div class="flex flex-wrap justify-between gap-x-4 text-sm">
            <strong
              >{{ selected.data.email }} · {{ groupRows.length }}
              {{ groupRows.length === 1 ? 'registration' : 'registrations' }}</strong
            >
            <span>Existing payer: {{ selected.payer || 'None' }}</span>
          </div>
          <section
            v-for="(row, i) in groupRows"
            :key="row.id"
            class="grid min-w-0 items-start gap-x-4 gap-y-2 text-sm leading-5 md:grid-cols-[1fr_22rem]"
          >
            <VDivider class="col-span-full" />
            <div class="min-w-0">
              <h3 class="m-0! text-base font-semibold">
                #{{ row.registration_id }} ·
                <span>{{ row.name }}</span>
              </h3>
              <div>
                {{ row.membership }} · {{ row.record.birthdate || 'Birthdate unknown' }} ·
                {{ formatCurrency(row.record.price) }}/month
              </div>
              <div>{{ row.subscription }} · {{ row.record.subscription?.id || 'No subscription' }}</div>
            </div>
            <div class="grid min-w-0 gap-2">
              <VSelect
                v-model="group.rows[i].action"
                :items="payerActions(row)"
                :label="`Decision for #${row.registration_id}`"
                @update:model-value="
                  group.verified = false;
                  group.rows.forEach((item) => (item.acknowledged = false));
                  group.clearErrors();
                  saveError = '';
                "
                density="compact"
                hide-details
              />
              <div v-if="group.rows[i].action === 'same_person'">
                Same profile as {{ selected.payer || payerRows[0]?.name || 'the payer' }}. Separate subscription.
              </div>
              <div v-if="group.rows[i].action === 'paid_for_adult'">
                {{ selected.payer || payerRows[0]?.name || 'The payer' }} pays for {{ row.name }}. Separate profile
                without email or login. No guardian or profile access.
              </div>
              <VSelect
                v-if="row.membership === 'Child' && group.rows[i].action === 'link'"
                v-model="group.rows[i].child"
                :items="[...selected.children, { title: 'Create a separate child', value: 'new' }]"
                label="Child of this guardian"
                density="compact"
                hide-details
              />
            </div>
            <details class="col-span-full">
              <summary class="cursor-pointer font-medium">
                Review details · {{ row.paid_count }} of {{ row.payment_count }} paid
              </summary>
              <div class="my-2">{{ row.reason }} {{ suggestion(row, row.record) }}</div>
              <strong>Customer {{ row.record.customer_id }}</strong>
              <div v-for="(payment, index) in row.record.payments" :key="index">
                {{ payment.created_at }} · {{ payment.id }} · {{ formatCurrency(payment.amount) }} ·
                {{ payment.status }}
              </div>
            </details>
          </section>
          <VDivider />
          <div v-if="linkingChildren" class="grid gap-3 sm:grid-cols-2">
            <VTextField v-model="group.guardian_first_name" label="Verified guardian first name" hide-details />
            <VTextField v-model="group.guardian_last_name" label="Verified guardian last name" hide-details />
          </div>
          <VTextarea v-model="group.notes" label="Reason (optional)" rows="2" maxlength="1000" hide-details />
          <div class="text-sm">
            Linking can create a payer and memberships. Training access and Mollie billing stay unchanged.
          </div>
          <VCheckbox
            v-model="group.verified"
            :label="
              separateAdults
                ? 'I verified the payer, each separate adult’s identity and age, any guardianships and the billing history.'
                : 'I verified the selected decisions, identities, guardianships and billing history.'
            "
            hide-details
          />
        </VCardText>
        <div v-if="payerError || saveError" class="mx-4 max-h-[30dvh] flex-none overflow-auto wrap-anywhere">
          <VAlert
            v-if="!payerError && group.rows.some((_, i) => group.errors[`rows.${i}.acknowledged`])"
            type="warning"
            variant="tonal"
          >
            <strong>Confirm the identity before linking. The payer’s profile will stay unchanged.</strong>
            <template v-for="(item, i) in group.rows" :key="item.id">
              <VCheckbox
                v-if="group.errors[`rows.${i}.acknowledged`]"
                v-model="item.acknowledged"
                :label="`${group.errors[`rows.${i}.acknowledged`]} I verified this is the same adult.`"
                hide-details
                density="compact"
              />
            </template>
          </VAlert>
          <VAlert v-else :type="payerError ? 'warning' : 'error'" variant="tonal">{{ payerError || saveError }}</VAlert>
        </div>
        <VCardActions>
          <VBtn :disabled="group.processing" @click="groupOpen = false">Cancel</VBtn>
          <VBtn
            color="primary"
            variant="flat"
            :loading="group.processing"
            :disabled="
              !!payerError ||
              !group.verified ||
              group.rows.every((r) => r.action === 'skip') ||
              group.rows.some((item, i) => group.errors[`rows.${i}.acknowledged`] && !item.acknowledged)
            "
            @click="submitPayer"
            >Confirm payer decisions</VBtn
          >
        </VCardActions>
      </VCard>
    </VDialog>
    <VDialog v-model="open" max-width="740" scrollable :persistent="decision.processing">
      <VCard
        v-if="selected && record"
        :title="`Registration ${selected.data.registration_id} · ${statuses[selected.data.status]}`"
      >
        <VCardText class="grid gap-4 wrap-anywhere">
          <p><strong>Original assessment:</strong> {{ selected.data.reason }}</p>
          <p v-if="selected.data.status === 'review'">{{ suggestion(selected.data, record) }}</p>
          <div class="grid gap-4 sm:grid-cols-2">
            <section>
              <h3 class="font-semibold">{{ selected.data.name }} · {{ selected.data.membership }}</h3>
              <p>Birthdate: {{ record.birthdate || 'Unknown' }}</p>
              <p>{{ record.email }} · {{ record.phone || 'No phone' }}</p>
              <p>Existing payer: {{ selected.payer || 'None' }}</p>
            </section>
            <section>
              <h3 class="font-semibold">{{ record.plan }} · {{ formatCurrency(record.price) }}</h3>
              <p>Registered: {{ record.created_at }}</p>
              <p>Customer: {{ record.customer_id }}</p>
              <p>{{ record.subscription?.id || 'No subscription' }} · {{ selected.data.subscription }}</p>
            </section>
          </div>
          <section v-if="related?.length">
            <h3 class="font-semibold">Other registrations using this email</h3>
            <p v-for="row in related" :key="row.id">
              #{{ row.registration_id }} · {{ row.name }} · {{ row.membership }} · {{ row.subscription }} ·
              {{ statuses[row.status] }}
            </p>
          </section>
          <details>
            <summary class="cursor-pointer font-semibold">Payment history ({{ record.payments.length }})</summary>
            <VTable density="compact">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Payment ID</th>
                  <th>Amount</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(payment, index) in record.payments" :key="index">
                  <td>{{ payment.created_at }}</td>
                  <td>{{ payment.id }}</td>
                  <td>{{ formatCurrency(payment.amount) }}</td>
                  <td>{{ payment.status }}</td>
                </tr>
              </tbody>
            </VTable>
          </details>
          <p v-for="(entry, index) in selected.history" :key="index">
            <strong
              >{{ entry.date }} ·
              {{
                entry.action === 'paid_for_adult'
                  ? 'Paid for another adult'
                  : entry.action === 'same_person'
                    ? 'Additional subscription for the same person'
                    : entry.action
              }}</strong
            >
            <span v-if="entry.notes"> · {{ entry.notes }}</span>
          </p>
          <template v-if="selected.data.status === 'review' || canReopen">
            <VDivider />
            <VSelect v-if="!canReopen" v-model="decision.action" :items="actions" label="Decision" hide-details />
            <p v-if="canReopen">Reopen this registration to make another decision.</p>
            <template v-else-if="decision.action === 'link'">
              <p>
                Linking can create a payer and membership. Check all registrations for this email first. Access and
                Mollie billing stay unchanged.
              </p>
              <template v-if="record.option_id === 5">
                <VTextField v-model="decision.guardian_first_name" label="Verified guardian first name" hide-details />
                <VTextField v-model="decision.guardian_last_name" label="Verified guardian last name" hide-details />
                <VSelect
                  v-model="decision.child"
                  :items="[...selected.children, { title: 'Create a separate child', value: 'new' }]"
                  label="Child of this guardian"
                  hide-details
                />
              </template>
              <VCheckbox
                v-model="decision.verified"
                label="I verified the payer, member, guardianship if applicable and billing history."
                hide-details
              />
            </template>
            <p v-else>
              Keep the original registration and payment history. No membership will be created or cancelled.
            </p>
            <VTextarea v-model="decision.notes" label="Reason (optional)" rows="2" counter="1000" maxlength="1000" />
          </template>
        </VCardText>
        <div v-if="saveError" class="mx-4 max-h-[30dvh] flex-none overflow-auto wrap-anywhere">
          <VAlert type="error" variant="tonal">{{ saveError }}</VAlert>
        </div>
        <VCardActions>
          <VBtn :disabled="decision.processing" @click="open = false">Close</VBtn>
          <VBtn
            v-if="selected.data.status === 'review' || canReopen"
            variant="flat"
            color="primary"
            :loading="decision.processing"
            :disabled="decision.action === 'link' && !decision.verified"
            @click="submit"
          >
            {{ canReopen ? 'Reopen review' : decision.action === 'link' ? 'Link membership' : 'Save decision' }}
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </VCard>
</template>
