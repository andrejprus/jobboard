<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, ref, useId, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import UiBadge from '@/components/data-display/UiBadge.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { terminologyApi } from '../api/terminology';
import type { TranslationRow } from './api';

const props = defineProps<{ row: TranslationRow; editable: boolean; busy: boolean }>();
const emit = defineEmits<{ use: [text: string]; insert: [text: string] }>();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const id = useId();
const page = ref(1);
const includeSimilar = ref(false);
const viewer = computed(() => (auth.user as { id: number } | null)?.id);
const source = computed(() => props.row.source_text.trim());
const memoryEnabled = computed(() => Boolean(source.value) && source.value.length <= 10_000);

const memory = useQuery({
    queryKey: computed(() => ['admin', viewer.value, 'translation-editor-memory', props.row.locale, props.row.key, props.row.domain, source.value, includeSimilar.value] as const),
    queryFn: ({ signal, queryKey: [, , , locale, , domain, source_text, similar] }) => terminologyApi.memory({
        target_locale: locale, source_text, domain, ...(similar && { include_similar: true }),
    }, signal),
    enabled: memoryEnabled,
    gcTime: 0,
    retry: false,
});
const glossary = useQuery({
    queryKey: computed(() => ['admin', viewer.value, 'translation-editor-glossary', props.row.locale, props.row.key, page.value] as const),
    queryFn: ({ signal, queryKey: [, , , locale, key, page] }) => terminologyApi.glossary({ target_locale: locale, source_key: key, page }, signal),
    gcTime: 0,
    retry: false,
});
watch(() => [props.row.key, props.row.locale], () => { page.value = 1; }, { flush: 'sync' });
</script>

<template>
  <div class="grid gap-4 md:grid-cols-2">
    <section class="min-w-0 space-y-3 rounded-lg border border-subtle p-4">
      <UiHeading as="h3" size="sm">{{ t('admin.translations.reviewedMemory') }}</UiHeading>
      <FormCheckbox icon="confirm" v-if="memoryEnabled" v-model="includeSimilar" :label="t('translations.settings.terminology.include_similar')"
        data-test="translation-memory-include-similar" />
      <StateBlock v-if="memoryEnabled && memory.isPending.value" state="loading" />
      <StateBlock v-else-if="memory.error.value" state="error" :message="errorMessage(memory.error.value)"
        :action-label="t('common.retry')" @action="memory.refetch()" />
      <p v-else-if="!memory.data.value?.data.length" class="text-sm text-secondary">{{ t('admin.translations.noMemorySuggestions') }}</p>
      <ul v-else class="space-y-3">
        <li v-for="(entry, index) in memory.data.value.data" :key="entry.key" class="space-y-2 border-b border-subtle pb-3 last:border-0 last:pb-0">
          <bdi class="block break-all text-sm text-secondary">{{ entry.key }}</bdi>
          <div v-if="entry.match === 'similar'" class="space-y-1">
            <UiBadge variant="info" data-test="translation-memory-similar">{{ t('translations.settings.terminology.similar_match', undefined, {
                score: formatNumber(entry.score, undefined, language.current),
            }) }}</UiBadge>
            <p :lang="row.source_locale ?? 'en'" dir="auto" class="whitespace-pre-wrap wrap-anywhere text-sm text-secondary">{{ entry.source_text }}</p>
          </div>
          <UiBadge v-else-if="entry.match === 'exact'" variant="neutral">{{ t('translations.settings.terminology.exact_match') }}</UiBadge>
          <p :id="`${id}-memory-${index}`" :lang="row.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ entry.target_text }}</p>
          <UiButton icon="confirm" v-if="editable" variant="secondary" size="sm" :disabled="busy" data-test="translation-use-memory"
            :aria-describedby="`${id}-memory-${index}`" @click="emit('use', entry.target_text)">{{ t('admin.translations.useSuggestion') }}</UiButton>
        </li>
      </ul>
    </section>
    <section class="min-w-0 space-y-3 rounded-lg border border-subtle p-4">
      <UiHeading as="h3" size="sm">{{ t('admin.translations.termSuggestions') }}</UiHeading>
      <StateBlock v-if="glossary.isPending.value" state="loading" />
      <StateBlock v-else-if="glossary.error.value" state="error" :message="errorMessage(glossary.error.value)"
        :action-label="t('common.retry')" @action="glossary.refetch()" />
      <p v-else-if="!glossary.data.value?.data.length" class="text-sm text-secondary">{{ t('admin.translations.noTermSuggestions') }}</p>
      <template v-else>
        <ul class="space-y-3">
          <li v-for="entry in glossary.data.value.data" :key="entry.id" class="space-y-2 border-b border-subtle pb-3 last:border-0 last:pb-0">
            <div class="flex flex-wrap items-center gap-2">
              <bdi :lang="entry.source_locale" class="wrap-anywhere font-medium">{{ entry.source_term }}</bdi>
              <UiBadge v-if="entry.is_required" variant="info">{{ t('translations.settings.terminology.required_term') }}</UiBadge>
            </div>
            <p :id="`${id}-term-${entry.id}`" :lang="row.locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere">{{ entry.preferred_translation }}</p>
            <p v-if="entry.context" dir="auto" class="wrap-anywhere text-sm text-secondary">{{ entry.context }}</p>
            <p v-if="entry.notes" dir="auto" class="whitespace-pre-wrap wrap-anywhere text-sm text-secondary">{{ entry.notes }}</p>
            <dl v-if="entry.alternatives.length || entry.forbidden.length" class="space-y-1 text-sm text-secondary">
              <div v-if="entry.alternatives.length">
                <dt class="font-medium"><UiIcon name="languages" class="me-1" decorative /> {{ t('translations.settings.terminology.alternatives_display') }}</dt>
                <dd :lang="row.locale" dir="auto" class="wrap-anywhere">{{ entry.alternatives.join(', ') }}</dd>
              </div>
              <div v-if="entry.forbidden.length">
                <dt class="font-medium"><UiIcon name="languages" class="me-1" decorative /> {{ t('translations.settings.terminology.forbidden_display') }}</dt>
                <dd :lang="row.locale" dir="auto" class="wrap-anywhere">{{ entry.forbidden.join(', ') }}</dd>
              </div>
            </dl>
            <UiButton icon="clipboard" v-if="editable" variant="secondary" size="sm" :disabled="busy" data-test="translation-insert-term"
              :aria-describedby="`${id}-term-${entry.id}`" @click="emit('insert', entry.preferred_translation)">{{ t('admin.translations.insertTerm') }}</UiButton>
          </li>
        </ul>
        <UiPagination v-model:page="page" :last-page="glossary.data.value.meta.last_page" :loading="glossary.isFetching.value" compact />
      </template>
    </section>
  </div>
</template>
