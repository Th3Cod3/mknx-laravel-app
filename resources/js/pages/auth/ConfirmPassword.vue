<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

import PasskeyVerify from '@/components/auth/PasskeyVerify.vue';
import AuthCard from '@/components/cards/auth/AuthCard.vue';
import PasswordInput from '@/components/forms/auth/PasswordInput.vue';

import {
  index as confirmOptions,
  store as confirmStore,
} from '@/wayfinder/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import { store } from '@/wayfinder/routes/password/confirm';
</script>

<template>
  <Head title="Confirm password" />

  <AuthCard
    title="Confirm password"
    description="This is a secure area of the application. Please confirm your password before continuing."
  >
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
  </AuthCard>
</template>
