<script setup>
import { RouterLink, RouterView } from 'vue-router';
import { publicLinks } from '@/modules/public/nav';
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import SkipLink from '@/components/navigation/SkipLink.vue';
import { useLanguageStore } from '@/stores/language';

const { text: t } = useLanguageStore();
</script>

<template>
  <div class="auth-shell min-h-screen bg-canvas text-strong">
    <SkipLink />
    <header class="border-b border-subtle bg-surface">
      <UiContainer size="page" class="flex min-h-16 flex-wrap items-center justify-between gap-3 py-2">
        <RouterLink :to="publicLinks.home.to" class="workspace-action inline-flex items-center gap-2 font-semibold">
          <UiIcon name="jobs" size="navigation" class="text-primary" />
          {{ t('common.brand.name') }}
        </RouterLink>
        <div class="flex items-center gap-4">
          <LanguageSelect />
          <RouterLink :to="publicLinks.jobs.to" class="workspace-action inline-flex items-center gap-2 text-caption text-info">
            <UiIcon name="back" /> {{ t('navigation.browseJobs') }}
          </RouterLink>
        </div>
      </UiContainer>
    </header>
    <UiContainer as="main" id="main" tabindex="-1" size="page" class="py-8">
      <RouterView />
    </UiContainer>
  </div>
</template>
