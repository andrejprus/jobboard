<script setup>
import { computed } from 'vue';

const props = defineProps({ node: { type: Object, required: true }, markIndex: { type: Number, default: 0 } });
const nodeTags = { doc: 'div', paragraph: 'p', blockquote: 'blockquote', bulletList: 'ul', orderedList: 'ol', listItem: 'li' };
const mark = computed(() => props.node.marks?.[props.markIndex]);
const markTag = computed(() => {
    if (mark.value?.type === 'bold') return 'strong';
    if (mark.value?.type === 'italic') return 'em';
    if (mark.value?.type === 'link' && /^https?:\/\//i.test(mark.value.attrs?.href ?? '')) return 'a';
    return 'span';
});
const tag = computed(() => props.node.type === 'heading' ? (props.node.attrs?.level === 3 ? 'h3' : 'h2') : nodeTags[props.node.type]);
</script>

<template>
  <template v-if="node.type === 'text'">
    <component v-if="mark" :is="markTag" :href="markTag === 'a' ? mark.attrs.href : undefined">
      <JobDescriptionNode :node="node" :mark-index="markIndex + 1" />
    </component>
    <template v-else>{{ node.text }}</template>
  </template>
  <br v-else-if="node.type === 'hardBreak'">
  <component v-else-if="tag" :is="tag" :start="tag === 'ol' ? node.attrs?.start : undefined">
    <JobDescriptionNode v-for="(child, index) in node.content ?? []" :key="index" :node="child" />
  </component>
</template>
