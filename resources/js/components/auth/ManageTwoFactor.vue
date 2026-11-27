<script setup lang="ts">
import { onUnmounted, ref } from 'vue';

import { Form } from '@inertiajs/vue3';

import TwoFactorRecoveryCodes from '@/components/auth/TwoFactorRecoveryCodes.vue';
import TwoFactorSetupModal from '@/components/modals/auth/TwoFactorSetupModal.vue';

import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';

import { disable, enable } from '@/wayfinder/routes/two-factor';

export type Props = {
  canManageTwoFactor?: boolean;
  requiresConfirmation?: boolean;
  twoFactorEnabled?: boolean;
};

withDefaults(defineProps<Props>(), {
  canManageTwoFactor: false,
  requiresConfirmation: false,
  twoFactorEnabled: false,
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref<boolean>(false);

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
  <VCard v-if="canManageTwoFactor" variant="flat" tag="section" aria-labelledby="two-factor-heading">
    <VCardItem prepend-icon="mdi-shield-outline">
      <VCardTitle id="two-factor-heading" tag="h2" class="text-wrap">Two-factor authentication</VCardTitle>

      <VCardSubtitle class="text-wrap">Add an extra step when signing in.</VCardSubtitle>
    </VCardItem>

    <VCardText class="space-y-4">
      <template v-if="!twoFactorEnabled">
        <p class="text-sm text-muted-foreground">
          When you enable two-factor authentication, you’ll enter a code from your authenticator app each time you sign
          in.
        </p>

        <VBtn v-if="hasSetupData" color="primary" prepend-icon="mdi-shield-check" @click="showSetupModal = true">
          Continue setup
        </VBtn>

        <Form v-else v-bind="enable.form()" @success="showSetupModal = true" #default="{ processing }">
          <VBtn type="submit" color="primary" :loading="processing">Enable 2FA</VBtn>
        </Form>
      </template>

      <template v-else>
        <p class="text-sm text-muted-foreground">Use the code from your authenticator app when you sign in.</p>

        <Form v-bind="disable.form()" #default="{ processing }">
          <VBtn color="error" type="submit" :loading="processing">Disable 2FA</VBtn>
        </Form>

        <TwoFactorRecoveryCodes />
      </template>
    </VCardText>

    <TwoFactorSetupModal
      v-model:isOpen="showSetupModal"
      :requiresConfirmation="requiresConfirmation"
      :twoFactorEnabled="twoFactorEnabled"
    />
  </VCard>
</template>
