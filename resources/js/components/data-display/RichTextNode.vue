<script setup>
import { computed } from 'vue';
import { safeRichTextUrl } from '@/components/forms/richTextContent';
import UiLink from '@/components/ui/UiLink.vue';

const props = defineProps({ node: { type: Object, required: true }, markIndex: { type: Number, default: 0 } });
const nodeTags = { doc: 'div', paragraph: 'p', blockquote: 'blockquote', bulletList: 'ul', orderedList: 'ol', listItem: 'li' };
const mark = computed(() => props.node.marks?.[props.markIndex]);
const href = computed(() => mark.value?.type === 'link' ? safeRichTextUrl(mark.value.attrs?.href) : null);
const markTag = computed(() => {
    if (mark.value?.type === 'bold') return 'strong';
    if (mark.value?.type === 'italic') return 'em';
    return 'span';
});
const tag = computed(() => props.node.type === 'heading' ? (props.node.attrs?.level === 3 ? 'h3' : 'h2') : nodeTags[props.node.type]);
</script>

<template>
  <template v-if="node.type === 'text'">
    <UiLink v-if="href" :href="href" purpose="text" external>
      <RichTextNode :node="node" :mark-index="markIndex + 1" />
    </UiLink>
    <component v-else-if="mark" :is="markTag">
      <RichTextNode :node="node" :mark-index="markIndex + 1" />
    </component>
    <template v-else>{{ node.text }}</template>
  </template>
  <br v-else-if="node.type === 'hardBreak'">
  <component v-else-if="tag" :is="tag" :start="tag === 'ol' ? node.attrs?.start : undefined">
    <RichTextNode v-for="(child, index) in node.content ?? []" :key="index" :node="child" />
  </component>
</template>
