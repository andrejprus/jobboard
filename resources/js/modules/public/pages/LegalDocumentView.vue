<script setup lang="ts">
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import { computed, ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { loadLegalDocument, type PublicPolicy } from '@/modules/public/api';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import { readFailure } from '@/api/errors';

type Document = Awaited<ReturnType<typeof loadLegalDocument>>['data']['data'];
const props = defineProps<{ slug: PublicPolicy; labelKey: string }>();
const language = useLanguageStore();
const { text: t } = language;
const fallbacks = { privacy: 'privacyText', terms: 'termsText', cookies: 'cookiesDescription', accessibility: 'accessibilityDescription' } as const;
const categories = { privacy: 'privacy', terms: 'general', cookies: 'privacy', accessibility: 'accessibility' } as const;
const contact = computed(() => ({ name: 'contact', query: { category: categories[props.slug] } }));
const entry = ref<Document | null>(null);
const loading = ref(true);
const unpublished = ref(false);
const retry = ref(0);

watch([() => props.slug, () => language.current, retry], async ([slug, locale], _, onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    entry.value = null;
    unpublished.value = false;
    loading.value = true;
    try {
        const response = await loadLegalDocument(slug, { params: { locale }, signal: request.signal });
        if (!request.signal.aborted) entry.value = response.data.data;
    } catch (problem) {
        if (!request.signal.aborted) unpublished.value = readFailure(problem).state === 'not-found';
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
}, { immediate: true });
</script>

<template>
  <article class="ui-section-flow py-8 sm:py-12" aria-labelledby="legal-document-title" :aria-busy="loading || undefined">
    <UiHeading as="h1" id="legal-document-title" :lang="entry?.locale">{{ entry?.title ?? t(labelKey) }}</UiHeading>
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
        <UiButton icon="refresh" variant="secondary" @click="retry++">{{ t('jobs.search.retry') }}</UiButton>
      </div>
    </div>
    <slot />
    <UiButton icon="email" :to="contact" variant="secondary" class="justify-self-start">{{ t('navigation.public.contact') }}</UiButton>
  </article>
</template>
