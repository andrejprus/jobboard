<script setup>
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';

const { text: t } = useLanguageStore();
</script>

<template>
  <div class="max-w-3xl mx-auto py-20 px-4 text-center">
    <p class="text-base font-semibold text-primary">404</p>
    <h1 class="mt-4 text-page-title tracking-tight text-strong">{{ t('errors.notFound.title') }}</h1>
    <p class="mt-6 text-base leading-7 text-secondary">{{ t('errors.notFound.description') }}</p>
    <div class="mt-10 flex flex-wrap items-center justify-center gap-4">
      <UiButton to="/">{{ t('errors.notFound.home') }}</UiButton>
      <UiButton to="/jobs" variant="ghost">
        {{ t('navigation.browseJobs') }}
        <template #trailing><UiIcon name="forward" size="button" /></template>
      </UiButton>
    </div>
  </div>
</template>
