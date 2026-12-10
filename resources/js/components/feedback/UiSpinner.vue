<script setup>
import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
const { text: t } = useLanguageStore();
const props = defineProps({ size: { type: String, default: 'md' }, label: String });
const announcement = computed(() => props.label ?? t('components.loading'));
</script>

<template>
  <span class="ui-spinner" :data-size="size" :role="announcement ? 'status' : undefined" :aria-label="announcement || undefined" :aria-hidden="announcement ? undefined : true" />
</template>
