<script setup>
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiErrorState from '@/components/feedback/UiErrorState.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';

defineProps({
    loading: { type: Boolean, default: false },
    error: { type: String, default: '' },
    errorState: { type: String, default: 'error' },
    layout: { type: String, default: 'list' },
    refreshing: Boolean,
    stale: Boolean,
    partial: Boolean,
});
defineEmits(['retry']);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <UiLoadingState v-if="loading && !refreshing" :layout="layout" />
  <UiErrorState v-else-if="error && (!stale || ['forbidden', 'not-found'].includes(errorState))" :state="errorState" :message="error" @retry="$emit('retry')" />
  <template v-else>
    <p v-if="refreshing" role="status" class="mb-3 text-sm text-secondary">{{ uiText('components.loading') }}</p>
    <StateBlock v-else-if="stale || partial" class="mb-3" :state="stale ? 'stale' : 'partial'"
      :message="error" :action-label="uiText('jobs.search.retry')" @action="$emit('retry')" />
    <slot />
  </template>
</template>
