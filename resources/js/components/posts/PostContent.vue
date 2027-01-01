<script setup lang="ts">
defineProps<{
  html: string;
}>();
</script>

<template>
  <div class="post-content min-w-0 text-base leading-relaxed wrap-anywhere" v-html="html" />
</template>

<style scoped>
.post-content > :deep(:first-child) {
  margin-top: 0;
}

.post-content > :deep(:last-child) {
  margin-bottom: 0;
}

.post-content :deep(p),
.post-content :deep(ul),
.post-content :deep(ol),
.post-content :deep(blockquote),
.post-content :deep(pre) {
  margin-block: 0.75rem;
}

.post-content :deep(ul),
.post-content :deep(ol) {
  padding-inline-start: 1.5rem;
}

.post-content :deep(ul) {
  list-style: disc;
}

.post-content :deep(ol) {
  list-style: decimal;
}

.post-content :deep(h1),
.post-content :deep(h2),
.post-content :deep(h3),
.post-content :deep(h4) {
  margin-block: 1rem 0.5rem;
  line-height: 1.3;
  font-weight: 700;
}

.post-content :deep(h1) {
  font-size: 1.5rem;
}

.post-content :deep(h2) {
  font-size: 1.25rem;
}

.post-content :deep(h3) {
  font-size: 1.125rem;
}

.post-content :deep(a) {
  text-decoration: underline;
}

.post-content :deep(pre) {
  overflow: auto;
}

.post-content :deep(img) {
  max-width: 100%;
  height: auto;
}

.post-content :deep(.post-plain-body) {
  white-space: pre-wrap;
}
</style>
