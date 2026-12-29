<script setup lang="ts">
defineProps<{
  narrow?: boolean;
}>();
</script>

<template>
  <VContainer
    fluid
    class="grid w-full grid-cols-1 gap-6 px-4 py-6 sm:px-6 sm:py-8"
    :class="narrow ? 'max-w-3xl' : 'max-w-6xl'"
  >
    <slot />
  </VContainer>
</template>
