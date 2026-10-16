<script setup lang="ts">
import { onMounted, ref, useTemplateRef } from 'vue';

defineOptions({ inheritAttrs: false });

const { autofocus } = defineProps<{
  autofocus?: boolean;
  passwordrules?: string;
}>();

const showPassword = ref(false);
const inputRef = useTemplateRef('inputRef');

function focus() {
  inputRef.value?.$el?.querySelector('input')?.focus();
}

defineExpose({ focus });

onMounted(() => {
  if (autofocus) {
    focus();
  }
});
</script>

<template>
  <VTextField
    ref="inputRef"
    v-bind="$attrs"
    :type="showPassword ? 'text' : 'password'"
    :passwordrules="passwordrules"
    variant="outlined"
  >
    <template #append-inner>
      <VBtn
        type="button"
        variant="text"
        size="small"
        :icon="showPassword ? 'mdi-eye-off' : 'mdi-eye'"
        :aria-label="showPassword ? 'Hide password' : 'Show password'"
        :tabindex="-1"
        @click="showPassword = !showPassword"
      />
    </template>
  </VTextField>
</template>
