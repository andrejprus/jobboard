<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { computed, ref, watch } from 'vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiText from '@/components/ui/UiText.vue';
import { FormField, FormInput, FormSelect } from '@/components/forms';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate, formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { fetchSearchReport, inspectSearchUrl, reportKinds } from './searchReports';

const language = useLanguageStore();
const { text: t } = language;
const kind = ref('query');
const report = ref(null);
const loadingReport = ref(false);
const reportError = ref('');
const url = ref('');
const inspection = ref(null);
const inspecting = ref(false);
const inspectionError = ref('');
const urlError = ref('');
const metrics = ['clicks', 'impressions', 'ctr', 'position'];
const sitemapDates = ['last_submitted', 'last_downloaded'];
const inspectionFields = [
    'verdict', 'coverage_state', 'indexing_state', 'robots_state', 'fetch_state', 'last_crawl', 'google_canonical', 'user_canonical',
];
const options = computed(() => reportKinds.map(value => ({ value, label: t(`seo_admin.search.reports.${value}`) })));
const columns = computed(() => report.value?.report === 'sitemaps'
    ? [
        { key: 'path', labelKey: 'seo_admin.search.sitemap_path' },
        ...sitemapDates.map(key => ({ key, labelKey: `seo_admin.search.${key}` })),
        { key: 'pending', labelKey: 'seo_admin.fields.status' },
        ...['errors', 'warnings'].map(key => ({ key, labelKey: `seo_admin.search.${key}`, align: 'right' })),
    ]
    : [
        { key: 'value', labelKey: 'seo_admin.search.value' },
        ...metrics.map(key => ({ key, labelKey: `seo_admin.metrics.${key}`, align: 'right' })),
    ]);

watch(kind, () => {
    report.value = null;
    reportError.value = '';
});

watch(url, () => {
    inspection.value = null;
    inspectionError.value = '';
    urlError.value = '';
});

function number(value, metric) {
    return value == null ? '—' : formatNumber(value,
        metric === 'ctr' ? { style: 'percent', maximumFractionDigits: 2 } : { maximumFractionDigits: 2 }, language.current);
}

function date(value) {
    return value ? formatDate(value, { dateStyle: 'medium' }, language.current) : '—';
}

function sitemapState(row) {
    if (row.pending == null) return row.provider_state ?? '—';
    return t(row.pending ? 'seo_admin.search.pending' : 'seo_admin.search.processed');
}

async function loadReport() {
    if (loadingReport.value || !kind.value) return;
    loadingReport.value = true;
    report.value = null;
    reportError.value = '';
    try {
        report.value = await fetchSearchReport(kind.value);
    } catch (failure) {
        reportError.value = errorMessage(failure);
    } finally {
        loadingReport.value = false;
    }
}

async function inspect() {
    if (inspecting.value || !url.value.trim()) return;
    inspecting.value = true;
    inspection.value = null;
    inspectionError.value = '';
    urlError.value = '';
    try {
        inspection.value = await inspectSearchUrl(url.value.trim());
    } catch (failure) {
        const validation = failure.response?.data?.errors?.url;
        if (Array.isArray(validation) && validation[0]) urlError.value = validation[0];
        else inspectionError.value = errorMessage(failure);
    } finally {
        inspecting.value = false;
    }
}
</script>

<template>
  <UiCard :title="t('seo_admin.search.title')">
    <UiRegion class="space-y-4">
      <UiForm validation-route="audience.admin.seo.indexing.providers.report" class="flex flex-wrap items-end gap-3" @submit="loadReport">
        <FormField name="report" icon="search" class="min-w-0 flex-1 basis-52" :label="t('seo_admin.search.report')" required :disabled="loadingReport">
          <FormSearchActions>
            <FormSelect v-model="kind" :options="options" :clearable="false" />
            <template #actions>
              <UiButton type="submit" variant="secondary" icon="search" :loading="loadingReport" :disabled="loadingReport || !kind">
              {{ t('seo_admin.search.load') }}
              </UiButton>
            </template>
          </FormSearchActions>
        </FormField>
      </UiForm>
      <UiAlert v-if="reportError" variant="danger" :message="reportError" announce />
      <UiRegion v-if="report" class="space-y-4">
        <UiRegion as="section" v-for="(provider, key) in report.providers" :key="key" class="space-y-2">
          <UiHeading as="h3" class="font-semibold">{{ t(`seo_admin.providers.${key}`) }} · {{ t(`seo_admin.search.reports.${report.report}`) }}</UiHeading>
          <UiText inherit v-if="provider.status !== 'available'" class="text-sm text-secondary" role="status">{{ t(`seo_admin.provider_status.${provider.status}`) }}</UiText>
          <UiText inherit v-if="provider.start_date && provider.end_date" class="text-sm text-secondary">{{ date(provider.start_date) }} – {{ date(provider.end_date) }}</UiText>
          <UiDataTable v-if="provider.rows.length" :caption="t(`seo_admin.providers.${key}`) + ' · ' + t(`seo_admin.search.reports.${report.report}`)"
            :columns="columns" :rows="provider.rows" :manage-columns="false" :sticky-header="false">
            <template #cell-value="{ value }"><UiText as="span" inherit class="break-all">{{ value }}</UiText></template>
            <template #cell-path="{ value }"><UiText as="span" inherit class="break-all">{{ value }}</UiText></template>
            <template v-for="metric in [...metrics, 'errors', 'warnings']" :key="metric" #[`cell-${metric}`]="{ value }">{{ number(value, metric) }}</template>
            <template v-for="key in sitemapDates" :key="key" #[`cell-${key}`]="{ value }">{{ date(value) }}</template>
            <template #cell-pending="{ row }">{{ sitemapState(row) }}</template>
          </UiDataTable>
        </UiRegion>
      </UiRegion>
    </UiRegion>
  </UiCard>
  <UiCard :title="t('seo_admin.search.inspect_title')">
    <UiRegion class="space-y-4">
      <UiForm validation-route="audience.admin.seo.indexing.providers.inspect" class="space-y-3" @submit="inspect">
        <FormField name="url" icon="link" :label="t('seo_admin.search.inspect_url')" :description="t('seo_admin.search.inspect_description')" required
          :disabled="inspecting" :error="urlError">
          <FormSearchActions>
            <FormInput v-model="url" type="url" maxlength="2048" />
            <template #actions>
              <UiButton type="submit" variant="secondary" icon="search" :loading="inspecting" :disabled="inspecting || !url.trim()">
              {{ t('seo_admin.search.inspect_submit') }}
              </UiButton>
            </template>
          </FormSearchActions>
        </FormField>
      </UiForm>
      <UiAlert v-if="inspectionError" variant="danger" :message="inspectionError" announce />
      <UiRegion v-if="inspection" class="space-y-2">
        <UiText inherit class="break-all text-sm text-secondary" role="status">
          <template v-if="inspection.status !== 'available'">{{ t(`seo_admin.provider_status.${inspection.status}`) }} · </template>{{ inspection.url }}
        </UiText>
        <UiDescriptionList v-if="inspection.status === 'available'" class="grid gap-3 text-sm sm:grid-cols-2">
          <UiDescriptionItem v-for="key in inspectionFields" :key="key" class="min-w-0" icon="statistics" :label="t(`seo_admin.search.${key}`)" term-class="text-secondary" value-class="break-words font-semibold">
              {{ key === 'last_crawl' ? date(inspection[key]) : (inspection[key] ?? '—') }}
          </UiDescriptionItem>
        </UiDescriptionList>
      </UiRegion>
    </UiRegion>
  </UiCard>
</template>
