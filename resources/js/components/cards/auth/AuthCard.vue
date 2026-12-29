<script setup lang="ts">
import Heading from '@/components/general/Heading.vue';

defineProps<{
  title: string;
  description?: string;
}>();
</script>

<template>
  <VCard rounded="xl">
    <VCardItem>
      <Heading :title="title" :description="description" class="text-center" />
    </VCardItem>

    <VCardText>
      <slot />
    </VCardText>
  </VCard>
</template>
