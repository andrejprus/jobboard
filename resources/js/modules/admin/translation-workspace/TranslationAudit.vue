<script setup lang="ts">
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { onMounted, onScopeDispose, ref } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate, formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { auditApi } from './audit';
import type { TranslationAuditReport } from './audit';

const props = defineProps<{ locale: string; domain: string }>();
defineEmits<{ close: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const report = ref<TranslationAuditReport>();
const failure = ref('');
const loading = ref(true);
const request = new AbortController();
const metrics = ['translated', 'missing', 'outdated', 'published'] as const;
const count = (value: number) => formatNumber(value, undefined, language.current);
const date = (value: string | null) => formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);

onMounted(async () => {
    try { report.value = (await auditApi.report(props.locale, props.domain, request.signal)).data; }
    catch (problem) { if (!request.signal.aborted) failure.value = errorMessage(problem); }
    finally { loading.value = false; }
});
onScopeDispose(() => request.abort());
</script>

<template>
  <UiModal open scrollable editor-icon="audit" size="lg" :busy="loading" :title="t('admin.translations.audit')" @close="$emit('close')">
    <UiAlert v-if="failure" variant="danger" :message="failure" announce />
    <div v-if="report" class="space-y-5">
      <UiProgress :value="report.counts.translated" :max="report.counts.total" :label="t('admin.translations.languageCoverage')" show-value />
      <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <UiDescriptionItem v-for="metric in metrics" :key="metric" icon="statistics" :label="t(`admin.translations.metric.${metric}`)" term-class="text-sm text-secondary">
            {{ count(report.counts[metric]) }}
        </UiDescriptionItem>
        <UiDescriptionItem v-if="report.unreferenced_candidates !== null" icon="languages" :label="t('admin.translations.unreferencedCandidates')" term-class="text-sm text-secondary">
            {{ count(report.unreferenced_candidates) }}
        </UiDescriptionItem>
      </dl>
      <p v-if="!report.registry_available" class="text-sm text-secondary">{{ t('admin.translations.noUsageRegistry') }}</p>
      <ul class="ui-editor-grid">
        <li v-for="domainReport in report.domains" :key="domainReport.domain">
          <UiProgress :value="domainReport.translated" :max="domainReport.total" :label="t(`admin.translations.domain.${domainReport.domain}`, domainReport.domain)" show-value />
        </li>
      </ul>
      <section class="space-y-3">
        <UiHeading as="h3" size="sm">{{ t('admin.translations.recentPublications') }}</UiHeading>
        <p v-if="!report.publications.length" class="text-sm text-secondary">{{ t('admin.translations.noPublications') }}</p>
        <ul v-else class="space-y-2">
          <li v-for="publication in report.publications" :key="publication.version" class="flex flex-wrap gap-2 text-sm">
            <span>{{ t('common.ui.version-value1', undefined, { value1: count(publication.version) }) }}</span>
            <span>{{ date(publication.published_at) }}</span>
            <span>{{ t('admin.translations.publicationKeys') }} · {{ count(publication.translated_keys) }}</span>
          </li>
        </ul>
      </section>
    </div>
  </UiModal>
</template>
