<script setup lang="ts">
import { ref } from 'vue';

import { Form, Head } from '@inertiajs/vue3';

import PasskeyVerify from '@/components/auth/PasskeyVerify.vue';
import AuthCard from '@/components/cards/auth/AuthCard.vue';
import TextLink from '@/components/general/TextLink.vue';

import { register } from '@/wayfinder/routes';
import { store } from '@/wayfinder/routes/login';
import { request } from '@/wayfinder/routes/password';

defineProps<{
  status?: string;
  canResetPassword: boolean;
}>();

const password = ref('');
const showPassword = ref(false);
</script>

<template>
  <Head title="Log in" />

  <AuthCard title="Log in to your account" description="Enter your email and password below to log in">
    <VAlert v-if="status" type="success" variant="tonal" role="status" class="mb-4">
      {{ status }}
    </VAlert>

    <PasskeyVerify />

    <Form
      v-bind="store.form()"
      :reset-on-success="['password']"
      @success="password = ''"
      v-slot="{ errors, processing }"
      class="flex flex-col gap-2"
    >
      <VTextField
        id="email"
        name="email"
        label="Email address"
        type="email"
        autocomplete="email"
        placeholder="email@example.com"
        variant="outlined"
        required
        autofocus
        :tabindex="1"
        :error-messages="errors.email"
      />

      <div v-if="canResetPassword" class="text-right">
        <TextLink :href="request()" :tabindex="5">Forgot your password?</TextLink>
      </div>

      <VTextField
        v-model="password"
        id="password"
        name="password"
        label="Password"
        :type="showPassword ? 'text' : 'password'"
        autocomplete="current-password"
        variant="outlined"
        required
        :tabindex="2"
        :error-messages="errors.password"
      >
        <template #append-inner>
          <VBtn
            type="button"
            variant="text"
            size="small"
            :icon="showPassword ? 'mdi-eye-off' : 'mdi-eye'"
            :aria-label="showPassword ? 'Hide password' : 'Show password'"
            :tabindex="-1"
            @click="showPassword = !showPassword"
          />
        </template>
      </VTextField>

      <VCheckbox id="remember" name="remember" label="Remember me" true-value="1" hide-details :tabindex="3" />

      <VBtn
        type="submit"
        color="primary"
        class="text-primary-foreground"
        block
        :loading="processing"
        :tabindex="4"
        data-test="login-button"
        text="Log in"
      />

      <div class="text-center text-sm text-muted-foreground">
        Don't have an account?

        <TextLink :href="register()" :tabindex="5">Sign up</TextLink>
      </div>
    </Form>
  </AuthCard>
</template>
