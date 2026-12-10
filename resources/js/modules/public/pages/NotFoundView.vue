<script setup>
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';

const { text: t } = useLanguageStore();
</script>

<template>
  <div class="max-w-3xl mx-auto py-24 px-4 text-center">
    <p class="text-base font-semibold text-primary">404</p>
    <h1 class="mt-4 text-page-title font-bold tracking-tight text-strong">{{ t('errors.notFound.title') }}</h1>
    <p class="mt-6 text-base leading-7 text-secondary">{{ t('errors.notFound.description') }}</p>
    <div class="mt-10 flex items-center justify-center gap-x-6">
      <router-link to="/" class="rounded-md bg-primary px-3.5 py-2.5 text-sm font-semibold text-on-primary shadow-sm hover:bg-action-hover">{{ t('errors.notFound.home') }}</router-link>
      <router-link to="/jobs" class="text-sm font-semibold text-strong">{{ t('navigation.browseJobs') }} <UiIcon name="forward" /></router-link>
    </div>
  </div>
</template>
