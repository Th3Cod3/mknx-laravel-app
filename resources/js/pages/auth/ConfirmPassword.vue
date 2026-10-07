<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

import {
  index as confirmOptions,
  store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { store } from '@/routes/password/confirm';

defineOptions({
  layout: {
    title: 'Confirm password',
    description: 'This is a secure area of the application. Please confirm your password before continuing.',
  },
});
</script>

<template>
  <Head title="Confirm password" />

  <PasskeyVerify
    :routes="{ options: confirmOptions(), submit: confirmStore() }"
    label="Confirm with passkey"
    loading-label="Confirming..."
    separator="Or confirm with password"
  />

  <Form v-bind="store.form()" reset-on-success v-slot="{ errors, processing }">
    <PasswordInput
      id="password"
      name="password"
      label="Password"
      autocomplete="current-password"
      autofocus
      required
      :error-messages="errors.password"
    />

    <VBtn
      type="submit"
      color="primary"
      class="text-primary-foreground"
      block
      :loading="processing"
      data-test="confirm-password-button"
    >
      Confirm password
    </VBtn>
  </Form>
</template>
