<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { VBtn } from 'vuetify/components';

import AuthCard from '@/components/cards/auth/AuthCard.vue';

import { logout } from '@/wayfinder/routes';
import { send } from '@/wayfinder/routes/verification';

defineProps<{
  status?: string;
}>();
</script>

<template>
  <Head title="Email verification" />

  <AuthCard
    title="Email verification"
    description="Please verify your email address by clicking on the link we just emailed to you."
  >
    <VAlert v-if="status === 'verification-link-sent'" type="success" variant="tonal" role="status" class="mb-4">
      A new verification link has been sent to the email address you provided during registration.
    </VAlert>

    <Form v-bind="send.form()" v-slot="{ processing }" class="text-center">
      <VBtn type="submit" color="primary" class="text-primary-foreground" block :loading="processing">
        Resend verification email
      </VBtn>
    </Form>

    <Link :as="VBtn" :href="logout()" method="post" variant="text" color="primary" block class="mt-3">Log out</Link>
  </AuthCard>
</template>
