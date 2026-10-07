<script setup lang="ts">
import type { UrlMethodPair } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/vue3';
import { usePasskeyVerify } from '@laravel/passkeys/vue';

type Props = {
  routes?: {
    options: UrlMethodPair;
    submit: UrlMethodPair;
  };
  label?: string;
  loadingLabel?: string;
  separator?: string;
};

const props = defineProps<Props>();
const page = usePage();

const { verify, isLoading, error, isSupported } = usePasskeyVerify({
  ...(props.routes
    ? {
        routes: {
          options: props.routes.options.url,
          submit: props.routes.submit.url,
        },
      }
    : {}),
  onSuccess: (response) => {
    router.visit(response.redirect ?? '/dashboard');
  },
});
</script>

<template>
  <div v-if="page.props.features.passkeys && isSupported">
    <VBtn
      type="button"
      variant="outlined"
      block
      :disabled="isLoading"
      @click="verify"
    >
      <VProgressCircular
        v-if="isLoading"
        indeterminate
        :size="16"
        :width="2"
        class="mr-2"
      />
      <VIcon v-else icon="mdi-key-variant" start />
      {{
        isLoading
          ? (props.loadingLabel ?? 'Authenticating...')
          : (props.label ?? 'Sign in with a passkey')
      }}
    </VBtn>

    <VAlert v-if="error" type="error" variant="tonal" role="alert" class="mt-2">
      {{ error }}
    </VAlert>

    <div class="my-6 flex items-center gap-3">
      <VDivider aria-hidden="true" />
      <span class="text-muted-foreground shrink-0 text-xs uppercase">
        {{ props.separator ?? 'Or continue with email' }}
      </span>
      <VDivider aria-hidden="true" />
    </div>
  </div>
</template>
