<script setup lang="ts">
import { computed, defineAsyncComponent, onScopeDispose, reactive, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { errorMessage } from '@/localization/apiErrors';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { download } from '../download';
import { workspaceApi } from '../translation-workspace/api';
import type { TranslationLanguage, TranslationRow } from '../translation-workspace/api';
import { statusCodes, statusTone } from '../translation-workspace/presentation';

const TranslationEditor = defineAsyncComponent(() => import('../translation-workspace/TranslationEditor.vue'));
const TranslationImport = defineAsyncComponent(() => import('../translation-workspace/TranslationImport.vue'));

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const locale = ref('');
const page = ref(1);
const search = ref('');
const filters = reactive({ q: '', domain: '', group: '', status: '' });
const selected = ref<TranslationRow | null>(null);
const importing = ref(false);
const exporting = ref(false);
const result = ref('');
const failure = ref('');
const cancellation = new AbortController();
const rootKey = computed(() => ['admin', auth.user?.id, language.current, 'translation-workspace'] as const);
const overview = useQuery({
    queryKey: computed(() => [...rootKey.value, 'overview'] as const),
    queryFn: ({ signal }) => workspaceApi.overview(signal),
    gcTime: 0,
    retry: false,
});
const workspace = useQuery({
    queryKey: computed(() => [...rootKey.value, locale.value, filters.q, filters.domain, filters.group, filters.status, page.value] as const),
    queryFn: ({ signal, queryKey: [, , , , code, q, domain, group, status, page] }) =>
        workspaceApi.rows({ locale: code, ...(q && { q }), ...(domain && { domain }), ...(group && { group }), ...(status && { status }), page }, signal),
    enabled: computed(() => locale.value !== ''),
    gcTime: 0,
    retry: false,
});

const languages = computed(() => overview.data.value?.data.languages ?? []);
const summary = computed(() => overview.data.value?.data);
const current = computed(() => languages.value.find(({ code }) => code === locale.value));
const count = (value: number) => formatNumber(value, undefined, language.current);
const statusLabel = (value: string) => t(`enums.translation_status.${value}.label`, value);
const domainLabel = (value: string) => t(`admin.translations.domain.${value}`, value);
const options = computed(() => languages.value.map(({ code, name }) => ({ value: code, label: `${name} (${code})` })));
const domainOptions = computed(() => [
    { value: '', label: t('admin.translations.allDomains') },
    ...(summary.value?.domains ?? []).map((value) => ({ value, label: domainLabel(value) })),
]);
const groupOptions = computed(() => [
    { value: '', label: t('admin.translations.allGroups') },
    ...(summary.value?.groups ?? []).map((value) => ({ value, label: value })),
]);
const statusOptions = computed(() => [
    { value: '', label: t('admin.translations.allStatuses') },
    ...statusCodes.map((value) => ({ value, label: statusLabel(value) })),
]);
const columns = [
    { key: 'key', labelKey: 'admin.translations.key' },
    { key: 'source_text', labelKey: 'admin.translations.source' },
    { key: 'text', labelKey: 'admin.translations.target' },
    { key: 'status', labelKey: 'common.ui.status' },
    { key: 'actions', labelKey: 'common.ui.actions' },
];
const metricKeys = ['translated', 'missing', 'draft', 'needs_review', 'approved', 'outdated'] as const;
const overviewOpen = ref(false);

watch(languages, (items) => {
    if (!items.some(({ code }) => code === locale.value)) {
        locale.value = items.find(({ is_default }) => is_default)?.code ?? items[0]?.code ?? '';
    }
}, { immediate: true });
watch([locale, () => filters.domain, () => filters.group, () => filters.status, () => filters.q], () => {
    page.value = 1;
}, { flush: 'sync' });
onScopeDispose(() => cancellation.abort());

function setQueue(domain = '', status = '') {
    Object.assign(filters, { domain, status, group: '', q: '' });
    search.value = '';
    page.value = 1;
}
function filterSearch() {
    filters.q = search.value.trim();
    page.value = 1;
}
function chooseLanguage(row: TranslationLanguage) {
    locale.value = row.code;
    overviewOpen.value = false;
}
function advance() {
    const rows = workspace.data.value?.data ?? [];
    const index = rows.findIndex(({ key }) => key === selected.value?.key);
    selected.value = index >= 0 ? (rows[index + 1] ?? null) : null;
}
function refreshWorkspace() {
    void workspace.refetch();
    void overview.refetch();
}
function update(row: TranslationRow) {
    refreshWorkspace();
    if (row.status === 'published') void language.refresh();
}
function imported(amount: number) {
    importing.value = false;
    result.value = t('admin.translations.imported', undefined, { count: count(amount) });
    refreshWorkspace();
}
async function exportPublished() {
    if (!locale.value || exporting.value) return;
    failure.value = '';
    exporting.value = true;
    const code = locale.value;
    try {
        const { data } = await workspaceApi.published(code, { signal: cancellation.signal });
        if (cancellation.signal.aborted) return;
        download(new Blob([JSON.stringify(data.entries, null, 2)], { type: 'application/json' }), `${code}-v${data.version}.json`);
    } catch (problem) {
        if (!cancellation.signal.aborted) failure.value = errorMessage(problem);
    } finally {
        exporting.value = false;
    }
}
</script>

<template>
  <section class="mx-auto max-w-screen-2xl min-w-0 space-y-5">
    <PageHeader :title="t('navigation.admin.translations')" :description="t('admin.translations.description')">
      <template #actions>
        <UiButton v-if="auth.can('admin.languages')" variant="secondary" :to="{ name: 'admin.languages' }">
          <template #leading><UiIcon name="languages" /></template>
          {{ t('navigation.admin.languages') }}
        </UiButton>
        <UiButton v-if="auth.can('translations.import')" variant="secondary" :disabled="!locale" @click="importing = true">
          <template #leading><UiIcon name="upload" /></template>
          {{ t('admin.translations.import') }}
        </UiButton>
        <UiButton v-if="auth.can('translations.export') && auth.can('admin.languages')" variant="secondary" :disabled="!locale"
          :loading="exporting" @click="exportPublished">
          <template #leading><UiIcon name="download" /></template>
          {{ t('admin.translations.export') }}
        </UiButton>
      </template>
    </PageHeader>

    <UiAlert v-if="result" variant="success" :message="result" announce />
    <UiAlert v-if="failure" variant="danger" :message="failure" announce />

    <StateBlock v-if="overview.isPending.value" state="loading" />
    <StateBlock v-else-if="overview.error.value" state="error" :message="errorMessage(overview.error.value)"
      :action-label="t('common.retry')" @action="overview.refetch()" />
    <StateBlock v-else-if="!languages.length" :title="t('admin.translations.noLanguages')" />
    <template v-else>
      <UiCard v-if="summary" as="section" :aria-label="t('admin.translations.overview')">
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
            <UiButton variant="secondary" :aria-expanded="overviewOpen" aria-controls="translation-language-coverage" @click="overviewOpen = !overviewOpen">
              {{ t('admin.translations.languageCoverage') }}
            </UiButton>
          </div>
          <dl v-if="current" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <div v-for="key in metricKeys" :key="key" class="min-w-0 rounded-lg border border-subtle p-3">
              <dt class="wrap-anywhere text-sm text-secondary">{{ t(`admin.translations.metric.${key}`) }}</dt>
              <dd class="text-lg font-semibold">{{ count(current[key]) }}</dd>
            </div>
          </dl>
          <div v-show="overviewOpen" id="translation-language-coverage" class="border-t border-subtle pt-4">
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              <li v-for="item in languages" :key="item.code" class="min-w-0 space-y-2 rounded-lg border border-subtle p-3">
                <UiButton variant="ghost" size="sm" :aria-pressed="item.code === locale" @click="chooseLanguage(item)"><bdi>{{ item.name }}</bdi></UiButton>
                <UiProgress :value="item.translated" :max="item.total" :label="item.name" show-value size="sm" />
                <p class="text-sm text-secondary">{{ t('admin.translations.languageCounts', undefined, {
                    translated: count(item.translated), total: count(item.total), missing: count(item.enum_missing),
                }) }}</p>
              </li>
            </ul>
          </div>
        </div>
      </UiCard>

      <UiCard as="section" :aria-label="t('admin.ui.catalog-filters')">
        <form class="space-y-3" @submit.prevent="filterSearch">
          <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <FormField id="translation-language" :label="t('candidate.settings.language')">
              <FormSelect v-model="locale" :options="options" />
            </FormField>
            <FormField id="translation-domain" :label="t('admin.translations.domainLabel')">
              <FormSelect v-model="filters.domain" :options="domainOptions" />
            </FormField>
            <FormField id="translation-group" :label="t('admin.translations.group')">
              <FormSelect v-model="filters.group" :options="groupOptions" />
            </FormField>
            <FormField id="translation-status" :label="t('common.ui.status')">
              <FormSelect v-model="filters.status" :options="statusOptions" />
            </FormField>
          </div>
          <div class="flex flex-wrap items-end gap-3">
            <FormField id="translation-search" class="min-w-0 flex-1" :label="t('admin.translations.search')">
              <FormInput v-model="search" type="search" maxlength="160" />
            </FormField>
            <UiButton type="submit" variant="secondary">{{ t('common.ui.search') }}</UiButton>
            <UiButton variant="ghost" @click="setQueue()">{{ t('admin.translations.clearFilters') }}</UiButton>
          </div>
        </form>
        <div class="mt-4 flex flex-wrap gap-2">
          <UiButton variant="secondary" size="sm" :aria-pressed="filters.domain === '' && filters.status === 'missing'"
            @click="setQueue('', 'missing')">{{ t('admin.translations.missing') }}</UiButton>
          <UiButton variant="secondary" size="sm" :aria-pressed="filters.domain === 'enums' && filters.status === 'missing'"
            data-test="translation-enums" @click="setQueue('enums', 'missing')">{{ t('admin.translations.missingEnums') }}</UiButton>
          <UiButton variant="secondary" size="sm" :aria-pressed="filters.status === 'needs_review'"
            @click="setQueue('', 'needs_review')">{{ t('admin.translations.reviewQueue') }}</UiButton>
        </div>
      </UiCard>

      <UiDataTable v-model:page="page" :columns="columns" :rows="workspace.data.value?.data ?? []" row-key="key"
        :caption="t('navigation.admin.translations')" :last-page="workspace.data.value?.meta.last_page ?? 1"
        :total="workspace.data.value?.meta.total ?? null" :loading="workspace.isFetching.value"
        :error="workspace.error.value ? errorMessage(workspace.error.value) : ''" :empty-title="t('admin.translations.empty')"
        :empty-message="t('admin.translations.emptyHelp')" @retry="workspace.refetch()">
        <template #cell-key="{ row }">
          <div class="space-y-1">
            <bdi class="block break-all font-medium">{{ row.key }}</bdi>
            <p class="text-xs text-secondary">{{ domainLabel(row.domain) }}</p>
          </div>
        </template>
        <template #cell-source_text="{ row }">
          <p lang="en" dir="auto" class="line-clamp-3 whitespace-pre-wrap wrap-anywhere">{{ row.source_text }}</p>
        </template>
        <template #cell-text="{ row }">
          <p v-if="row.text" :lang="row.locale" dir="auto" class="line-clamp-3 whitespace-pre-wrap wrap-anywhere">{{ row.text }}</p>
          <span v-else class="text-sm text-secondary">{{ t('admin.translations.noValue') }}</span>
        </template>
        <template #cell-status="{ row }">
          <UiBadge :variant="statusTone(row.status)">{{ statusLabel(row.status) }}</UiBadge>
        </template>
        <template #cell-actions="{ row }">
          <UiButton variant="secondary" size="sm" data-test="translation-open"
            :aria-label="t('admin.translations.openKey', undefined, { key: row.key })" @click="selected = row">
            {{ t('common.ui.open') }}
          </UiButton>
        </template>
      </UiDataTable>
    </template>

    <TranslationEditor v-if="selected" :row="selected" :languages="languages" @close="selected = null" @updated="update" @next="advance" />
    <TranslationImport v-if="importing && locale" :locale="locale" @close="importing = false" @imported="imported" />
  </section>
</template>
