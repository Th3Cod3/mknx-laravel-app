<script setup lang="ts">
import { onUnmounted, ref } from 'vue';

import { Form } from '@inertiajs/vue3';

import TwoFactorRecoveryCodes from '@/components/auth/TwoFactorRecoveryCodes.vue';
import Heading from '@/components/general/Heading.vue';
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
  <div v-if="canManageTwoFactor" class="space-y-6">
    <Heading
      variant="small"
      title="Two-factor authentication"
      description="Manage your two-factor authentication settings"
    />

    <div v-if="!twoFactorEnabled" class="flex flex-col items-start justify-start space-y-4">
      <p class="text-sm text-muted-foreground">
        When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be
        retrieved from a TOTP-supported application on your phone.
      </p>

      <div>
        <VBtn v-if="hasSetupData" color="primary" prepend-icon="mdi-shield-check" @click="showSetupModal = true">
          Continue setup
        </VBtn>

        <Form v-else v-bind="enable.form()" @success="showSetupModal = true" #default="{ processing }">
          <VBtn type="submit" color="primary" :loading="processing"> Enable 2FA </VBtn>
        </Form>
      </div>
    </div>

    <div v-else class="flex flex-col items-start justify-start space-y-4">
      <p class="text-sm text-muted-foreground">
        You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported
        application on your phone.
      </p>

      <div class="relative inline">
        <Form v-bind="disable.form()" #default="{ processing }">
          <VBtn color="error" type="submit" :loading="processing"> Disable 2FA </VBtn>
        </Form>
      </div>

      <TwoFactorRecoveryCodes />
    </div>

    <TwoFactorSetupModal
      v-model:isOpen="showSetupModal"
      :requiresConfirmation="requiresConfirmation"
      :twoFactorEnabled="twoFactorEnabled"
    />
  </div>
</template>
