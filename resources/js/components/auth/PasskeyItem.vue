<script setup lang="ts">
import { ref } from 'vue';

import type { Passkey } from '@/types/auth';

const emit = defineEmits<{
  remove: [id: number, onError: () => void];
}>();

const { passkey } = defineProps<{
  passkey: Passkey;
}>();

const dialog = ref(false);
const isDeleting = ref(false);

function handleDelete() {
  isDeleting.value = true;
  emit('remove', passkey.id, () => {
    isDeleting.value = false;
  });
}
</script>

<template>
  <VListItem prepend-icon="mdi-key-outline">
    <VListItemTitle>{{ passkey.name }}</VListItemTitle>

    <VListItemSubtitle>
      Added {{ passkey.created_at_diff }}
      <template v-if="passkey.last_used_at_diff"> · Last used {{ passkey.last_used_at_diff }}</template>
    </VListItemSubtitle>

    <template #append>
      <VChip v-if="passkey.authenticator" size="small" class="mr-2">{{ passkey.authenticator }}</VChip>

      <VDialog v-model="dialog" max-width="440">
        <template #activator="{ props: activatorProps }">
          <VBtn
            v-bind="activatorProps"
            icon="mdi-delete-outline"
            variant="text"
            color="error"
            aria-label="Remove passkey"
          />
        </template>

        <VCard title="Remove passkey">
          <VCardText>
            Are you sure you want to remove the "{{ passkey.name }}" passkey? You will no longer be able to use it to
            sign in.
          </VCardText>

          <VCardActions>
            <VSpacer />

            <VBtn variant="text" @click="dialog = false">Cancel</VBtn>

            <VBtn color="error" :loading="isDeleting" @click="handleDelete">Remove passkey</VBtn>
          </VCardActions>
        </VCard>
      </VDialog>
    </template>
  </VListItem>
</template>
