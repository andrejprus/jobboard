<script setup>
import { computed } from 'vue';
import { sanitizeRichTextDocument } from '@/components/forms/richTextContent';
import RichTextNode from './RichTextNode.vue';

const props = defineProps({ value: [Object, String] });
const document = computed(() => sanitizeRichTextDocument(props.value));
</script>

<template>
  <div class="rich-text">
    <RichTextNode v-if="document" :node="document" />
    <div v-else-if="typeof value === 'string'" class="whitespace-pre-wrap">{{ value }}</div>
  </div>
</template>

<style scoped>
.rich-text { overflow-wrap: anywhere; }
.rich-text :deep(p) { white-space: pre-wrap; }
.rich-text :deep(:is(p, ul, ol, h2, h3, blockquote) + *) { margin-block-start: 0.75rem; }
.rich-text :deep(ul) { list-style: disc; padding-inline-start: 1.5rem; }
.rich-text :deep(ol) { list-style: decimal; padding-inline-start: 1.5rem; }
.rich-text :deep(h2), .rich-text :deep(h3) { font-weight: 650; color: var(--ui-color-text); }
.rich-text :deep(a) { color: var(--ui-color-info); text-decoration: underline; }
.rich-text :deep(blockquote) { border-inline-start: 2px solid var(--ui-color-border); padding-inline-start: 1rem; }
</style>
