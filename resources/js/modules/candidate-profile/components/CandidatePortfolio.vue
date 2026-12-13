<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import UiButton from '@/components/ui/UiButton.vue';
import { safeWebUrl } from '@/components/forms/safeWebUrl';

defineProps({ items: Array });
const language = useLanguageStore();
const { text: t } = language;
</script>

<template>
    <UiCard variant="surface" class="ui-section-flow p-5">
      <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.ui.portfolio') }}</UiHeading>
      <ul class="grid gap-4" :class="{ 'sm:grid-cols-2': items.length > 1 }">
        <li v-for="item in items" :key="item.id" class="min-w-0 space-y-2 rounded-lg border border-subtle p-4 text-sm">
          <UiHeading as="h3" class="font-semibold text-strong">{{ item.details.title }}</UiHeading>
          <p v-if="item.details.completed_at" class="text-muted">{{ item.details.completed_at }}</p>
          <RichTextContent v-if="item.details.description_document || item.details.description"
            :value="item.details.description_document ?? item.details.description" class="text-secondary" />
          <ul class="space-y-2">
            <li v-if="safeWebUrl(item.details.project_url)"><UiButton :href="item.details.project_url" icon="website" variant="ghost" size="sm" target="_blank" rel="noopener noreferrer">{{ t('candidate.ui.project-website') }}</UiButton></li>
            <li v-if="safeWebUrl(item.details.repository_url)"><UiButton :href="item.details.repository_url" icon="external" variant="ghost" size="sm" target="_blank" rel="noopener noreferrer">{{ t('candidate.ui.repository') }}</UiButton></li>
            <li v-for="asset in item.assets" :key="asset.id"><UiLink :href="asset.url" purpose="reference" target="_blank" rel="noopener noreferrer" class="break-words">{{ asset.name }}</UiLink></li>
          </ul>
        </li>
      </ul>
    </UiCard>
</template>
