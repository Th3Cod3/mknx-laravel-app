import type { Inertia } from '@/wayfinder/types';

// Wayfinder emits the resource rows but not Laravel's pagination wrapper for this Inertia prop.
export type ImpersonationUserPage = {
  data: Inertia.Pages.Auth.Impersonation['users'];
  meta: {
    current_page: number;
    per_page: number;
    total: number;
  };
};
