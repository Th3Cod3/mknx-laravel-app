<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef } from 'vue';

import type { CheckoutChild } from '@/types/memberships';

const emit = defineEmits<{ editing: [active: boolean] }>();
const selectedChildren = defineModel<CheckoutChild[]>({ required: true });

const { availableChildren, errors } = defineProps<{
  availableChildren: CheckoutChild[];
  errors: Record<string, string>;
  disabled?: boolean;
}>();

const limit = 10;
const draft = ref<CheckoutChild | null>(null);
const editingIndex = ref<number | null>(null);
const firstName = useTemplateRef('firstName');
const addButton = useTemplateRef('addButton');
const childList = useTemplateRef('childList');
const options = computed(() =>
  availableChildren.filter((child) => !selectedChildren.value.some((selected) => selected.id === child.id))
);

function childErrors(index: number) {
  const key = `children.${index}`;
  return Object.entries(errors)
    .filter(([field]) => field === key || field.startsWith(`${key}.`))
    .map(([, message]) => message);
}

function addExistingChild(id: string | null) {
  const child = options.value.find((person) => person.id === id);
  if (child && selectedChildren.value.length < limit) {
    const index = selectedChildren.value.length;
    selectedChildren.value = [
      ...selectedChildren.value,
      {
        id: child.id,
        first_name: child.first_name,
        last_name: child.last_name,
        email: child.email,
      },
    ];
    void focusChild(index);
  }
}

async function editChild(index: number | null) {
  editingIndex.value = index;
  draft.value = index === null ? { first_name: '', last_name: '', email: null } : { ...selectedChildren.value[index] };
  emit('editing', true);
  await nextTick();
  firstName.value?.focus();
}

async function focusChild(index: number | null) {
  await nextTick();
  const row =
    index === null && !addButton.value ? childList.value?.lastElementChild : childList.value?.children[index ?? -1];
  const button = row?.querySelector('button');
  if (button) {
    button.focus();
  } else {
    addButton.value?.$el.focus();
  }
}

function closeEditor() {
  const index = editingIndex.value;
  draft.value = null;
  editingIndex.value = null;
  emit('editing', false);
  void focusChild(index);
}

function saveChild() {
  if (!draft.value) {
    return;
  }
  const child = {
    first_name: draft.value.first_name.trim(),
    last_name: draft.value.last_name.trim(),
    email: draft.value.email?.trim() || null,
  };
  const children = [...selectedChildren.value];
  children[editingIndex.value ?? children.length] = child;
  selectedChildren.value = children;
  closeEditor();
}

function removeChild(index: number) {
  const remaining = selectedChildren.value.filter((_, childIndex) => childIndex !== index);
  selectedChildren.value = remaining;
  void focusChild(Math.min(index, remaining.length - 1));
}
</script>

<template>
  <section aria-label="Children receiving access">
    <VCardItem title="Children receiving access" />

    <VCardText class="grid gap-3">
      <p v-if="!selectedChildren.length && !draft">
        {{
          options.length
            ? 'Select a saved child or add a new child to continue to payment.'
            : 'Add a child to continue to payment.'
        }}
      </p>

      <ul v-if="selectedChildren.length" ref="childList" class="m-0 list-none p-0">
        <li v-for="(child, index) in selectedChildren" :key="child.id ?? index">
          <div class="flex items-center gap-2 py-1">
            <div class="min-w-0 flex-1 wrap-anywhere">
              <strong>{{ child.first_name }} {{ child.last_name }}</strong>

              <div v-if="child.email" class="text-sm">{{ child.email }}</div>
            </div>

            <VBtn
              v-if="!child.id"
              variant="text"
              color="primary"
              :disabled="disabled || !!draft"
              :aria-label="`Edit ${child.first_name} ${child.last_name}`"
              @click="editChild(index)"
            >
              Edit
            </VBtn>

            <VBtn
              icon="mdi-close"
              variant="text"
              :disabled="disabled || !!draft"
              :aria-label="`Remove ${child.first_name} ${child.last_name}`"
              @click="removeChild(index)"
            />
          </div>

          <VAlert v-for="message in childErrors(index)" :key="message" type="error" variant="tonal">
            {{ message }}
          </VAlert>

          <VDivider />
        </li>
      </ul>

      <form v-if="draft" class="grid gap-3" @submit.prevent="saveChild" @keydown.esc.prevent="closeEditor">
        <strong>{{ editingIndex === null ? 'New child' : `Edit child ${editingIndex + 1}` }}</strong>

        <div class="grid gap-3 sm:grid-cols-2">
          <VTextField
            ref="firstName"
            v-model="draft.first_name"
            label="First name"
            autocomplete="off"
            required
            pattern=".*\S.*"
            maxlength="255"
            hide-details="auto"
          />

          <VTextField
            v-model="draft.last_name"
            label="Last name"
            autocomplete="off"
            required
            pattern=".*\S.*"
            maxlength="255"
            hide-details="auto"
          />
        </div>

        <VTextField
          v-model="draft.email"
          label="Email (optional)"
          type="email"
          autocomplete="off"
          maxlength="255"
          hide-details="auto"
        />

        <div class="flex flex-wrap justify-end gap-2">
          <VBtn type="button" variant="text" @click="closeEditor">Cancel</VBtn>

          <VBtn type="submit" variant="flat" color="primary">
            {{ editingIndex === null ? 'Add child' : 'Save changes' }}
          </VBtn>
        </div>
      </form>

      <template v-else-if="selectedChildren.length < limit">
        <VSelect
          v-if="options.length"
          :items="options"
          item-title="name"
          item-value="id"
          label="Select a saved child"
          :model-value="null"
          :disabled="disabled"
          hide-details
          @update:model-value="addExistingChild"
        />

        <VBtn
          ref="addButton"
          :variant="selectedChildren.length ? 'outlined' : 'flat'"
          color="primary"
          prepend-icon="mdi-plus"
          :disabled="disabled"
          @click="editChild(null)"
        >
          {{ selectedChildren.length ? 'Add another child' : 'Add a child' }}
        </VBtn>
      </template>

      <p v-else role="status">You can add up to 10 children per checkout.</p>

      <VAlert v-if="errors.children" type="error" variant="tonal">{{ errors.children }}</VAlert>
    </VCardText>
  </section>
</template>
