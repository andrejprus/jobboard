<script setup lang="ts">
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import TranslationExcerpt from '../components/TranslationExcerpt.vue';
import TranslationSearchField from '../components/TranslationSearchField.vue';
import TranslationCoverage from '../components/TranslationCoverage.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, defineAsyncComponent, onScopeDispose, reactive, ref, watch } from 'vue';
import { useQuery, useQueryClient } from '@tanstack/vue-query';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { errorMessage } from '@/localization/apiErrors';
import { TranslationDomain, TranslationPermission, TranslationStatus, TranslationTransition, translationTransitions } from '@/generated/enums';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormCheckboxGroup from '@/components/forms/FormCheckboxGroup.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { workspaceApi } from '../translation-workspace/api';
import type { BulkTransition, TranslationRow } from '../translation-workspace/api';
import { batchLabels, eligible, statusCodes, statusTone } from '../translation-workspace/presentation';

const TranslationEditor = defineAsyncComponent(() => import('../translation-workspace/TranslationEditor.vue'));
const TranslationImport = defineAsyncComponent(() => import('../translation-workspace/TranslationImport.vue'));
const TranslationExport = defineAsyncComponent(() => import('../translation-workspace/TranslationExport.vue'));
const TranslationMachine = defineAsyncComponent(() => import('../translation-workspace/TranslationMachine.vue'));
const TranslationAudit = defineAsyncComponent(() => import('../translation-workspace/TranslationAudit.vue'));
const TranslationProviderSettings = defineAsyncComponent(() => import('../translation-workspace/TranslationProviderSettings.vue'));
const EnumTranslationTree = defineAsyncComponent(() => import('../translation-workspace/EnumTranslationTree.vue'));

const auth = useAuthStore();
const language = useLanguageStore();
const queryClient = useQueryClient();
const { text: t } = language;
const locale = ref('');
const page = ref(1);
const search = ref('');
const filters = reactive({ q: '', domain: '', group: '', status: '' });
const selected = ref<TranslationRow | null>(null);
const importing = ref(false);
const exporting = ref(false);
const machine = ref(false);
const audit = ref(false);
const providerSettings = ref(false);
const enumTreeOpen = ref(false);
const enumEditorKey = ref('');
const selectedKeys = ref<string[]>([]);
const bulkConfirmation = ref<{
    action: BulkTransition;
    locale: string;
    items: { key: string; expected_revision: number }[];
} | null>(null);
const bulkWorking = ref(false);
const result = ref('');
const failure = ref('');
const cancellation = new AbortController();
const userId = computed(() => (auth.user as { id: number } | null)?.id);
const rootKey = computed(() => ['admin', userId.value, language.current, 'translation-workspace'] as const);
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
const translation = (row: unknown) => row as TranslationRow;
const searchPhrases = computed(() => {
    if (workspace.isFetching.value || workspace.error.value) return [];
    const rows = workspace.data.value?.data ?? [];
    return (['source_text', 'text'] as const).flatMap(field => {
        const group = t(field === 'text' ? 'admin.translations.target' : 'admin.translations.source');
        return rows.flatMap(row => {
            const value = row[field]?.trim();
            return value && !/[\r\n]/u.test(value) ? [{ value, group, icon: 'languages' }] : [];
        });
    });
});
const count = (value: number) => formatNumber(value, undefined, language.current);
const statusLabel = (value: TranslationStatus) => t(`enums.translation_status.${value}.label`, value);
const domainLabel = (value: string) => t(`admin.translations.domain.${value}`, value);
const languageNames = computed(() => new Map<string, string>(language.languages.map(({ code, native_name, name }) => [
    code, name || native_name || code,
])));
const options = computed(() => languages.value.map(({ code, name }) => ({
    value: code, label: languageNames.value.get(code) ?? name,
})));
const domainOptions = computed(() => [
    { value: '', label: t('admin.translations.allDomains') },
    ...Object.keys(current.value?.coverage ?? {}).map((value) => ({ value, label: domainLabel(value) })),
]);
const groupLabelKeys: Readonly<Record<string, string>> = {
    admin: 'admin.translations.groups.admin',
    admin_validation: 'admin.translations.domain.validation',
    api_errors: 'admin.translations.groups.errors',
    applications: 'navigation.admin.applications',
    auth: 'admin.translations.groups.auth',
    candidate: 'common.ui.candidate',
    candidate_search: 'admin.translations.groups.candidate_search',
    career_validation: 'admin.translations.domain.validation',
    common: 'admin.translations.groups.common',
    company: 'navigation.admin.companies',
    components: 'admin.translations.groups.components',
    dashboard: 'navigation.admin.dashboard',
    documents: 'admin.translations.domain.documents',
    editor: 'admin.translations.groups.editor',
    emails: 'admin.translations.domain.emails',
    employer: 'common.ui.employer',
    enums: 'admin.translations.domain.enums',
    errors: 'admin.translations.groups.errors',
    geography: 'navigation.admin.geography',
    home: 'navigation.public.home',
    identity: 'admin.translations.groups.identity',
    interviews: 'navigation.employer.interviews',
    jobForm: 'admin.translations.groups.jobForm',
    jobboard_messages: 'admin.translations.groups.jobboard_messages',
    jobboard_validation: 'admin.translations.domain.validation',
    jobs: 'navigation.employer.jobs',
    messages: 'navigation.candidate.messages',
    navigation: 'admin.translations.groups.navigation',
    notifications: 'navigation.notifications',
    offers: 'navigation.candidate.offers',
    pagination: 'admin.translations.groups.pagination',
    passwords: 'admin.translations.groups.passwords',
    public: 'admin.translations.groups.public',
    recruitment_offers: 'navigation.candidate.offers',
    recruitment_validation: 'admin.translations.domain.validation',
    reports: 'navigation.employer.reports',
    resumes: 'admin.translations.groups.resumes',
    seo: 'admin.translations.domain.seo',
    settings: 'navigation.admin.settings',
    translations: 'navigation.admin.translations',
    validation: 'admin.translations.domain.validation',
    vendor: 'admin.translations.domain.vendor',
};
const groupOptions = computed(() => [
    { value: '', label: t('admin.translations.allGroups') },
    ...(summary.value?.groups ?? []).map((value) => {
        const label = Object.hasOwn(groupLabelKeys, value) ? t(groupLabelKeys[value]) : undefined;
        return { value, label: label ? `${label} (${value})` : value };
    }),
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
const canSeeEnums = computed(() => Boolean(current.value?.coverage?.[TranslationDomain.Enums]));
const allowedBatchActions = computed(() => (Object.keys(batchLabels) as BulkTransition[]).filter((action) => auth.can(translationTransitions[action].permission)));
const canSelectForMachine = (row: TranslationRow) => auth.can(TranslationPermission.MachineTranslate)
    && (row.status === TranslationStatus.Missing || row.status === TranslationStatus.Outdated);
const eligibleRows = computed(() => (workspace.data.value?.data ?? []).filter(row =>
    allowedBatchActions.value.some(action => eligible(row, action)) || canSelectForMachine(row)));
const eligibleKeys = computed(() => eligibleRows.value.map(({ key }) => key));
const selectionLocked = computed(() => bulkWorking.value || workspace.isFetching.value || Boolean(workspace.error.value));
const selectedRows = computed(() => eligibleRows.value.filter(({ key }) => selectedKeys.value.includes(key)));
const selectionCount = computed(() => selectedRows.value.length);
const availableBatchActions = computed(() => allowedBatchActions.value.filter((action) => selectedRows.value.every((row) => eligible(row, action))));
const incompatibleSelection = computed(() => !availableBatchActions.value.length && !selectedRows.value.every(canSelectForMachine));
const batchCurrent = computed(() => {
    const batch = bulkConfirmation.value;
    if (!batch || batch.locale !== locale.value || !availableBatchActions.value.includes(batch.action)
        || batch.items.length !== selectionCount.value) return false;
    const revisions = new Map(selectedRows.value.map(row => [row.key, row.revision]));
    return batch.items.every(item => revisions.get(item.key) === item.expected_revision);
});

watch(languages, (items) => {
    if (!items.some(({ code }) => code === locale.value)) {
        locale.value = items.find(({ is_default }) => is_default)?.code ?? items[0]?.code ?? '';
    }
}, { immediate: true });
watch(current, (item) => {
    if (item && filters.domain && !item.coverage?.[filters.domain]) filters.domain = '';
});
watch([locale, () => filters.domain, () => filters.group, () => filters.status, () => filters.q], () => {
    page.value = 1;
    selectedKeys.value = [];
}, { flush: 'sync' });
watch([page, userId], () => { selectedKeys.value = []; }, { flush: 'sync' });
watch(eligibleKeys, (keys) => {
    if (selectedKeys.value.length) selectedKeys.value = selectedKeys.value.filter(key => keys.includes(key));
});
watch([batchCurrent, bulkWorking], ([valid, working]) => {
    if (!valid && !working) bulkConfirmation.value = null;
});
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
function advance() {
    const rows = workspace.data.value?.data ?? [];
    const index = rows.findIndex(({ key }) => key === selected.value?.key);
    selected.value = index >= 0 ? (rows[index + 1] ?? null) : null;
}
function refreshWorkspace() {
    void workspace.refetch();
    void overview.refetch();
    void queryClient.invalidateQueries({ queryKey: [...rootKey.value, 'enum-cases'] });
}
function update(publicChanged: boolean) {
    refreshWorkspace();
    if (publicChanged) void language.refresh();
}
function requestBatch(action: BulkTransition) {
    if (selectionLocked.value || !selectionCount.value || !availableBatchActions.value.includes(action)) return;
    failure.value = '';
    bulkConfirmation.value = {
        action, locale: locale.value, items: selectedRows.value.map(({ key, revision }) => ({ key, expected_revision: revision })),
    };
}

async function applyBatch() {
    const batch = bulkConfirmation.value;
    if (!batch || selectionLocked.value || !batchCurrent.value) return;
    const { action, items } = batch;
    bulkWorking.value = true;
    result.value = '';
    failure.value = '';
    try {
        await workspaceApi.bulk(batch.locale, action, items, { signal: cancellation.signal });
        if (cancellation.signal.aborted) return;
        result.value = t('admin.translations.batchSaved', undefined, { count: count(items.length) });
        bulkConfirmation.value = null;
        selectedKeys.value = [];
        refreshWorkspace();
        if (action === TranslationTransition.Publish || action === TranslationTransition.Reset) void language.refresh();
    } catch (problem) {
        if (!cancellation.signal.aborted) failure.value = errorMessage(problem);
    } finally {
        bulkWorking.value = false;
    }
}
function imported(amount: number) {
    importing.value = false;
    result.value = t('admin.translations.imported', undefined, { count: count(amount) });
    refreshWorkspace();
}
async function openEnumEditor(key: string) {
    if (enumEditorKey.value || !locale.value) return;
    failure.value = '';
    enumEditorKey.value = key;
    const code = locale.value;
    try {
        const { data } = await workspaceApi.rows({ locale: code, domain: TranslationDomain.Enums, q: key, per_page: 30 }, cancellation.signal);
        if (cancellation.signal.aborted || code !== locale.value) return;
        const row = data.find((item) => item.key === key);
        if (row) selected.value = row;
        else failure.value = t('admin.translations.empty');
    } catch (problem) {
        if (!cancellation.signal.aborted && code === locale.value) failure.value = errorMessage(problem);
    } finally {
        enumEditorKey.value = '';
    }
}
</script>

<template>
  <UiRegion as="section" class="min-w-0 space-y-5">
    <AdminPageHeader :title="t('navigation.admin.translations')" :description="t('admin.translations.description')">
      <template #actions>
        <UiButton icon="audit" v-if="auth.can(TranslationPermission.View)" variant="secondary" :disabled="!locale" @click="audit = true">
          {{ t('admin.translations.audit') }}
        </UiButton>
        <UiButton v-if="auth.can(TranslationPermission.ManageProviders)" variant="secondary" @click="providerSettings = true">
          <template #leading><UiIcon name="settings" /></template>
          {{ t('admin.translations.providerSettings') }}
        </UiButton>
        <UiButton v-if="auth.can(TranslationPermission.ManageLanguages)" variant="secondary" :to="{ name: 'admin.languages' }">
          <template #leading><UiIcon name="languages" /></template>
          {{ t('navigation.admin.languages') }}
        </UiButton>
        <UiButton v-if="auth.can(TranslationPermission.Import)" variant="secondary" :disabled="!locale" @click="importing = true">
          <template #leading><UiIcon name="upload" /></template>
          {{ t('admin.translations.import') }}
        </UiButton>
        <UiButton v-if="auth.can(TranslationPermission.Export)" variant="secondary" :disabled="!locale" @click="exporting = true">
          <template #leading><UiIcon name="download" /></template>
          {{ t('admin.translations.export') }}
        </UiButton>
        <UiButton v-if="auth.can(TranslationPermission.MachineTranslate)" variant="secondary" :disabled="!locale" @click="machine = true">
          <template #leading><UiIcon name="languages" /></template>
          {{ t('admin.translations.machine.title') }}
        </UiButton>
      </template>
    </AdminPageHeader>

    <UiAlert v-if="result" variant="success" :message="result" announce />
    <UiAlert v-if="failure" variant="danger" :message="failure" announce />

    <StateBlock v-if="overview.isPending.value" state="loading" />
    <StateBlock v-else-if="overview.error.value" state="error" :message="errorMessage(overview.error.value)"
      :action-label="t('common.retry')" @action="overview.refetch()" />
    <StateBlock v-else-if="!languages.length" :title="t('admin.translations.noLanguages')" />
    <template v-else>
      <TranslationCoverage v-if="summary" v-model:locale="locale" :summary="summary" :current="current"
        :domain-label="domainLabel" />

      <UiCard as="section" :aria-label="t('admin.ui.catalog-filters')">
        <UiForm validation-route="audience.admin.translation-workspace.index" class="space-y-3" @submit="filterSearch">
          <UiRegion class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <FormField name="locale" icon="languages" id="translation-language" :label="t('candidate.settings.language')">
              <FormSelect v-model="locale" flag-kind="language" :options="options" />
            </FormField>
            <FormField name="domain" icon="link" id="translation-domain" :label="t('admin.translations.domainLabel')">
              <FormSelect v-model="filters.domain" :options="domainOptions" />
            </FormField>
            <FormField name="group" icon="category" id="translation-group" :label="t('admin.translations.group')">
              <FormSelect v-model="filters.group" :options="groupOptions" />
            </FormField>
            <FormField name="status" icon="verification" id="translation-status" :label="t('common.ui.status')">
              <FormSelect v-model="filters.status" :options="statusOptions" />
            </FormField>
          </UiRegion>
          <TranslationSearchField id="translation-search" v-model="search" :label="t('admin.translations.search')"
            :suggestions="searchPhrases" :pending="workspace.isFetching.value"
            :context-key="[...rootKey, locale, filters.domain, filters.group, filters.status, page].join('/')"
            :maxlength="160" clearable @clear="setQueue()" />
        </UiForm>
        <UiRegion class="mt-4 flex flex-wrap gap-2">
          <UiButton icon="warning" variant="secondary" size="sm" :aria-pressed="filters.domain === '' && filters.status === TranslationStatus.Missing"
            @click="setQueue('', TranslationStatus.Missing)">{{ t('admin.translations.missing') }}</UiButton>
          <UiButton icon="enums" v-if="canSeeEnums" variant="secondary" size="sm" :aria-expanded="enumTreeOpen" aria-controls="translation-enum-tree"
            @click="enumTreeOpen = !enumTreeOpen">{{ t('admin.translations.allEnums') }}</UiButton>
          <UiButton icon="warning" v-if="canSeeEnums" variant="secondary" size="sm" :aria-pressed="filters.domain === TranslationDomain.Enums && filters.status === TranslationStatus.Missing"
            data-test="translation-enums" @click="setQueue(TranslationDomain.Enums, TranslationStatus.Missing)">{{ t('admin.translations.missingEnums') }}</UiButton>
          <UiButton icon="audit" variant="secondary" size="sm" :aria-pressed="filters.status === TranslationStatus.NeedsReview"
            @click="setQueue('', TranslationStatus.NeedsReview)">{{ t('admin.translations.reviewQueue') }}</UiButton>
        </UiRegion>
      </UiCard>

      <UiRegion as="section" v-if="canSeeEnums" id="translation-enum-tree" :aria-label="t('admin.translations.allEnums')">
        <UiCard v-if="enumTreeOpen">
          <EnumTranslationTree :locale="locale" :scope="rootKey" :loading-key="enumEditorKey" @edit="openEnumEditor" />
        </UiCard>
      </UiRegion>

      <UiCard v-if="eligibleKeys.length" as="section" :aria-label="t('admin.translations.bulkActions')">
        <UiRegion class="ui-cluster gap-3">
          <FormCheckboxGroup icon="languages" id="translation-select-page" aria-controls="translation-entries" v-model="selectedKeys" :values="eligibleKeys"
            :label="t('navigation.admin.translations')" :all-label="t('admin.translations.selectPage')" :disabled="selectionLocked" />
          <UiText inherit v-if="selectionCount" class="text-sm text-secondary" role="status">
            {{ t('admin.translations.selected', undefined, { count: count(selectionCount) }) }}
          </UiText>
          <template v-if="selectionCount">
            <UiButton icon="settings" v-for="action in availableBatchActions" :key="action" variant="secondary" size="sm" :disabled="selectionLocked"
              aria-haspopup="dialog" @click="requestBatch(action)">{{ t(batchLabels[action]) }}</UiButton>
            <UiText inherit v-if="incompatibleSelection" class="text-sm text-secondary">{{ t('admin.translations.incompatibleSelection') }}</UiText>
          </template>
        </UiRegion>
      </UiCard>

      <UiDataTable id="translation-entries" table-key="admin.translation-workspace" v-model:page="page" :columns="columns" :rows="workspace.data.value?.data ?? []" row-key="key"
        :caption="t('navigation.admin.translations')" :last-page="workspace.data.value?.meta.last_page ?? 1"
        :total="workspace.data.value?.meta.total" :loading="workspace.isFetching.value"
        :error="workspace.error.value ? errorMessage(workspace.error.value) : ''" :empty-title="t('admin.translations.empty')"
        :empty-message="t('admin.translations.emptyHelp')" @retry="workspace.refetch()">
        <template #cell-key="{ row }">
          <UiRegion class="space-y-1">
            <FormCheckbox icon="languages" v-if="eligibleKeys.length" :id="`translation-select-${translation(row).key}`"
              v-model="selectedKeys" :value="translation(row).key" :disabled="selectionLocked || !eligibleKeys.includes(translation(row).key)"
              :aria-label="t('admin.translations.selectKey', undefined, { key: translation(row).key })">
              <UiText as="bdi" inherit class="break-all font-medium">{{ translation(row).key }}</UiText>
            </FormCheckbox>
            <UiText as="bdi" inherit v-else class="block break-all font-medium">{{ translation(row).key }}</UiText>
            <UiText inherit class="text-xs text-secondary">{{ domainLabel(translation(row).domain) }}</UiText>
          </UiRegion>
        </template>
        <template #cell-source_text="{ row }">
          <UiText inherit :lang="translation(row).source_locale ?? 'en'" dir="auto" class="line-clamp-3 whitespace-pre-wrap wrap-anywhere">{{ translation(row).source_text }}</UiText>
        </template>
        <template #cell-text="{ row }">
          <TranslationExcerpt :text="translation(row).text" :locale="translation(row).locale" inline-empty />
        </template>
        <template #cell-status="{ row }">
          <UiBadge :variant="statusTone(translation(row).status)">{{ statusLabel(translation(row).status) }}</UiBadge>
        </template>
        <template #cell-actions="{ row }">
          <UiButton icon="view" variant="secondary" size="sm" data-test="translation-open"
            :aria-label="t('admin.translations.openKey', undefined, { key: translation(row).key })" @click="selected = translation(row)">
            {{ t('common.ui.open') }}
          </UiButton>
        </template>
      </UiDataTable>
    </template>

    <TranslationEditor v-if="selected" :row="selected" :languages="languages" @close="selected = null" @updated="update" @next="advance" />
    <TranslationImport v-if="importing && locale" :locale="locale" @close="importing = false" @imported="imported" />
    <TranslationExport v-if="exporting && locale" :locale="locale" :groups="summary?.groups ?? []" @close="exporting = false" />
    <TranslationMachine v-if="machine && locale" :locale="locale" :group="filters.group" :domain="filters.domain" :selected-keys="selectedKeys"
      @close="machine = false" @updated="refreshWorkspace" />
    <TranslationAudit v-if="audit && locale" :locale="locale" :domain="filters.domain" @close="audit = false" />
    <TranslationProviderSettings v-if="providerSettings" @close="providerSettings = false" />
    <UiConfirmDialog v-if="bulkConfirmation" open :title="t(batchLabels[bulkConfirmation.action])"
      :description="[current?.name, t('admin.translations.batchDescription', undefined, { count: count(bulkConfirmation.items.length) })].filter(Boolean).join(' · ')"
      :error="failure" :loading="bulkWorking" :disabled="selectionLocked || !batchCurrent"
      :close-on-confirm="false" @confirm="applyBatch" @cancel="bulkConfirmation = null" />
  </UiRegion>
</template>
