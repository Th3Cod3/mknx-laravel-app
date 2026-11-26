<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';

import { Form } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';

import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';

import { confirm } from '@/wayfinder/routes/two-factor';
import type { TwoFactorConfigContent } from '@/types';

const isOpen = defineModel<boolean>('isOpen');

const { requiresConfirmation, twoFactorEnabled } = defineProps<{
  requiresConfirmation: boolean;
  twoFactorEnabled: boolean;
}>();

const { copy, copied } = useClipboard();
const { qrCodeSvg, manualSetupKey, clearSetupData, fetchSetupData, errors } = useTwoFactorAuth();
const showVerificationStep = ref(false);
const showSetupKey = ref(false);
const code = ref('');
const pinInputContainerRef = useTemplateRef('pinInputContainerRef');

const modalConfig = computed<TwoFactorConfigContent>(() => {
  if (twoFactorEnabled) {
    return {
      title: 'Two-factor authentication enabled',
      description:
        'Two-factor authentication is now enabled. Scan the QR code or enter the setup key in your authenticator app.',
      buttonText: 'Close',
    };
  }

  if (showVerificationStep.value) {
    return {
      title: 'Verify authentication code',
      description: 'Enter the 6-digit code from your authenticator app',
      buttonText: 'Continue',
    };
  }

  return {
    title: 'Enable two-factor authentication',
    description:
      'To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app',
    buttonText: 'Continue',
  };
});

watch(isOpen, async (open) => {
  if (!open) {
    if (twoFactorEnabled) {
      clearSetupData();
    }
    showVerificationStep.value = false;
    showSetupKey.value = false;
    code.value = '';
  } else if (!qrCodeSvg.value) {
    await fetchSetupData();
  }
});

function handleModalNextStep() {
  if (requiresConfirmation) {
    showVerificationStep.value = true;
    nextTick(() => pinInputContainerRef.value?.querySelector('input')?.focus());
    return;
  }

  clearSetupData();
  isOpen.value = false;
}
</script>

<template>
  <VDialog v-model="isOpen" max-width="440">
    <VCard>
      <VCardItem class="text-center">
        <VIcon icon="mdi-shield-check" color="primary" size="32" class="mb-3" />

        <VCardTitle class="text-wrap">{{ modalConfig.title }}</VCardTitle>

        <VCardSubtitle class="text-wrap">{{ modalConfig.description }}</VCardSubtitle>
      </VCardItem>

      <VCardText v-if="!showVerificationStep" class="text-center">
        <VAlert v-if="errors?.length" type="error" variant="tonal" class="mb-4">
          <p v-for="(error, index) in errors" :key="index">{{ error }}</p>
        </VAlert>

        <template v-else>
          <VSheet color="#ffffff" rounded="lg" border class="mx-auto mb-4 flex size-64 items-center justify-center p-4">
            <VProgressCircular v-if="!qrCodeSvg" indeterminate color="primary" />

            <div v-else v-html="qrCodeSvg" class="flex size-full items-center justify-center text-black" />
          </VSheet>

          <VBtn color="primary" block @click="handleModalNextStep">{{ modalConfig.buttonText }}</VBtn>

          <VDivider class="my-4" />

          <p class="mb-3 text-sm text-muted-foreground">or enter the code manually</p>

          <VProgressLinear v-if="!manualSetupKey" indeterminate color="primary" />

          <VTextField
            v-else
            :model-value="manualSetupKey"
            :type="showSetupKey ? 'text' : 'password'"
            label="Setup key"
            variant="outlined"
            readonly
            hide-details
          >
            <template #append-inner>
              <VBtn
                type="button"
                variant="text"
                size="small"
                :icon="showSetupKey ? 'mdi-eye-off' : 'mdi-eye'"
                :aria-label="showSetupKey ? 'Hide setup key' : 'Show setup key'"
                :aria-pressed="showSetupKey"
                @click="showSetupKey = !showSetupKey"
              />

              <VBtn
                type="button"
                variant="text"
                size="small"
                :icon="copied ? 'mdi-check' : 'mdi-content-copy'"
                :aria-label="copied ? 'Copied' : 'Copy setup key'"
                @click="copy(manualSetupKey || '')"
              />
            </template>
          </VTextField>
        </template>
      </VCardText>

      <VCardText v-else>
        <div ref="pinInputContainerRef">
          <Form
            v-bind="confirm.form()"
            error-bag="confirmTwoFactorAuthentication"
            reset-on-error
            @finish="code = ''"
            @success="isOpen = false"
            v-slot="{ errors: formErrors, processing }"
          >
            <input type="hidden" name="code" :value="code" />

            <VOtpInput v-model="code" :length="6" :disabled="processing" autofocus />

            <VAlert v-if="formErrors.code" type="error" variant="tonal" class="mb-4">{{ formErrors.code }}</VAlert>

            <div class="mt-4 flex gap-3">
              <VBtn
                type="button"
                variant="outlined"
                :disabled="processing"
                class="flex-1"
                @click="showVerificationStep = false"
              >
                Back
              </VBtn>

              <VBtn type="submit" color="primary" class="flex-1" :loading="processing" :disabled="code.length < 6">
                Confirm
              </VBtn>
            </div>
          </Form>
        </div>
      </VCardText>
    </VCard>
  </VDialog>
</template>
