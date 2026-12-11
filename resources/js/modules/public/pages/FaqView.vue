<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import { computed, onMounted, ref, watch } from 'vue';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { readFailure } from '@/api/errors';
import { hasBundledMessages } from '@/localization/messages';
import { useLanguageStore } from '@/stores/language';
import { loadPublicContent } from '../api';
import { faqSlug, readFaq, starterQuestions } from '../content/faq';

const language = useLanguageStore();
const { text: t } = language;
const entry = ref<Awaited<ReturnType<typeof loadPublicContent>>['data']['data'] | null>(null);
const retry = ref(0);
const failed = ref(false);
const expanded = ref<string[]>([]);
const query = ref('');
type AccordionQuestion = { id: string; label: string; content: string };
const questions = computed<AccordionQuestion[] | null>(() => {
    const rows = entry.value ? readFaq(entry.value.body_document) : starterQuestions(t);
    return rows?.filter(({ question, answer }) => question.trim() && answer.trim())
        .map(({ question, answer }, index) => ({ id: String(index), label: question, content: answer })) ?? null;
});
const normalize = (value: string) => value.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
const matches = computed(() => {
    const words = normalize(query.value).trim().split(/\s+/u).filter(Boolean);
    if (!words.length) return questions.value;
    return questions.value?.filter(({ label, content }) => {
        const searchable = normalize(`${label} ${content}`);
        return words.every((word) => searchable.includes(word));
    });
});

watch([() => language.current, retry], async ([locale], _, onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    entry.value = null;
    expanded.value = [];
    failed.value = false;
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
  <section class="grid gap-6 py-8 sm:gap-8 sm:py-12" aria-labelledby="faq-title">
    <header class="flex items-start gap-3 sm:gap-4">
      <span class="grid size-11 shrink-0 place-items-center rounded-lg border border-info-line bg-info-surface text-primary sm:size-14">
        <UiIcon name="help" size="primary" />
      </span>
      <div class="ui-section-flow flex-1">
        <UiHeading as="h1" id="faq-title" size="xl" tabindex="-1" :lang="entry?.locale" class="wrap-anywhere">
          {{ entry?.title ?? t('navigation.footer.help') }}
        </UiHeading>
        <p class="wrap-anywhere text-secondary">{{ t('public.faq.description') }}</p>
      </div>
    </header>

    <div v-if="failed" class="flex flex-wrap items-center gap-3">
      <UiAlert variant="warning" :message="t('public.faq.unavailable')" />
      <UiButton icon="refresh" variant="secondary" size="sm" @click="retry++">{{ t('jobs.search.retry') }}</UiButton>
    </div>

    <div class="grid items-start gap-5 lg:grid-cols-3 lg:gap-6">
      <UiCard variant="surface" class="faq-copy grid min-w-0 gap-4 p-4 sm:p-5 lg:col-span-2" aria-labelledby="faq-questions">
        <UiHeading as="h2" id="faq-questions" class="sr-only">{{ t('public.faq.questions') }}</UiHeading>
        <FormField icon="search" v-if="questions?.length" id="faq-query" :label="t('public.faq.search')">
          <FormSearchInput v-model="query" />
        </FormField>
        <UiAccordion v-if="matches?.length" v-model="expanded" :items="matches" :lang="entry?.locale" multiple class="faq-accordion whitespace-pre-line wrap-anywhere">
          <template #title="{ item }">
            <span class="faq-accordion__title wrap-anywhere">{{ (item as AccordionQuestion).label }}</span>
            <UiIcon name="expand" size="navigation" class="self-start text-primary" :class="{ 'rotate-180': expanded.includes((item as AccordionQuestion).id) }" />
          </template>
        </UiAccordion>
        <p v-else-if="questions?.length" role="status" class="text-secondary">{{ t('public.faq.empty') }}</p>
        <RichTextContent v-else-if="entry" :value="entry.body_document ?? entry.body" :lang="entry.locale" class="wrap-anywhere" />
      </UiCard>
      <aside class="ui-section-flow rounded-lg border border-subtle bg-surface-muted p-4 sm:p-5" aria-labelledby="faq-contact">
        <div class="flex items-start gap-2">
          <UiIcon name="email" size="navigation" class="text-primary" />
          <UiHeading id="faq-contact" as="h2" size="sm" class="wrap-anywhere">{{ t('public.faq.contactTitle') }}</UiHeading>
        </div>
        <p class="text-sm text-secondary">{{ t('public.faq.contactText') }}</p>
        <UiButton icon="email" :to="{ name: 'contact' }" variant="secondary" class="justify-self-start">{{ t('navigation.public.contact') }}</UiButton>
      </aside>
    </div>
  </section>
</template>
