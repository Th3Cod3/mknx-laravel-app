<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

import AuthCard from '@/components/cards/auth/AuthCard.vue';
import PasswordInput from '@/components/forms/auth/PasswordInput.vue';
import TextLink from '@/components/general/TextLink.vue';

import { login } from '@/wayfinder/routes';
import { store } from '@/wayfinder/routes/register';

defineProps<{
  passwordRules: string;
}>();
</script>

<template>
  <Head title="Register" />

  <AuthCard title="Create an account" description="Enter your details below to create your account">
    <Form
      v-bind="store.form()"
      :reset-on-success="['password', 'password_confirmation']"
      v-slot="{ errors, processing }"
    >
      <VTextField
        id="first_name"
        name="first_name"
        label="First name"
        autocomplete="given-name"
        placeholder="First name"
        variant="outlined"
        required
        autofocus
        :tabindex="1"
        :error-messages="errors.first_name"
      />

      <VTextField
        id="last_name"
        name="last_name"
        label="Last name"
        autocomplete="family-name"
        variant="outlined"
        required
        :tabindex="2"
        :error-messages="errors.last_name"
      />

      <VTextField
        id="email"
        name="email"
        label="Email address"
        type="email"
        autocomplete="email"
        placeholder="email@example.com"
        variant="outlined"
        required
        :tabindex="3"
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
        :tabindex="4"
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
        :tabindex="5"
        :error-messages="errors.password_confirmation"
      />

      <VBtn
        type="submit"
        color="primary"
        class="text-primary-foreground"
        block
        :loading="processing"
        :tabindex="6"
        data-test="register-user-button"
      >
        Create account
      </VBtn>

      <div class="mt-6 text-center text-sm text-muted-foreground">
        Already have an account? <TextLink :href="login()" :tabindex="7">Log in</TextLink>
      </div>
    </Form>
  </AuthCard>
</template>
