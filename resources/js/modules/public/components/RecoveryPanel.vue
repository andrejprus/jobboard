<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ forbidden: boolean }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <section class="recovery-panel recovery-scene" aria-labelledby="not-found-title">
    <div class="recovery-copy">
      <span class="recovery-code" dir="ltr">{{ forbidden ? '403' : '404' }}</span>
      <UiHeading as="h1" class="recovery-title" id="not-found-title">
        {{ t(forbidden ? 'errors.workspaceUnavailable' : 'errors.notFound.title') }}
      </UiHeading>
      <p v-if="!forbidden" class="recovery-message">{{ t('errors.notFound.description') }}</p>
      <div class="recovery-actions">
        <UiButton icon="jobs" :to="{ name: 'jobs' }">{{ t('navigation.browseJobs') }}</UiButton>
        <UiButton icon="home" :to="{ name: 'home' }" variant="secondary">{{ t('errors.notFound.home') }}</UiButton>
      </div>
      <div class="recovery-links">
        <UiButton unstyled class="recovery-action" icon="help" :to="{ name: 'help' }">{{ t('navigation.footer.helpCenter') }}</UiButton>
      </div>
    </div>
  </section>
</template>
