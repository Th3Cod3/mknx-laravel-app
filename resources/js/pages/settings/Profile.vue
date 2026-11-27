<script setup lang="ts">
import { computed } from 'vue';

import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import DeleteUser from '@/components/auth/DeleteUser.vue';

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

  <div class="grid gap-6">
    <header>
      <h1 class="text-2xl font-semibold">Profile settings</h1>

      <p class="mt-1 text-muted-foreground">Manage your profile and account details.</p>
    </header>

    <VCard variant="flat" tag="section" aria-labelledby="profile-details-heading">
      <VCardItem prepend-icon="mdi-account-outline">
        <VCardTitle id="profile-details-heading" tag="h2" class="text-wrap">Profile details</VCardTitle>

        <VCardSubtitle class="text-wrap">Update your name and email address.</VCardSubtitle>
      </VCardItem>

      <VCardText>
        <Form v-bind="ProfileController.update.form()" v-slot="{ errors, processing }">
          <div class="grid sm:grid-cols-2 sm:gap-x-3">
            <VTextField
              id="first_name"
              name="first_name"
              label="First name"
              :model-value="user?.person?.first_name ?? ''"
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
              :model-value="user?.person?.last_name ?? ''"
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
            :model-value="user?.email ?? ''"
            autocomplete="username"
            placeholder="Email address"
            variant="outlined"
            required
            :error-messages="errors.email"
          />

          <div
            v-if="page.props.mustVerifyEmail && user && !user.email_verified_at"
            class="mb-4 text-sm text-muted-foreground"
          >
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
            text="Save profile"
          />
        </Form>
      </VCardText>
    </VCard>

    <DeleteUser />
  </div>
</template>
