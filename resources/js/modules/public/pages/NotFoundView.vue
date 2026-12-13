<script setup>
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed } from 'vue';
import { useRoute } from 'vue-router';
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
  <UiRegion class="py-8">
    <UiCard as="section" class="space-y-4" aria-labelledby="not-found-title">
      <UiText inherit v-if="!forbidden" class="font-semibold text-primary">404</UiText>
      <UiHeading as="h1" id="not-found-title">{{ forbidden ? '403' : t('errors.notFound.title') }}</UiHeading>
      <UiText inherit class="text-secondary">{{ forbidden ? t('errors.workspaceUnavailable') : t('errors.notFound.description') }}</UiText>
      <UiRegion class="flex flex-wrap gap-3">
        <UiButton icon="jobs" :to="{ name: 'jobs' }">{{ t('navigation.browseJobs') }}</UiButton>
        <UiButton icon="help" :to="{ name: 'help' }" variant="secondary">{{ t('navigation.footer.helpCenter') }}</UiButton>
      </UiRegion>
    </UiCard>
  </UiRegion>
</template>
