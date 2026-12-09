<script setup>
import { computed } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { copy } from '../copy';

// The stand-in for every employer page that has no real view yet. A route points at it with
// `props: { page: '<key of copy.pages>' }`; replacing a page means writing the real view and
// changing the route's `component` (and dropping `props`).
const props = defineProps({ page: { type: String, required: true } });

const text = computed(() => copy.pages[props.page] ?? { title: copy.placeholder.unknownTitle, description: '' });
</script>

<template>
  <section data-test="placeholder" :data-page="page">
    <PageHeader :title="text.title" :description="text.description" />
    <StateBlock state="empty" :title="copy.placeholder.title" :message="copy.placeholder.message" />
  </section>
</template>
