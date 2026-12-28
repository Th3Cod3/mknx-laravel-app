<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';

import ManagePasskeys from '@/components/auth/ManagePasskeys.vue';
import type { Props as ManagePasskeysProps } from '@/components/auth/ManagePasskeys.vue';
import ManageTwoFactor from '@/components/auth/ManageTwoFactor.vue';
import type { Props as ManageTwoFactorProps } from '@/components/auth/ManageTwoFactor.vue';
import PasswordInput from '@/components/forms/auth/PasswordInput.vue';

import SecurityController from '@/wayfinder/App/Http/Controllers/Settings/SecurityController';
import { edit } from '@/wayfinder/routes/security';

type Props = {
  passwordRules: string;
  passkeys: { data: NonNullable<ManagePasskeysProps['passkeys']> };
} & Omit<ManagePasskeysProps, 'passkeys'> &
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

  <div class="grid gap-6">
    <header>
      <h1 class="text-2xl font-semibold">Security settings</h1>

      <p class="mt-1 text-muted-foreground">Manage how you sign in and protect your account.</p>
    </header>

    <VCard variant="flat" tag="section" aria-labelledby="update-password-heading">
      <VCardItem prepend-icon="mdi-lock-outline">
        <VCardTitle id="update-password-heading" tag="h2" class="text-wrap">Update password</VCardTitle>

        <VCardSubtitle class="text-wrap">Use a long, random password to keep your account secure.</VCardSubtitle>
      </VCardItem>

      <VCardText>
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
            text="Save password"
          />
        </Form>
      </VCardText>
    </VCard>

    <ManageTwoFactor
      :canManageTwoFactor="canManageTwoFactor"
      :requiresConfirmation="requiresConfirmation"
      :twoFactorEnabled="twoFactorEnabled"
    />

    <ManagePasskeys :canManagePasskeys="canManagePasskeys" :passkeys="passkeys.data" />
  </div>
</template>
