<script setup lang="ts">
import { router } from '@inertiajs/vue3';

import PasskeyItem from '@/components/auth/PasskeyItem.vue';
import PasskeyRegister from '@/components/auth/PasskeyRegister.vue';

import type { Passkey } from '@/types/auth';
import { destroy } from '@/wayfinder/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';

export type Props = {
  canManagePasskeys?: boolean;
  passkeys?: Passkey[];
};

withDefaults(defineProps<Props>(), {
  canManagePasskeys: false,
  passkeys: () => [],
});

function handleDelete(id: number, onError: () => void) {
  router.delete(destroy.url(id), {
    preserveScroll: true,
    onError,
  });
}

function handleRegisterSuccess() {
  router.reload();
}
</script>

<template>
  <VCard v-if="canManagePasskeys" variant="flat" tag="section" aria-labelledby="passkeys-heading">
    <VCardItem prepend-icon="mdi-key-outline">
      <VCardTitle id="passkeys-heading" tag="h2" class="text-wrap">Passkeys</VCardTitle>

      <VCardSubtitle class="text-wrap">Manage your passkeys for passwordless sign-in.</VCardSubtitle>
    </VCardItem>

    <VCardText class="space-y-4">
      <VList v-if="passkeys.length" border rounded="lg" aria-label="Passkeys">
        <PasskeyItem v-for="passkey in passkeys" :key="passkey.id" :passkey="passkey" @remove="handleDelete" />
      </VList>

      <VSheet v-else color="surface-variant" rounded="lg" class="p-4">
        <p class="font-medium">No passkeys yet</p>

        <p class="mt-1 text-sm">Add a passkey to sign in without a password.</p>
      </VSheet>

      <PasskeyRegister @success="handleRegisterSuccess" />
    </VCardText>
  </VCard>
</template>
