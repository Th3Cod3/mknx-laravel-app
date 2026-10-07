<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { VBtn } from 'vuetify/components';

import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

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
        id="name"
        name="name"
        label="Name"
        :model-value="user.name"
        autocomplete="name"
        placeholder="Full name"
        variant="outlined"
        required
        :error-messages="errors.name"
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
        >Save</VBtn
      >
    </Form>
  </div>

  <DeleteUser />
</template>
