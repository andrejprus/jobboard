<script setup>
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';

defineProps({ httpError: { type: Object, default: null } });
const { text: t } = useLanguageStore();
</script>

<template>
  <div class="py-20 text-center">
    <template v-if="httpError">
      <h1 class="text-page-title tracking-tight text-strong">{{ httpError.status }}</h1>
      <p :lang="httpError.locale" class="mt-6 text-base leading-7 text-secondary">{{ httpError.message }}</p>
    </template>
    <template v-else>
      <p class="text-base font-semibold text-primary">404</p>
      <h1 class="mt-4 text-page-title tracking-tight text-strong">{{ t('errors.notFound.title') }}</h1>
      <p class="mt-6 text-base leading-7 text-secondary">{{ t('errors.notFound.description') }}</p>
    </template>
    <div class="mt-10 flex flex-wrap items-center justify-center gap-4">
      <UiButton to="/">{{ t('errors.notFound.home') }}</UiButton>
      <UiButton to="/jobs" variant="ghost">
        {{ t('navigation.browseJobs') }}
        <template #trailing><UiIcon name="forward" size="button" /></template>
      </UiButton>
    </div>
  </div>
</template>
