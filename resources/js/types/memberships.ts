import type { Inertia } from '@/wayfinder/types';

type PlansPage = Inertia.Pages.Memberships.Plans;

export type EnumOption = PlansPage['kinds'][number];
export type Plan = PlansPage['plans'][number];
