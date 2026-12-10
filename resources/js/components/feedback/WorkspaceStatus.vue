<script setup>
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';

defineProps({
    loading: { type: Boolean, default: false },
    error: { type: String, default: '' },
});
defineEmits(['retry']);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <StateBlock v-if="loading" state="loading" />
  <StateBlock v-else-if="error" state="error" :message="error" :action-label="uiText('jobs.search.retry')" @action="$emit('retry')" />
  <slot v-else />
</template>
