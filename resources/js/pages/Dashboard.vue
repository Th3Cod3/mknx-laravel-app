<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import { dashboard } from '@/wayfinder/routes';

defineOptions({
  layout: {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
  },
});
</script>

<template>
  <Head title="Dashboard" />

  <VContainer>
    <VCard title="Welcome to MKNX Jiu-Jitsu" subtitle="Your account" variant="outlined">
      <VCardText>Use the Settings menu to manage your profile and security.</VCardText>
    </VCard>
  </VContainer>
</template>
