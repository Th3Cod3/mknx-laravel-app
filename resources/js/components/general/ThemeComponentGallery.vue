<script setup lang="ts">
const colors = ['primary', 'secondary', 'success', 'info', 'warning', 'error'] as const;
const alertVariants = ['tonal', 'flat', 'outlined', 'text', 'plain', 'elevated'] as const;
const buttonVariants = ['flat', 'elevated', 'tonal', 'outlined', 'text', 'plain'] as const;
const chipVariants = ['tonal', 'flat', 'outlined', 'text', 'elevated'] as const;
const alertIcons = {
  primary: 'mdi-information-outline',
  secondary: 'mdi-information-outline',
  success: 'mdi-check-circle-outline',
  info: 'mdi-information-outline',
  warning: 'mdi-alert-outline',
  error: 'mdi-alert-circle-outline',
};
</script>

<template>
  <div class="grid gap-6">
    <VCard variant="flat">
      <VCardText>
        <h2 class="mb-4 text-xl font-semibold">Theme colors</h2>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <VSheet v-for="color in colors" :key="color" :color="color" rounded class="p-4">
            <span class="font-medium capitalize">{{ color }}</span>
          </VSheet>
        </div>
      </VCardText>
    </VCard>

    <VCard variant="flat">
      <VCardText>
        <h2 class="text-xl font-semibold">Alerts</h2>

        <div v-for="variant in alertVariants" :key="variant" class="mt-6">
          <h3 class="mb-3 font-medium capitalize">{{ variant }}</h3>

          <div class="grid gap-3 lg:grid-cols-2">
            <VAlert
              v-for="color in colors"
              :key="color"
              :color="color"
              :variant="variant"
              :icon="alertIcons[color]"
              :title="color"
            >
              Example message to review text, icon and background contrast.
            </VAlert>
          </div>
        </div>
      </VCardText>
    </VCard>

    <VCard variant="flat">
      <VCardText>
        <h2 class="text-xl font-semibold">Buttons</h2>

        <div v-for="variant in buttonVariants" :key="variant" class="mt-6">
          <h3 class="mb-3 font-medium capitalize">{{ variant }}</h3>

          <div class="flex flex-wrap gap-3">
            <VBtn v-for="color in colors" :key="color" :color="color" :variant="variant">{{ color }}</VBtn>
          </div>
        </div>

        <h3 class="mt-6 mb-3 font-medium">States</h3>

        <div class="flex flex-wrap gap-3">
          <VBtn color="primary" variant="flat" prepend-icon="mdi-check">With icon</VBtn>

          <VBtn color="primary" variant="flat" loading>Loading</VBtn>

          <VBtn color="primary" variant="flat" disabled>Disabled</VBtn>
        </div>
      </VCardText>
    </VCard>

    <VCard variant="flat">
      <VCardText>
        <h2 class="text-xl font-semibold">Chips</h2>

        <div v-for="variant in chipVariants" :key="variant" class="mt-6">
          <h3 class="mb-3 font-medium capitalize">{{ variant }}</h3>

          <div class="flex flex-wrap gap-3">
            <VChip v-for="color in colors" :key="color" :color="color" :variant="variant">{{ color }}</VChip>
          </div>
        </div>

        <h3 class="mt-6 mb-3 font-medium">States</h3>

        <div class="flex flex-wrap gap-3">
          <VChip color="success" prepend-icon="mdi-check" variant="tonal">With icon</VChip>

          <VChip color="primary" variant="tonal" closable>Closable</VChip>

          <VChip color="primary" variant="tonal" disabled>Disabled</VChip>
        </div>
      </VCardText>
    </VCard>
  </div>
</template>
