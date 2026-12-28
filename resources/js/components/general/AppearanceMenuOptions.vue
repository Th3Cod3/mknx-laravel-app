<script setup lang="ts">
import { appearanceOptions, useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();
</script>

<template>
  <VListItem
    v-for="{ value, label, icon } in appearanceOptions"
    :key="value"
    :title="label"
    :prepend-icon="icon"
    :append-icon="appearance === value ? 'mdi-check' : undefined"
    :active="appearance === value"
    role="menuitemradio"
    :aria-checked="appearance === value"
    @click="updateAppearance(value)"
  />
</template>
