<script setup lang="ts">
import { ref } from 'vue';

import { router, usePage } from '@inertiajs/vue3';

import { destroy } from '@/wayfinder/routes/impersonation';

const page = usePage();
const processing = ref(false);

function stopImpersonating() {
  router.flushAll();
  router.delete(destroy.url(), {
    onStart: () => {
      processing.value = true;
    },
    onFinish: () => {
      processing.value = false;
    },
  });
}
</script>

<template>
  <VAlert
    v-if="page.props.auth.impersonating && page.props.auth.user"
    color="warning"
    variant="tonal"
    icon="mdi-account-switch-outline"
    class="m-4"
    role="status"
  >
    <div class="flex flex-wrap items-center justify-between gap-3">
      <span>You are impersonating {{ page.props.auth.user.name || page.props.auth.user.email }}.</span>

      <VBtn color="primary" variant="flat" :loading="processing" @click="stopImpersonating">Return to admin</VBtn>
    </div>
  </VAlert>
</template>
