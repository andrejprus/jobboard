<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { useLanguageStore } from '@/stores/language';
import UiButton from '@/components/ui/UiButton.vue';

defineProps({ resumes: Array, heading: String });
const language = useLanguageStore();
const { text: t } = language;
</script>

<template>
    <UiCard variant="surface" class="ui-section-flow p-5">
      <component :is="heading" class="font-semibold text-strong">{{ t('candidate.ui.shared-r-sum-s') }}</component>
      <ul class="space-y-3">
        <li v-for="document in resumes" :key="document.id" class="flex flex-wrap items-center justify-between gap-2 text-sm text-secondary">
          <UiFlagLabel :locale="document.language" :label="t('candidate.ui.value1-version-value2-value3', undefined, { value1: document.title, value2: document.version, value3: document.language })" />
          <UiButton :href="document.download_url" icon="download" variant="secondary" size="sm">{{ t('candidate.ui.download-r-sum') }}</UiButton>
        </li>
      </ul>
    </UiCard>
</template>
