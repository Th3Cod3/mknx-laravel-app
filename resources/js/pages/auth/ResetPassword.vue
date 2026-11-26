<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

import AuthCard from '@/components/cards/auth/AuthCard.vue';
import PasswordInput from '@/components/forms/auth/PasswordInput.vue';

import { update } from '@/wayfinder/routes/password';

defineProps<{
  token: string;
  email: string;
  passwordRules: string;
}>();
</script>

<template>
  <Head title="Reset password" />

  <AuthCard title="Reset password" description="Please enter your new password below">
    <Form
      v-bind="update.form()"
      :transform="(data) => ({ ...data, token, email })"
      :reset-on-success="['password', 'password_confirmation']"
      v-slot="{ errors, processing }"
    >
      <VTextField
        id="email"
        name="email"
        label="Email"
        type="email"
        autocomplete="email"
        :model-value="email"
        variant="outlined"
        readonly
        :error-messages="errors.email"
      />

      <PasswordInput
        id="password"
        name="password"
        label="Password"
        autocomplete="new-password"
        placeholder="Password"
        :passwordrules="passwordRules"
        autofocus
        :error-messages="errors.password"
      />

      <PasswordInput
        id="password_confirmation"
        name="password_confirmation"
        label="Confirm password"
        autocomplete="new-password"
        placeholder="Confirm password"
        :passwordrules="passwordRules"
        :error-messages="errors.password_confirmation"
      />

      <VBtn
        type="submit"
        color="primary"
        class="text-primary-foreground"
        block
        :loading="processing"
        data-test="reset-password-button"
      >
        Reset password
      </VBtn>
    </Form>
  </AuthCard>
</template>
