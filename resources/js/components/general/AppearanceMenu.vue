<script setup lang="ts">
import { computed } from 'vue';

import AppearanceMenuOptions from '@/components/general/AppearanceMenuOptions.vue';

import { appearanceOptions, useAppearance } from '@/composables/useAppearance';

defineProps<{
  submenu?: boolean;
}>();

const { appearance } = useAppearance();

const selectedLabel = computed(
  () => appearanceOptions.find(({ value }) => value === appearance.value)?.label ?? 'System'
);
</script>

<template>
  <VMenu :submenu="submenu" :location="submenu ? undefined : 'top end'">
    <template #activator="{ props }">
      <VListItem
        v-if="submenu"
        v-bind="props"
        title="Theme"
        :subtitle="selectedLabel"
        prepend-icon="mdi-palette-outline"
        append-icon="mdi-chevron-right"
        role="button"
        link
      />

      <VBtn v-else v-bind="props" variant="text" append-icon="mdi-chevron-down" class="tracking-normal normal-case">
        Theme: {{ selectedLabel }}
      </VBtn>
    </template>

    <VList role="menu" aria-label="Theme" class="min-w-40">
      <AppearanceMenuOptions />
    </VList>
  </VMenu>
</template>
