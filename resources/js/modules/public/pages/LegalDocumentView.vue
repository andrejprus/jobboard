<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import LegalDocumentBody from '../components/LegalDocumentBody.vue';
import { computed, ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { loadLegalDocument, type PublicPolicy } from '@/modules/public/api';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { readFailure } from '@/api/errors';

type Document = Awaited<ReturnType<typeof loadLegalDocument>>['data']['data'];
const props = defineProps<{ slug: PublicPolicy; labelKey: string }>();
const language = useLanguageStore();
const { text: t } = language;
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
  <UiRegion as="article" class="ui-section-flow py-8 sm:py-12" aria-labelledby="legal-document-title" :aria-busy="loading || undefined">
    <UiHeading as="h1" id="legal-document-title" :lang="entry?.locale">{{ entry?.title ?? t(labelKey) }}</UiHeading>
    <LegalDocumentBody :entry="entry" :slug="slug" :loading="loading" :unpublished="unpublished" @retry="retry++" />
    <slot />
    <UiButton icon="email" :to="contact" variant="secondary" class="justify-self-start">{{ t('navigation.public.contact') }}</UiButton>
  </UiRegion>
</template>
