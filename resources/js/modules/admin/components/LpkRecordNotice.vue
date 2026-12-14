<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const { text: t } = useLanguageStore();
</script>

<template>
  <p class="flex items-center gap-2 text-secondary ui-editor-wide">
    <UiIcon name="password" class="shrink-0" />{{ t('admin.references.lpkImmutable') }}
  </p>
</template>
