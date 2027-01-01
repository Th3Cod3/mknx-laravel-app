import type { Inertia } from '@/wayfinder/types';

type PlansPage = Inertia.Pages.Memberships.Plans;

export type EnumOption = PlansPage['kinds'][number];
export type Plan = PlansPage['plans'][number];

export type CheckoutChild = {
  id?: string;
  name?: string;
  first_name: string;
  last_name: string;
  email: string | null;
};
