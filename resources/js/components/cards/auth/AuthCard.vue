<script setup lang="ts">
defineProps<{
  title: string;
  description?: string;
}>();
</script>

<template>
  <VCard rounded="xl">
    <VCardItem class="text-center">
      <VCardTitle tag="h1" class="ma-0">{{ title }}</VCardTitle>

      <VCardSubtitle v-if="description">{{ description }}</VCardSubtitle>
    </VCardItem>

    <VCardText>
      <slot />
    </VCardText>
  </VCard>
</template>
