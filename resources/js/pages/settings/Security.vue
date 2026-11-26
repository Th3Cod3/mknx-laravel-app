<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

import ManagePasskeys from '@/components/auth/ManagePasskeys.vue';
import type { Props as ManagePasskeysProps } from '@/components/auth/ManagePasskeys.vue';
import ManageTwoFactor from '@/components/auth/ManageTwoFactor.vue';
import type { Props as ManageTwoFactorProps } from '@/components/auth/ManageTwoFactor.vue';
import PasswordInput from '@/components/forms/auth/PasswordInput.vue';
import Heading from '@/components/general/Heading.vue';

import SecurityController from '@/wayfinder/App/Http/Controllers/Settings/SecurityController';
import { edit } from '@/wayfinder/routes/security';

type Props = {
  passwordRules: string;
} & ManagePasskeysProps &
  ManageTwoFactorProps;

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Security settings', href: edit() }],
  },
});

defineProps<Props>();
</script>

<template>
  <Head title="Security settings" />

  <h1 class="sr-only">Security settings</h1>

  <div class="space-y-6">
    <Heading
      variant="small"
      title="Update password"
      description="Ensure your account is using a long, random password to stay secure"
    />

    <Form
      v-bind="SecurityController.update.form()"
      :options="{ preserveScroll: true }"
      reset-on-success
      :reset-on-error="['password', 'password_confirmation', 'current_password']"
      v-slot="{ errors, processing }"
    >
      <PasswordInput
        id="current_password"
        name="current_password"
        label="Current password"
        autocomplete="current-password"
        :error-messages="errors.current_password"
      />

      <PasswordInput
        id="password"
        name="password"
        label="New password"
        autocomplete="new-password"
        :passwordrules="passwordRules"
        :error-messages="errors.password"
      />

      <PasswordInput
        id="password_confirmation"
        name="password_confirmation"
        label="Confirm password"
        autocomplete="new-password"
        :passwordrules="passwordRules"
        :error-messages="errors.password_confirmation"
      />

      <VBtn
        type="submit"
        color="primary"
        class="text-primary-foreground"
        :loading="processing"
        data-test="update-password-button"
        text="Save"
      />
    </Form>
  </div>

  <ManageTwoFactor
    :canManageTwoFactor="canManageTwoFactor"
    :requiresConfirmation="requiresConfirmation"
    :twoFactorEnabled="twoFactorEnabled"
  />

  <ManagePasskeys :canManagePasskeys="canManagePasskeys" :passkeys="passkeys" />
</template>
