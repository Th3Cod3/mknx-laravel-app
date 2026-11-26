<script setup lang="ts">
import { computed } from 'vue';

import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import DeleteUser from '@/components/auth/DeleteUser.vue';
import Heading from '@/components/general/Heading.vue';

import ProfileController from '@/wayfinder/App/Http/Controllers/Settings/ProfileController';
import { edit } from '@/wayfinder/routes/profile';
import { send } from '@/wayfinder/routes/verification';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Profile settings', href: edit() }],
  },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
  <Head title="Profile settings" />

  <h1 class="sr-only">Profile settings</h1>

  <div class="space-y-6">
    <Heading variant="small" title="Profile" description="Update your name and email address" />

    <Form v-bind="ProfileController.update.form()" v-slot="{ errors, processing }">
      <VTextField
        id="first_name"
        name="first_name"
        label="First name"
        :model-value="user.person?.first_name ?? ''"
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
        :model-value="user.person?.last_name ?? ''"
        autocomplete="family-name"
        variant="outlined"
        required
        :error-messages="errors.last_name"
      />

      <VTextField
        id="email"
        name="email"
        label="Email address"
        type="email"
        :model-value="user.email"
        autocomplete="username"
        placeholder="Email address"
        variant="outlined"
        required
        :error-messages="errors.email"
      />

      <div v-if="page.props.mustVerifyEmail && !user.email_verified_at" class="mb-4 text-sm text-muted-foreground">
        Your email address is unverified.
        <Link :as="VBtn" :href="send()" method="post" variant="text" color="primary" size="small">
          Re-send verification email
        </Link>

        <VAlert
          v-if="page.props.status === 'verification-link-sent'"
          type="success"
          variant="tonal"
          role="status"
          class="mt-2"
        >
          A new verification link has been sent to your email address.
        </VAlert>
      </div>

      <VBtn
        type="submit"
        color="primary"
        class="text-primary-foreground"
        :loading="processing"
        data-test="update-profile-button"
        text="Save"
      />
    </Form>
  </div>

  <DeleteUser />
</template>
