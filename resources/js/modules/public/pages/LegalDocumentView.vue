<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import PolicyDocument from '../components/PolicyDocument.vue';
import { richTextPlain } from '@/components/forms/richTextContent';
import { onWatcherCleanup, ref, shallowRef, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { loadLegalDocument, type PublicPolicy } from '@/modules/public/api';
import { takeInitialPublication } from '../content/initialPublication';
import { readFailure } from '@/api/errors';

type Document = Awaited<ReturnType<typeof loadLegalDocument>>['data']['data'];
const props = defineProps<{ slug: PublicPolicy; labelKey: string }>();
const language = useLanguageStore();
const { text: t } = language;
const entry = shallowRef<Document | null>(null);
const loading = ref(true);
const unpublished = ref(false);
const retry = ref(0);

watch([() => props.slug, () => language.current, retry], async ([slug, locale]) => {
    const request = new AbortController();
    onWatcherCleanup(() => request.abort());
    entry.value = null;
    unpublished.value = false;
    loading.value = true;
    try {
        const initial = takeInitialPublication(slug, locale);
        const document = initial === undefined
            ? (await loadLegalDocument(slug, { params: { locale }, signal: request.signal })).data.data
            : initial;
        if (request.signal.aborted) return;
        if (document && richTextPlain(document.body_document).trim()) entry.value = document;
        else if (document?.body?.trim()) entry.value = { ...document, body_document: null };
        else unpublished.value = true;
    } catch (problem) {
        if (!request.signal.aborted) unpublished.value = readFailure(problem).state === 'not-found';
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
}, { immediate: true });
</script>

<template>
  <UiRegion as="article" class="policy-page pb-8" aria-labelledby="legal-document-title" :aria-busy="loading || undefined">
    <PolicyDocument :slug="slug" :title="entry?.title ?? t(labelKey)" :entry="entry" :loading="loading"
      :unpublished="unpublished" @retry="retry++">
      <slot />
    </PolicyDocument>
  </UiRegion>
</template>
