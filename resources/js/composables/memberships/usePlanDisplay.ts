import { computed } from 'vue';

import type { Plan } from '@/types/memberships';

export function usePlanDisplay(getPlan: () => Plan) {
  return computed(() => {
    const plan = getPlan();
    let audienceLabel = 'For adults';

    if (plan.audience.value === 'child') {
      audienceLabel = 'For children — a guardian pays';
    } else if (plan.audience.value === 'all') {
      audienceLabel = 'For everyone';
    }

    let validityLabel = '';
    if (plan.duration_days) {
      const unit = plan.duration_days === 1 ? 'day' : 'days';
      if (plan.kind.value === 'stamp_card') {
        validityLabel = `Use your stamps within ${plan.duration_days} ${unit} of activation. Unused stamps expire after this period.`;
      } else {
        validityLabel = `Valid for ${plan.duration_days} ${unit}`;
      }
    }

    let stampsLabel = '';
    if (plan.visits) {
      const unit = plan.visits === 1 ? 'stamp' : 'stamps';
      stampsLabel = `${plan.visits} ${unit} · one stamp per visit`;
    }

    let billingLabel = plan.billing_interval ?? '';
    if (plan.billing_interval === '1 month') {
      billingLabel = 'month';
    } else if (plan.billing_interval === '1 year') {
      billingLabel = 'year';
    }

    return { ...plan, audienceLabel, validityLabel, stampsLabel, billingLabel };
  });
}
