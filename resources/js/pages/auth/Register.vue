<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{
  passwordRules: string;
}>();

defineOptions({
  layout: {
    title: 'Create an account',
    description: 'Enter your details below to create your account',
  },
});
</script>

<template>
  <Head title="Register" />

  <Form v-bind="store.form()" :reset-on-success="['password', 'password_confirmation']" v-slot="{ errors, processing }">
    <VTextField
      id="name"
      name="name"
      label="Name"
      autocomplete="name"
      placeholder="Full name"
      variant="outlined"
      required
      autofocus
      :tabindex="1"
      :error-messages="errors.name"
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
      :tabindex="2"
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
      :tabindex="3"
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
      :tabindex="4"
      :error-messages="errors.password_confirmation"
    />

    <VBtn
      type="submit"
      color="primary"
      class="text-primary-foreground"
      block
      :loading="processing"
      :tabindex="5"
      data-test="register-user-button"
    >
      Create account
    </VBtn>

    <div class="mt-6 text-center text-sm text-muted-foreground">
      Already have an account? <TextLink :href="login()" :tabindex="6">Log in</TextLink>
    </div>
  </Form>
</template>
