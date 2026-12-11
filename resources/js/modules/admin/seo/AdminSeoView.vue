<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, nextTick, ref } from 'vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import { FormField, FormSearchInput, FormSelect } from '@/components/forms';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { useAdminQuery } from '@/modules/admin/composables/useAdminQuery';
import { listSeo, retryIndexing } from './api';
import { fields, tableFields, translatedSections } from './fields';
import SeoDashboardPanel from './SeoDashboardPanel.vue';
import SeoDocumentEditor from './SeoDocumentEditor.vue';
import SeoIndexingPanel from './SeoIndexingPanel.vue';

const language = useLanguageStore();
const { text: t } = language;
const section = ref('dashboard');
const issue = ref('');
const queueStatus = ref('');
const target = ref(null);
const selected = ref(null);
const detail = ref(null);
const page = ref(1);
const locale = ref('');
const search = ref('');
const appliedSearch = ref('');
const summary = ref(null);
const retrying = ref(null);
const error = ref('');
const feedback = ref('');
const editing = computed(() => Object.hasOwn(fields, section.value));
const sectionIcons = {
    dashboard: 'dashboard', settings: 'settings', templates: 'layout', metadata: 'document',
    landings: 'website', redirects: 'forward', revisions: 'history', audit: 'verification', indexing: 'search',
};
const tabs = computed(() => ['dashboard', ...Object.keys(tableFields)].map((id) => ({ id, icon: sectionIcons[id], label: sectionLabel(id) })));
const tableKeys = computed(() => tableFields[section.value] ?? []);
const columns = computed(() => [
    ...tableKeys.value.map((key) => ({ key, label: fieldLabel(key) })),
    { key: 'actions', labelKey: 'common.ui.action' },
]);
const languages = computed(() => language.languages.map((item) => ({
    value: item.code,
    label: item.native_name || item.name || item.code,
})));
const list = useAdminQuery(async (signal) => {
    const response = await listSeo(section.value, {
        signal,
        params: {
            page: page.value,
            q: section.value === 'indexing' ? undefined : appliedSearch.value || undefined,
            locale: translatedSections.includes(section.value) ? locale.value || undefined : undefined,
            check: section.value === 'audit' ? issue.value || undefined : undefined,
            status: section.value === 'indexing' ? queueStatus.value || undefined : undefined,
        },
    });
    if (!signal.aborted) summary.value = response.summary ?? null;
    return response;
});

function sectionLabel(key) {
    return t(`seo_admin.sections.${key}`, key);
}

function fieldLabel(key) {
    return t(`seo_admin.fields.${key}`, key.replaceAll('_', ' '));
}

function valueLabel(key, value) {
    if (value == null || value === '') return '—';
    if (typeof value === 'boolean') return t(value ? 'admin.ui.enabled' : 'admin.ui.disabled');
    if (key.endsWith('_at')) return formatDate(value, undefined, language.current);
    if (key === 'section') return sectionLabel(value);
    if (key === 'type' && section.value === 'templates') return t(`seo_admin.types.${value}`, value);
    if (key === 'operation') return t(`seo_admin.operations.${value}`, value);
    if (key === 'check') return t(`seo_admin.checks.${value}`, value);
    if (key === 'status' && section.value === 'indexing') return t(`seo_admin.indexing_status.${value}`, value);
    return String(value);
}

function rowLabel(row) {
    if (section.value === 'revisions') return `${valueLabel('operation', row.operation)} · ${sectionLabel(row.section)}`;
    if (section.value === 'templates') return `${valueLabel('type', row.type)} · ${row.locale}`;
    return row.title ?? row.path ?? row.source_path ?? row.url ?? row.locale ?? row.check;
}

function showPage(next) {
    page.value = next;
    return list.load();
}

function applyFilters() {
    appliedSearch.value = search.value.trim();
    return showPage(1);
}

function changeSection(filter = {}) {
    search.value = '';
    appliedSearch.value = '';
    locale.value = '';
    detail.value = null;
    error.value = '';
    feedback.value = '';
    summary.value = null;
    issue.value = filter.issue ?? '';
    queueStatus.value = filter.queueStatus ?? '';
    if (section.value !== 'dashboard') {
        list.data.value = null;
        list.meta.value = null;
        showPage(1);
    }
}

async function openDashboardSection(sectionId, value) {
    section.value = sectionId;
    changeSection(sectionId === 'audit' ? { issue: value } : { queueStatus: value });
    await nextTick();
    target.value?.focus();
}

function clearDashboardFilter() {
    issue.value = '';
    queueStatus.value = '';
    return showPage(1);
}

async function reload() {
    await list.load();
    if (list.meta.value && page.value > list.meta.value.last_page) await showPage(list.meta.value.last_page);
}

async function retry(row) {
    retrying.value = row.id;
    error.value = '';
    feedback.value = '';
    try {
        const result = await retryIndexing(row.id);
        feedback.value = result.queued > 0 ? t('seo_admin.retry_success') : t('seo_admin.retry_skipped');
        await list.load();
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        retrying.value = null;
    }
}

</script>

<template>
  <section class="space-y-4">
    <PageHeader :title="t('seo_admin.title')" :description="t('seo_admin.description')" />
    <UiTabs v-model="section" :items="tabs" :label="t('seo_admin.title')" @change="changeSection()">
      <template #panel="{ item }">
        <SeoDashboardPanel v-if="item.id === 'dashboard' && section === 'dashboard'" @open="openDashboardSection" />
        <div v-else-if="item.id === section" class="space-y-4">
          <UiHeading as="h2" :ref="el => { target = el && '$el' in el ? el.$el : null }" tabindex="-1" class="sr-only">{{ sectionLabel(section) }}</UiHeading>
          <UiButton v-if="issue || queueStatus" variant="secondary" size="sm" icon="close" @click="clearDashboardFilter">
            {{ t(issue ? `seo_admin.checks.${issue}` : `seo_admin.indexing_status.${queueStatus}`) }}
            <span class="sr-only">{{ t('seo_admin.dashboard.clear_filter') }}</span>
          </UiButton>
          <div class="flex flex-wrap items-end justify-between gap-3">
            <UiForm validation-route="audience.admin.seo.index" v-if="section !== 'indexing'" class="flex min-w-0 flex-wrap items-start gap-3" @submit="applyFilters">
              <FormField name="q" icon="search" class="min-w-0 flex-1 basis-52" :label="t('common.fields.search')">
                <FormSearchActions>
                  <FormSearchInput v-model="search" maxlength="120" />
                  <template #actions>
                    <UiButton icon="search" type="submit" variant="secondary">{{ t('common.ui.search') }}</UiButton>
                  </template>
                </FormSearchActions>
              </FormField>
              <FormField name="locale" icon="languages" v-if="translatedSections.includes(section)" class="min-w-0 basis-40" :label="fieldLabel('locale')">
                <FormSelect v-model="locale" flag-kind="language" :options="languages" :placeholder="t('seo_admin.all_languages')" @change="applyFilters" />
              </FormField>
            </UiForm>
            <UiButton icon="add" v-if="editing" @click="selected = {}">{{ t('admin.ui.add-entry') }}</UiButton>
          </div>
          <UiAlert v-if="error" variant="danger" :message="error" announce />
          <UiAlert v-if="feedback" :message="feedback" announce />
          <SeoIndexingPanel v-if="section === 'indexing' && summary" :summary="summary" @processed="list.load" />
          <UiDataTable :table-key="`admin.seo.${section}`" :caption="sectionLabel(section)" :columns="columns" :rows="list.data.value ?? []" :row-label="rowLabel"
            :page="list.meta.value?.current_page ?? 1" :last-page="list.meta.value?.last_page ?? 1" :total="list.meta.value?.total ?? null"
            :loading="list.loading.value" :error="list.error.value" :error-state="list.errorState.value"
            @retry="list.load" @update:page="showPage">
            <template v-for="key in tableKeys" :key="key" #[`cell-${key}`]="{ row, value }">
              <UiBadge v-if="section === 'landings' && key === 'published_at'">
                {{ t(row.approved ? 'seo_admin.landing_published' : row.published_at ? 'seo_admin.landing_pending' : 'seo_admin.landing_draft') }}
              </UiBadge>
              <UiFlagLabel v-else-if="key === 'locale'" :locale="value" :label="valueLabel(key, value)" />
              <span v-else class="wrap-anywhere">{{ valueLabel(key, value) }}</span>
            </template>
            <template #cell-actions="{ row }">
              <UiButton icon="edit" v-if="editing" variant="secondary" size="sm" @click="selected = row">{{ t('common.ui.edit') }}</UiButton>
              <UiButton icon="refresh" v-else-if="section === 'indexing' && row.status === 'failed'" variant="secondary" size="sm" :loading="retrying === row.id"
                :disabled="retrying !== null" @click="retry(row)">{{ t('common.retry') }}</UiButton>
              <UiButton icon="view" v-else-if="section !== 'indexing'" variant="secondary" size="sm" @click="detail = row">{{ t('common.ui.open') }}</UiButton>
              <span v-else aria-hidden="true">—</span>
            </template>
          </UiDataTable>
        </div>
      </template>
    </UiTabs>
    <SeoDocumentEditor v-if="selected" :section="section" :document="selected" @changed="reload" @close="selected = null" />
    <UiModal :open="!!detail" :title="sectionLabel(section)" size="lg" @close="detail = null">
      <dl v-if="detail" class="grid gap-3 sm:grid-cols-2">
        <div v-for="key in tableKeys" :key="key" class="min-w-0">
          <dt class="text-sm text-secondary"><UiIcon :name="fieldIcon(key)" class="me-1" decorative /> {{ fieldLabel(key) }}</dt>
          <dd class="wrap-anywhere"><UiFlagLabel v-if="key === 'locale'" :locale="detail[key]" :label="valueLabel(key, detail[key])" /><template v-else>{{ valueLabel(key, detail[key]) }}</template></dd>
        </div>
      </dl>
      <pre v-if="detail?.changes || detail?.context"
        class="mt-4 whitespace-pre-wrap wrap-anywhere rounded-lg border border-subtle bg-surface-muted p-3 text-sm">{{ JSON.stringify(detail.changes ?? detail.context, null, 2) }}</pre>
    </UiModal>
  </section>
</template>
