<script setup lang="ts">
import { useLanguageStore } from '@/stores/language';

defineProps<{ text?: string | null; locale: string; inlineEmpty?: boolean }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <p v-if="text" :lang="locale" dir="auto" class="line-clamp-3 whitespace-pre-wrap wrap-anywhere">{{ text }}</p>
  <span v-else-if="inlineEmpty" class="text-sm text-secondary">{{ t('admin.translations.noValue') }}</span>
  <p v-else class="text-sm text-secondary">{{ t('admin.translations.noValue') }}</p>
</template>
