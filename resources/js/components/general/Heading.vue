<script setup lang="ts">
defineProps<{
  title: string;
  description?: string;
}>();
</script>

<template>
  <header class="flex flex-col gap-4 sm:flex-row sm:flex-wrap sm:items-start">
    <div class="grid min-w-0 flex-1 grid-cols-1 gap-1 sm:basis-64">
      <h1 class="m-0 text-2xl font-semibold tracking-tight wrap-break-word sm:text-3xl">{{ title }}</h1>

      <p v-if="description" class="m-0 text-sm leading-relaxed wrap-break-word text-muted-foreground sm:text-base">
        {{ description }}
      </p>
    </div>

    <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
      <slot name="actions" />
    </div>
  </header>
</template>
