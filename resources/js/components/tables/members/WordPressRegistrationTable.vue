<script setup lang="ts">
import { formatCurrency } from '@/lib/formatters/number';
import { labels, type DisplayPreview } from '@/lib/wordpressPreview';

defineProps<{ rows: DisplayPreview['rows'] }>();

const headers = [
  { title: 'ID', key: 'id' },
  { title: 'Name', key: 'name' },
  { title: 'Membership', key: 'membership' },
  { title: 'Price', key: 'price', align: 'end' as const },
  { title: 'Payments', key: 'payments', align: 'end' as const },
  { title: 'Subscription', key: 'subscription' },
  { title: 'Import status', key: 'status' },
];
const colors = {
  new: 'info',
  matched: 'success',
  unchanged: undefined,
  incomplete: 'secondary',
  review: 'warning',
  invalid: 'error',
};
</script>

<template>
  <VDataTable :headers="headers" :items="rows" item-value="row" :items-per-page="10" show-expand expand-on-click>
    <template #item.id="{ item }">{{ item.id ?? `Row ${item.row}` }}</template>
    <template #item.price="{ item }">{{ item.price === null ? '—' : formatCurrency(item.price) }}</template>
    <template #item.payments="{ item }">{{ item.payments ?? '—' }}</template>
    <template #item.subscription="{ item }">
      <span class="capitalize">{{ item.subscription }}</span>
    </template>
    <template #item.status="{ item }">
      <VChip size="small" variant="tonal" :color="colors[item.status]">{{ labels[item.status] }}</VChip>
    </template>
    <template #item.data-table-expand="{ item, internalItem, isExpanded, toggleExpand }">
      <VBtn
        :icon="isExpanded(internalItem) ? 'mdi-chevron-up' : 'mdi-chevron-down'"
        :aria-expanded="isExpanded(internalItem)"
        :aria-label="`Details for file row ${item.row}`"
        size="small"
        variant="text"
        @click.stop="toggleExpand(internalItem)"
      />
    </template>
    <template #expanded-row="{ columns, item }">
      <tr>
        <td :colspan="columns.length">
          <div class="grid min-w-0 gap-4 py-4 wrap-anywhere">
            <p>
              <strong>File row {{ item.row }} · {{ labels[item.status] }}:</strong> {{ item.reason }}
            </p>
            <template v-if="item.record">
              <div class="grid gap-4 sm:grid-cols-3">
                <section>
                  <h3 class="font-semibold">Personal details</h3>
                  <p>Email: {{ item.record.email }}</p>
                  <p>Phone: {{ item.record.phone || '—' }}</p>
                  <p>Birthdate: {{ item.record.birthdate || '—' }}</p>
                </section>
                <section>
                  <h3 class="font-semibold">Membership</h3>
                  <p>Registered: {{ item.record.created_at }}</p>
                  <p>Plan: {{ item.record.plan }}</p>
                  <p>Billing interval: {{ item.record.interval }}</p>
                </section>
                <section>
                  <h3 class="font-semibold">Mollie billing</h3>
                  <p>Customer: {{ item.record.customer_id }}</p>
                  <template v-if="item.record.subscription">
                    <p>Subscription: {{ item.record.subscription.id }}</p>
                    <p>Amount: {{ formatCurrency(item.record.subscription.amount) }}</p>
                    <p>Status: {{ item.record.subscription.status }}</p>
                  </template>
                  <p v-else>No subscription on this registration.</p>
                </section>
              </div>
              <VTable v-if="item.record.payments.length" density="compact" height="auto" class="max-h-72 overflow-auto">
                <caption class="pb-2 text-left font-semibold">
                  Payment history
                </caption>
                <thead>
                  <tr>
                    <th>Date</th>
                    <th>Payment ID</th>
                    <th>Amount</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(payment, index) in item.record.payments" :key="index">
                    <td>{{ payment.created_at }}</td>
                    <td>{{ payment.id }}</td>
                    <td>{{ formatCurrency(payment.amount) }}</td>
                    <td class="capitalize">{{ payment.status.replaceAll('_', ' ') }}</td>
                  </tr>
                </tbody>
              </VTable>
              <p v-else>No payments recorded.</p>
            </template>
          </div>
        </td>
      </tr>
    </template>
  </VDataTable>
</template>
