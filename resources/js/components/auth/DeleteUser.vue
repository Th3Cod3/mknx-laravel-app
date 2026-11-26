<script setup lang="ts">
import { ref, useTemplateRef } from 'vue';

import { Form } from '@inertiajs/vue3';

import PasswordInput from '@/components/forms/auth/PasswordInput.vue';
import Heading from '@/components/general/Heading.vue';

import ProfileController from '@/wayfinder/App/Http/Controllers/Settings/ProfileController';

const dialog = ref(false);
const passwordInput = useTemplateRef('passwordInput');
</script>

<template>
  <div class="space-y-6">
    <Heading variant="small" title="Delete account" description="Delete your account and all of its resources" />

    <VAlert type="warning" variant="tonal" title="Warning" text="Please proceed with caution, this cannot be undone." />

    <VDialog v-model="dialog" max-width="480">
      <template #activator="{ props }">
        <VBtn v-bind="props" color="error" data-test="delete-user-button">Delete account</VBtn>
      </template>

      <Form
        v-bind="ProfileController.destroy.form()"
        :options="{ preserveScroll: true }"
        reset-on-success
        @success="dialog = false"
        @error="passwordInput?.focus()"
        v-slot="{ errors, processing, reset, clearErrors }"
      >
        <VCard title="Are you sure you want to delete your account?">
          <VCardText>
            <p class="mb-4">
              Once your account is deleted, all of its resources and data will also be permanently deleted. Enter your
              password to confirm.
            </p>

            <PasswordInput
              id="password"
              ref="passwordInput"
              name="password"
              label="Password"
              :error-messages="errors.password"
            />
          </VCardText>

          <VCardActions>
            <VSpacer />

            <VBtn
              type="button"
              variant="text"
              @click="
                () => {
                  clearErrors();
                  reset();
                  dialog = false;
                }
              "
            >
              Cancel
            </VBtn>

            <VBtn type="submit" color="error" :loading="processing" data-test="confirm-delete-user-button">
              Delete account
            </VBtn>
          </VCardActions>
        </VCard>
      </Form>
    </VDialog>
  </div>
</template>
