<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import AuthCard from '@/components/cards/auth/AuthCard.vue';
import PasswordInput from '@/components/forms/auth/PasswordInput.vue';

import { login } from '@/wayfinder/routes';
import { store } from '@/wayfinder/routes/register';

defineProps<{
  passwordRules: string;
}>();
</script>

<template>
  <Head title="Register" />

  <AuthCard title="Create an account" description="Enter your details below to create your account">
    <VSheet
      color="surface-variant"
      rounded="lg"
      class="mb-6 flex flex-col gap-2 p-3 text-center sm:flex-row sm:items-center sm:justify-between sm:text-left"
    >
      <p class="text-sm font-semibold">Already have an account?</p>

      <Link :as="VBtn" :href="login()" variant="tonal" color="primary" rounded="lg" prepend-icon="mdi-login">
        Log in
      </Link>
    </VSheet>

    <Form
      v-bind="store.form()"
      :reset-on-success="['password', 'password_confirmation']"
      v-slot="{ errors, processing }"
    >
      <div class="grid sm:grid-cols-2 sm:gap-x-3">
        <VTextField
          id="first_name"
          name="first_name"
          label="First name"
          autocomplete="given-name"
          placeholder="First name"
          variant="outlined"
          required
          :error-messages="errors.first_name"
        />

        <VTextField
          id="last_name"
          name="last_name"
          label="Last name"
          autocomplete="family-name"
          variant="outlined"
          required
          :error-messages="errors.last_name"
        />
      </div>

      <VTextField
        id="email"
        name="email"
        label="Email address"
        type="email"
        autocomplete="email"
        placeholder="email@example.com"
        variant="outlined"
        required
        :error-messages="errors.email"
      />

      <PasswordInput
        id="password"
        name="password"
        label="Password"
        autocomplete="new-password"
        placeholder="Password"
        :passwordrules="passwordRules"
        required
        :error-messages="errors.password"
      />

      <PasswordInput
        id="password_confirmation"
        name="password_confirmation"
        label="Confirm password"
        autocomplete="new-password"
        placeholder="Confirm password"
        :passwordrules="passwordRules"
        required
        :error-messages="errors.password_confirmation"
      />

      <VBtn
        type="submit"
        color="primary"
        rounded="lg"
        class="text-primary-foreground"
        block
        :loading="processing"
        data-test="register-user-button"
      >
        Create account
      </VBtn>
    </Form>
  </AuthCard>
</template>
