<script setup lang="ts">
import { nextTick, onMounted, ref, useTemplateRef } from 'vue';

import { Form } from '@inertiajs/vue3';

import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';

import { regenerateRecoveryCodes } from '@/wayfinder/routes/two-factor';

const { recoveryCodesList, fetchRecoveryCodes, errors } = useTwoFactorAuth();
const isRecoveryCodesVisible = ref(false);
const recoveryCodeSectionRef = useTemplateRef('recoveryCodeSectionRef');

async function toggleRecoveryCodesVisibility() {
  if (!isRecoveryCodesVisible.value && !recoveryCodesList.value.length) {
    await fetchRecoveryCodes();
  }

  isRecoveryCodesVisible.value = !isRecoveryCodesVisible.value;

  if (isRecoveryCodesVisible.value) {
    await nextTick();
    recoveryCodeSectionRef.value?.scrollIntoView({ behavior: 'smooth' });
  }
}

onMounted(async () => {
  if (!recoveryCodesList.value.length) {
    await fetchRecoveryCodes();
  }
});
</script>

<template>
  <VCard variant="outlined">
    <VCardItem prepend-icon="mdi-lock-outline">
      <VCardTitle class="text-wrap">2FA recovery codes</VCardTitle>

      <VCardSubtitle class="text-wrap">
        Store these codes in a secure password manager in case you lose your 2FA device.
      </VCardSubtitle>
    </VCardItem>

    <VCardText>
      <div class="flex flex-wrap gap-3">
        <VBtn
          color="primary"
          :prepend-icon="isRecoveryCodesVisible ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
          @click="toggleRecoveryCodesVisibility"
        >
          {{ isRecoveryCodesVisible ? 'Hide' : 'View' }} recovery codes
        </VBtn>

        <Form
          v-if="isRecoveryCodesVisible && recoveryCodesList.length"
          v-bind="regenerateRecoveryCodes.form()"
          :options="{ preserveScroll: true }"
          @success="fetchRecoveryCodes"
          v-slot="{ processing }"
        >
          <VBtn
            type="submit"
            variant="outlined"
            prepend-icon="mdi-refresh"
            :loading="processing"
            text="Regenerate codes"
          />
        </Form>
      </div>

      <div v-if="isRecoveryCodesVisible" ref="recoveryCodeSectionRef" class="mt-4">
        <VAlert v-if="errors?.length" type="error" variant="tonal" class="mb-3">
          <p v-for="(error, index) in errors" :key="index">{{ error }}</p>
        </VAlert>

        <template v-else>
          <VProgressLinear v-if="!recoveryCodesList.length" indeterminate color="primary" />

          <div v-else class="grid gap-1 rounded-lg bg-muted p-4 font-mono text-sm">
            <div v-for="(code, index) in recoveryCodesList" :key="index">{{ code }}</div>
          </div>

          <p class="mt-3 text-xs text-muted-foreground">
            Each recovery code can be used once. Regenerate codes when you need more.
          </p>
        </template>
      </div>
    </VCardText>
  </VCard>
</template>
