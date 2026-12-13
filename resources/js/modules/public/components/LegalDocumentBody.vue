<script setup lang="ts">
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import { useLanguageStore } from '@/stores/language';
import type { loadLegalDocument, PublicPolicy } from '@/modules/public/api';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';

type Document = Awaited<ReturnType<typeof loadLegalDocument>>['data']['data'];
defineProps<{ entry: Document | null; slug: PublicPolicy; loading: boolean; unpublished: boolean }>();
defineEmits<{ retry: [] }>();

const { text: t } = useLanguageStore();
const fallbacks = { privacy: 'privacyText', terms: 'termsText', cookies: 'cookiesDescription', accessibility: 'accessibilityDescription' } as const;
</script>

<template>
  <RichTextContent v-if="entry" :value="entry.body_document ?? entry.body" :lang="entry.locale" class="wrap-anywhere" />
  <UiLoadingState v-else-if="loading" :label="t('common.ui.loading')">
    <template #skeleton>
      <div class="space-y-3">
        <UiSkeleton width="45%" shape="heading" />
        <UiSkeleton v-for="line in 4" :key="line" :width="line === 4 ? '70%' : '100%'" />
      </div>
    </template>
  </UiLoadingState>
  <div v-else-if="unpublished" class="space-y-4 wrap-anywhere">
    <UiAlert v-if="slug === 'privacy' || slug === 'terms'" variant="info" :message="t('public.support.editorialNotice')" />
    <p>{{ t(`public.support.${fallbacks[slug]}`) }}</p>
  </div>
  <div v-else class="space-y-3">
    <p role="status" class="text-secondary">{{ t('components.errorTitle') }}</p>
    <div class="flex flex-wrap gap-3">
      <UiButton icon="refresh" variant="secondary" @click="$emit('retry')">{{ t('jobs.search.retry') }}</UiButton>
    </div>
  </div>
</template>
