<script setup lang="ts">
import { ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { loadLegalDocument } from '@/modules/public/api';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import UiHeading from '@/components/ui/UiHeading.vue';

type Document = Awaited<ReturnType<typeof loadLegalDocument>>['data']['data'];
const props = defineProps<{ slug: 'privacy' | 'terms'; labelKey: string }>();
const language = useLanguageStore();
const { text: t } = language;
const entry = ref<Document | null>(null);
const loading = ref(true);
const retry = ref(0);

watch([() => props.slug, () => language.current, retry], async ([slug, locale, attempt], _, onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    entry.value = null;
    loading.value = true;
    try {
        const response = await loadLegalDocument(slug, { params: { locale }, signal: request.signal, fresh: attempt > 0 });
        if (!request.signal.aborted) entry.value = response.data.data;
    } catch {
        // Missing and unavailable publications use the same contact and retry actions.
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
}, { immediate: true });
</script>

<template>
  <UiContainer as="section" size="md" class="space-y-5 py-8 sm:py-12" aria-labelledby="legal-document-title" :aria-busy="loading || undefined">
    <UiHeading as="h1" id="legal-document-title">{{ entry?.title ?? t(labelKey) }}</UiHeading>
    <RichTextContent v-if="entry" :value="entry.body_document ?? entry.body" :lang="entry.locale" class="wrap-anywhere" />
    <p v-else-if="loading" role="status" class="text-secondary">{{ t('common.ui.loading') }}</p>
    <div v-else class="space-y-3">
      <p role="status" class="text-secondary">{{ t('components.errorTitle') }}</p>
      <div class="flex flex-wrap gap-3">
        <UiButton variant="secondary" @click="retry++">{{ t('jobs.search.retry') }}</UiButton>
        <UiButton :to="{ name: 'contact' }">{{ t('navigation.public.contact') }}</UiButton>
      </div>
    </div>
  </UiContainer>
</template>
