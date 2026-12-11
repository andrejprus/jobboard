<script setup>
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({
    loading: Boolean,
    empty: Boolean,
    emptyMessage: { type: String, required: true },
    error: { type: String, default: '' },
    errorState: { type: String, default: 'error' },
    page: { type: Number, default: 1 },
    lastPage: { type: Number, default: 1 },
    disabled: Boolean,
});
defineEmits(['retry', 'page']);
const { text: t } = useLanguageStore();
</script>

<template>
  <div class="space-y-3" :aria-busy="loading || undefined">
    <StateBlock v-if="error" :state="errorState" :message="error" :action-label="t('common.retry')" @action="$emit('retry')" />
    <StateBlock v-else-if="loading" state="loading" />
    <StateBlock v-else-if="empty" :message="emptyMessage" />
    <slot v-else />
    <UiPagination v-if="!error" :page="page" :last-page="lastPage" :loading="loading" :disabled="disabled" compact
      @update:page="$emit('page', $event)" />
  </div>
</template>
