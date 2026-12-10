<script setup>
import { RouterLink, RouterView } from 'vue-router';
import { publicLinks } from '@/modules/public/nav';
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import SkipLink from '@/components/navigation/SkipLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const { text: t } = useLanguageStore();
</script>

<template>
  <div class="error-shell min-h-screen bg-canvas text-strong">
    <SkipLink />
    <header class="border-b border-subtle bg-surface">
      <div class="mx-auto flex min-h-16 max-w-6xl items-center justify-between gap-3 px-4 sm:px-6">
        <RouterLink :to="publicLinks.home.to" class="workspace-action inline-flex items-center gap-2 font-semibold">
          <UiIcon name="jobs" size="navigation" class="text-primary" />
          {{ t('common.brand.name') }}
        </RouterLink>
        <LanguageSelect />
      </div>
    </header>
    <main id="main" tabindex="-1">
      <RouterView />
    </main>
  </div>
</template>
