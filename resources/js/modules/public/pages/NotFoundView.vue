<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import UiContainer from '@/components/ui/UiContainer.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import { initialForbiddenPath } from '@/router';

const route = useRoute();
const forbidden = computed(() => route.path === initialForbiddenPath);
const { text: t } = useLanguageStore();
</script>

<template>
  <UiContainer size="sm" class="py-8">
    <UiCard as="section" class="space-y-4" aria-labelledby="not-found-title">
      <p v-if="!forbidden" class="font-semibold text-primary">404</p>
      <UiHeading as="h1" id="not-found-title">{{ forbidden ? '403' : t('errors.notFound.title') }}</UiHeading>
      <p class="text-secondary">{{ forbidden ? t('errors.workspaceUnavailable') : t('errors.notFound.description') }}</p>
      <div class="flex flex-wrap gap-3">
        <UiButton to="/jobs">{{ t('navigation.browseJobs') }}</UiButton>
        <UiButton :to="{ name: 'help' }" variant="secondary">{{ t('navigation.footer.helpCenter') }}</UiButton>
      </div>
    </UiCard>
  </UiContainer>
</template>
