<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

import AuthCard from '@/components/cards/auth/AuthCard.vue';
import TextLink from '@/components/general/TextLink.vue';

import { login } from '@/wayfinder/routes';
import { email } from '@/wayfinder/routes/password';

defineProps<{
  status?: string;
}>();
</script>

<template>
  <Head title="Forgot password" />

  <AuthCard title="Forgot password" description="Enter your email to receive a password reset link">
    <VAlert v-if="status" type="success" variant="tonal" role="status" class="mb-4">{{ status }}</VAlert>

    <Form v-bind="email.form()" v-slot="{ errors, processing }">
      <VTextField
        id="email"
        name="email"
        label="Email address"
        type="email"
        autocomplete="off"
        placeholder="email@example.com"
        variant="outlined"
        autofocus
        :error-messages="errors.email"
      />

      <VBtn
        type="submit"
        color="primary"
        class="text-primary-foreground"
        block
        :loading="processing"
        data-test="email-password-reset-link-button"
      >
        Email password reset link
      </VBtn>
    </Form>

    <div class="mt-6 text-center text-sm text-muted-foreground">
      Or, return to <TextLink :href="login()">log in</TextLink>
    </div>
  </AuthCard>
</template>
