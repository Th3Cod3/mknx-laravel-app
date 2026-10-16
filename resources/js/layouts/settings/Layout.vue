<script setup lang="ts">
import Heading from '@/components/general/Heading.vue';
</script>

<template>
  <div class="px-4 py-6">
    <Heading title="Settings" description="Manage your profile and account settings" />

    <section class="max-w-xl space-y-12">
      <slot />
    </section>
  </div>
</template>
