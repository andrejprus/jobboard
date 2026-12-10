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
