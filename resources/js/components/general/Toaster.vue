<script setup lang="ts">
import { Toaster as Sonner } from 'vue-sonner';
import type { ToasterProps } from 'vue-sonner';
import 'vue-sonner/style.css';

const props = defineProps<ToasterProps>();
</script>

<template>
  <Sonner
    :class="['toaster group', props.class]"
    :style="{
      '--normal-bg': 'rgb(var(--v-theme-surface))',
      '--normal-text': 'rgb(var(--v-theme-on-surface))',
      '--normal-border': 'rgb(var(--v-theme-outline))',
    }"
    v-bind="props"
  >
    <template #success-icon>
      <VIcon icon="mdi-check-circle-outline" size="small" color="success" />
    </template>

    <template #info-icon>
      <VIcon icon="mdi-information-outline" size="small" color="info" />
    </template>

    <template #warning-icon>
      <VIcon icon="mdi-alert-outline" size="small" color="warning" />
    </template>

    <template #error-icon>
      <VIcon icon="mdi-close-circle-outline" size="small" color="error" />
    </template>

    <template #loading-icon>
      <VProgressCircular indeterminate size="16" width="2" color="primary" />
    </template>

    <template #close-icon>
      <VIcon icon="mdi-close" size="small" />
    </template>
  </Sonner>
</template>
