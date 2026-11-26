<script setup lang="ts">
import { router } from '@inertiajs/vue3';

import PasskeyItem from '@/components/auth/PasskeyItem.vue';
import PasskeyRegister from '@/components/auth/PasskeyRegister.vue';
import Heading from '@/components/general/Heading.vue';

import { destroy } from '@/wayfinder/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import type { Passkey } from '@/types/auth';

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
  <div v-if="canManagePasskeys" class="space-y-6">
    <Heading variant="small" title="Passkeys" description="Manage your passkeys for passwordless sign-in" />

    <VCard variant="outlined">
      <VList v-if="passkeys.length" aria-label="Passkeys">
        <PasskeyItem v-for="passkey in passkeys" :key="passkey.id" :passkey="passkey" @remove="handleDelete" />
      </VList>

      <VCardText v-else class="text-center">
        <VIcon icon="mdi-key-outline" size="32" color="primary" class="mb-3" />

        <p class="font-medium">No passkeys yet</p>

        <p class="text-sm text-muted-foreground">Add a passkey to sign in without a password</p>
      </VCardText>
    </VCard>

    <PasskeyRegister @success="handleRegisterSuccess" />
  </div>
</template>
