<script setup lang="ts">
import { ref } from 'vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import type { Overview, TranslationLanguage } from '../translation-workspace/api';
import { statusCodes } from '../translation-workspace/presentation';

const locale = defineModel<string>('locale', { required: true });
defineProps<{ summary: Overview; current?: TranslationLanguage; domainLabel: (value: string) => string }>();
const language = useLanguageStore();
const { text: t } = language;
const count = (value: number) => formatNumber(value, undefined, language.current);
const metricKeys = ['translated', ...statusCodes] as const;
const overviewOpen = ref(false);

function chooseLanguage(row: TranslationLanguage) {
    locale.value = row.code;
    overviewOpen.value = false;
}
</script>

<template>
  <UiCard as="section" :aria-label="t('admin.translations.overview')">
    <div class="space-y-4">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="space-y-1">
          <UiHeading as="h2" size="md">{{ t('admin.translations.overview') }}</UiHeading>
          <p class="text-sm text-secondary">
            {{ t('admin.translations.platformCounts', undefined, {
                keys: count(summary.total_keys), active: count(summary.active_languages), inactive: count(summary.inactive_languages),
            }) }}
          </p>
        </div>
        <UiButton icon="expand" variant="secondary" :aria-expanded="overviewOpen" aria-controls="translation-language-coverage" @click="overviewOpen = !overviewOpen">
          {{ t('admin.translations.languageCoverage') }}
        </UiButton>
      </div>
      <dl v-if="current" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
        <UiDescriptionItem v-for="key in metricKeys" :key="key" class="min-w-0 rounded-lg border border-subtle p-3" icon="languages" :label="t(`admin.translations.metric.${key}`)" term-class="wrap-anywhere text-sm text-secondary" value-class="text-lg font-semibold">
            {{ count(current[key]) }}
        </UiDescriptionItem>
      </dl>
      <div v-show="overviewOpen" id="translation-language-coverage" class="border-t border-subtle pt-4">
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <li v-for="item in summary.languages" :key="item.code" class="min-w-0 space-y-2 rounded-lg border border-subtle p-3">
            <UiButton icon="languages" variant="ghost" size="sm" :aria-pressed="item.code === locale" @click="chooseLanguage(item)"><UiFlagLabel :locale="item.code"><bdi>{{ item.name }}</bdi></UiFlagLabel></UiButton>
            <UiProgress :value="item.translated" :max="item.total" :label="item.name" show-value size="sm" />
            <p class="text-sm text-secondary">{{ t('admin.translations.languageCounts', undefined, {
                translated: count(item.translated), total: count(item.total), missing: count(item.enum_missing),
            }) }}</p>
          </li>
        </ul>
        <dl v-if="current?.coverage" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
          <UiDescriptionItem v-for="(coverage, domain) in current.coverage" :key="domain" class="min-w-0 rounded-lg border border-subtle p-3" icon="languages" :label="domainLabel(domain)" term-class="wrap-anywhere text-sm text-secondary">
              {{ t('admin.translations.coverageCount', undefined, { translated: count(coverage.translated), total: count(coverage.total) }) }}
          </UiDescriptionItem>
        </dl>
      </div>
    </div>
  </UiCard>
</template>
