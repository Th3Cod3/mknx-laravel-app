<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';

import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref(false);
const code = ref('');

const authConfigContent = computed<TwoFactorConfigContent>(() =>
  showRecoveryInput.value
    ? {
        title: 'Recovery code',
        description: 'Please confirm access to your account by entering one of your emergency recovery codes.',
        buttonText: 'login using an authentication code',
      }
    : {
        title: 'Authentication code',
        description: 'Enter the authentication code provided by your authenticator application.',
        buttonText: 'login using a recovery code',
      }
);

watchEffect(() => {
  setLayoutProps({ title: authConfigContent.value.title, description: authConfigContent.value.description });
});

function toggleRecoveryMode(clearErrors: () => void) {
  showRecoveryInput.value = !showRecoveryInput.value;
  clearErrors();
  code.value = '';
}
</script>

<template>
  <Head title="Two-factor authentication" />

  <Form
    v-bind="store.form()"
    reset-on-error
    @error="code = ''"
    v-slot="{ errors, processing, clearErrors }"
    class="text-center"
  >
    <template v-if="!showRecoveryInput">
      <input type="hidden" name="code" :value="code" />
      <VOtpInput v-model="code" :length="6" :disabled="processing" autofocus />
      <VAlert v-if="errors.code" type="error" variant="tonal" role="alert" class="mb-4">{{ errors.code }}</VAlert>
    </template>
    <VTextField
      v-else
      name="recovery_code"
      label="Recovery code"
      placeholder="Enter recovery code"
      variant="outlined"
      autofocus
      required
      :error-messages="errors.recovery_code"
    />

    <VBtn type="submit" color="primary" class="text-primary-foreground" block :loading="processing">Continue</VBtn>
    <div class="mt-4 text-sm text-muted-foreground">
      or you can
      <VBtn type="button" variant="text" color="primary" size="small" @click="toggleRecoveryMode(clearErrors)">
        {{ authConfigContent.buttonText }}
      </VBtn>
    </div>
  </Form>
</template>
