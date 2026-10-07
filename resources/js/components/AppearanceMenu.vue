<script setup lang="ts">
import { computed } from 'vue';

import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const appearanceOptions = [
  { value: 'light', label: 'Light', icon: 'mdi-weather-sunny' },
  { value: 'dark', label: 'Dark', icon: 'mdi-weather-night' },
  { value: 'system', label: 'System', icon: 'mdi-monitor' },
] as const;

const selectedIcon = computed(
  () =>
    appearanceOptions.find(({ value }) => value === appearance.value)?.icon ??
    'mdi-monitor'
);
</script>

<template>
  <VMenu location="bottom end">
    <template #activator="{ props }">
      <VBtn
        v-bind="props"
        variant="flat"
        icon
        :aria-label="`Theme: ${appearance}. Choose appearance`"
      >
        <VIcon :icon="selectedIcon" />
      </VBtn>
    </template>

    <VList aria-label="Theme" class="min-w-40">
      <VListItem
        v-for="{ value, label, icon } in appearanceOptions"
        :key="value"
        :title="label"
        :active="appearance === value"
        @click="updateAppearance(value)"
      >
        <template #prepend>
          <VIcon :icon="icon" />
        </template>
      </VListItem>
    </VList>
  </VMenu>
</template>
