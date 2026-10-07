<script setup lang="ts">
import { usePasskeyRegister } from '@laravel/passkeys/vue';
import { ref } from 'vue';

const emit = defineEmits<{
  success: [];
}>();

const getDefaultPasskeyName = () => {
  const ua = navigator.userAgent;

  const browser = [
    { pattern: /Edg|Edge/, name: 'Edge' },
    { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
    { pattern: /Firefox|FxiOS/, name: 'Firefox' },
    { pattern: /Chrome|CriOS/, name: 'Chrome' },
    { pattern: /Safari/, name: 'Safari' },
  ].find(({ pattern }) => pattern.test(ua))?.name;

  const os = [
    { pattern: /iPhone/, name: 'iPhone' },
    { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
    { pattern: /Android/, name: 'Android' },
    { pattern: /Mac/, name: 'Mac' },
    { pattern: /Windows/, name: 'Windows' },
  ].find(({ pattern }) => pattern.test(ua))?.name;

  return [browser, os].filter(Boolean).join(' on ') || '';
};

const name = ref(getDefaultPasskeyName());
const showForm = ref(false);

const { register, isLoading, error, isSupported } = usePasskeyRegister({
  onSuccess: () => {
    name.value = '';
    showForm.value = false;
    emit('success');
  },
});

const handleSubmit = async (event: Event) => {
  event.preventDefault();

  if (!name.value.trim()) {
    return;
  }

  await register(name.value);
};

const handleCancel = () => {
  showForm.value = false;
  name.value = '';
};
</script>

<template>
  <VAlert v-if="!isSupported" type="info" variant="tonal">Passkeys are not supported in this browser.</VAlert>

  <VBtn v-else-if="!showForm" variant="outlined" @click="showForm = true"> Add passkey </VBtn>

  <form v-else @submit="handleSubmit" class="border-border rounded-lg border p-4">
    <VTextField
      id="passkey-name"
      v-model="name"
      label="Passkey name"
      placeholder="e.g., MacBook Pro, iPhone"
      hint="A name helps you identify this passkey later."
      persistent-hint
      variant="outlined"
      autofocus
    />

    <VAlert v-if="error" type="error" variant="tonal" class="mb-4">{{ error }}</VAlert>

    <div class="flex gap-2">
      <VBtn type="submit" color="primary" :loading="isLoading" :disabled="!name.trim()"> Register passkey </VBtn>
      <VBtn type="button" variant="text" @click="handleCancel"> Cancel </VBtn>
    </div>
  </form>
</template>
