<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import SupportHeader from '../components/SupportHeader.vue';
import FaqQuestions from '../components/FaqQuestions.vue';
import { onMounted, ref, watch } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { readFailure } from '@/api/errors';
import { hasBundledMessages } from '@/localization/messages';
import { useLanguageStore } from '@/stores/language';
import { loadPublicContent } from '../api';
import { takeInitialPublication } from '../content/initialPublication';
import { faqSlug } from '../content/faq';

const language = useLanguageStore();
const { text: t } = language;
const entry = ref<Awaited<ReturnType<typeof loadPublicContent>>['data']['data'] | null>(null);
const retry = ref(0);
const failed = ref(false);
const expanded = ref<string[]>([]);

watch([() => language.current, retry], async ([locale], _, onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    entry.value = null;
    expanded.value = [];
    failed.value = false;
    const initial = takeInitialPublication(faqSlug, locale);
    if (initial !== undefined) {
        entry.value = initial;
        return;
    }
    try {
        const response = await loadPublicContent(faqSlug, { params: { locale }, fresh: true, signal: request.signal });
        const publication = response.data.data;
        if (!request.signal.aborted && (publication.locale === locale || publication.locale === locale.split('-')[0] || !hasBundledMessages(locale))) {
            entry.value = publication;
            expanded.value = [];
        }
    } catch (error) {
        if (!request.signal.aborted && readFailure(error).state !== 'not-found') failed.value = true;
    }
}, { immediate: true });

onMounted(() => document.getElementById('faq-title')?.focus({ preventScroll: true }));
</script>

<template>
  <UiRegion as="section" class="faq-page grid gap-5 py-5 sm:gap-6 sm:py-8" aria-labelledby="faq-title">
    <UiRegion v-if="failed" class="flex flex-wrap items-center gap-3">
      <UiAlert variant="warning" :message="t('public.faq.unavailable')" />
      <UiButton icon="refresh" variant="secondary" size="sm" @click="retry++">{{ t('jobs.search.retry') }}</UiButton>
    </UiRegion>

    <FaqQuestions v-model:expanded="expanded" :entry="entry">
      <SupportHeader heading-id="faq-title" icon="help" focusable :locale="entry?.locale"
        :title="entry?.title ?? t('navigation.footer.help')" :description="t('public.faq.description')" />
    </FaqQuestions>
  </UiRegion>
</template>
