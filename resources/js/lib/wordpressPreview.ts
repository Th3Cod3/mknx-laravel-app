export const labels = {
  new: 'New',
  matched: 'Matched',
  unchanged: 'Unchanged',
  incomplete: 'Incomplete',
  review: 'Needs review',
  invalid: 'Invalid',
};

export type Status = keyof typeof labels;
type Assessment = { row: number; status: Status; reason: string };
export type Preview = { counts: Record<Status, number>; rows: Assessment[]; confirmation: string };

type BillingRecord = { id: string; created_at: string; amount: string; status: string };
export type Registration = {
  id: number;
  first_name: string;
  last_name: string;
  email: string;
  customer_id: string;
  phone?: string | null;
  birthdate?: string | null;
  option_id: number;
  plan: string;
  price: string;
  interval: string;
  created_at: string;
  payments: BillingRecord[];
  subscription: BillingRecord | null;
};

export function displayPreview(response: Preview, contents: string) {
  const { registrations }: { registrations: unknown[] } = JSON.parse(contents);
  const emails = new Set<string>();
  const totals = { adult: 0, child: 0, payments: 0, paid: 0, active: 0, pending: 0, subscriptions: 0, none: 0 };

  const rows = response.rows.map((assessment) => {
    const source = registrations[assessment.row - 1];
    if (source && typeof source === 'object' && 'email' in source && typeof source.email === 'string') {
      const email = source.email.trim().toLowerCase();
      if (email) emails.add(email);
    }

    // The server validates the same file and returns one assessment per source row.
    const record = assessment.status === 'invalid' ? null : (source as Registration);
    if (record) {
      if (record.option_id === 4) totals.adult++;
      if (record.option_id === 5) totals.child++;
      totals.payments += record.payments.length;
      totals.paid += record.payments.filter((payment) => payment.status === 'paid').length;
      if (record.subscription) {
        totals.subscriptions++;
        if (record.subscription.status === 'active') totals.active++;
        if (record.subscription.status === 'pending') totals.pending++;
      } else {
        totals.none++;
      }
    }
    return {
      ...assessment,
      record,
      id: record?.id ?? null,
      name: record ? `${record.first_name} ${record.last_name}` : '—',
      membership: record?.option_id === 4 ? 'Adult' : record?.option_id === 5 ? 'Child' : '—',
      price: record ? Number(record.price) : null,
      payments: record?.payments.length ?? null,
      subscription: record ? (record.subscription?.status ?? 'none') : '—',
    };
  });

  return { counts: response.counts, confirmation: response.confirmation, rows, uniqueEmails: emails.size, totals };
}

export type DisplayPreview = ReturnType<typeof displayPreview>;
