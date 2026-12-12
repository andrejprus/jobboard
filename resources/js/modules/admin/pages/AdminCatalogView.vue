<script setup>
import TaxonomyContext from '../components/TaxonomyContext.vue';
import * as apiRoutes from '@/generated/apiRoutes';

import UiForm from '@/components/forms/UiForm.vue';
import CompanyQualityPanel from '../components/CompanyQualityPanel.vue';
import { CompanyStatus } from '@/generated/enums';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { FormField, FormInput, FormSelect } from '@/components/forms';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { formatNumber } from '@/localization/format';
import UiButton from '@/components/ui/UiButton.vue';
import { ModerationStatus } from '@/generated/enums';
import { exportUsers as downloadUsers, listCatalog } from '@/modules/admin/api';
import { useLanguageStore } from '@/stores/language';
import { computed, onScopeDispose, reactive, ref, watch } from 'vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import AdminRecordDetail from '../components/AdminRecordDetail.vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useCopy } from '../../../localization/cabinets/admin';
import { catalogs, readableValue } from '../workbench';
import { useAdminQuery } from '../composables/useAdminQuery';
import { download } from '../download';

const copy = useCopy();
const props = defineProps({ page: { type: String, required: true } });
const auth = useAuthStore();
const language = useLanguageStore();
const route = useRoute();
const referenceId = computed(() => {
    const key = route?.query?.reference_id;
    return ['jobs', 'candidates', 'audit-log'].includes(props.page) && typeof key === 'string'
        && /^[1-9]\d*$/.test(key) && Number.isSafeInteger(Number(key)) ? Number(key) : undefined;
});
const { text: uiText } = language;
const statusGroups = {
    users: 'account_status',
    candidates: 'candidate_admin_status',
    companies: 'company_verification_status',
    verification: 'company_verification_status',
    jobs: 'job_lifecycle',
    applications: 'application_status',
    moderation: 'report_status',
};
const definition = computed(() => props.page === 'verification' ? { ...catalogs.companies, ...catalogs.verification } : catalogs[props.page]);
const pagination = reactive({ page: 1, sort: undefined, direction: 'desc' });
const sort = computed(() => ({ key: pagination.sort, dir: pagination.direction }));
const selected = ref(null);
const showCompanyQuality = ref(false);
const applied = ref({});
const selectedIds = ref([]);
const canExport = computed(() => props.page === 'users' && auth.can('admin.users.export'));
const tableQuery = computed(() => ({
    search: definition.value.search ? applied.value.search : undefined,
    filters: { status: applied.value.status, role: applied.value.role, moderation_status: applied.value.moderation_status, company_status: applied.value.company_status },
}));
const exportSelection = ref(null);
const exportDescription = computed(() => {
    if (!exportSelection.value) return '';
    const count = formatNumber(exportSelection.value.count, undefined, language.current);
    return exportSelection.value.ids
        ? uiText('components.table.selected', undefined, { count })
        : uiText('components.table.total', undefined, { total: count });
});
const countingExport = ref(false);
let countRequest;
const justification = ref('');
const exporting = ref(false);
const exportError = ref('');
const columns = computed(() => definition.value.detail
    ? [...definition.value.columns, { key: 'detail', labelKey: 'common.ui.details' }]
    : definition.value.columns);
const statusOptions = computed(() => enumChoices(statusGroups[props.page], definition.value.statuses));
const companyStatusOptions = computed(() => enumChoices('company_status', Object.values(CompanyStatus)));
const roleOptions = computed(() => enumChoices('cabinet', definition.value.roles));
const moderationOptions = computed(() => enumChoices('moderation_status', Object.values(ModerationStatus)));
const rowLabel = (row) => row.name ?? row.title ?? row.id;

function enumChoices(group, values = []) {
    return values.map((value) => ({ value, label: readableValue(group, value, language, group) }));
}

function displayValue(key, value) {
    const group = key === 'status' ? statusGroups[props.page] : undefined;
    return readableValue(key, value, language, group);
}

const { data, meta, loading, error, errorState, load } = useAdminQuery((signal) => listCatalog(definition.value.list(), {
    params: Object.fromEntries(Object.entries({ ...applied.value, ...pagination, reference_id: referenceId.value }).filter(([, value]) => value !== '')),
    signal,
}));

function applyQuery({ search, filters }) {
    applied.value = { search: search ?? '', ...filters };
    applyFilters();
}

function applyFilters() {
    selectedIds.value = [];
    exportSelection.value = null;
    pagination.page = 1;
    selected.value = null;
    load();
}

function applySort({ key, dir }) {
    pagination.sort = key;
    pagination.direction = dir;
    applyFilters();
}

function showPage(page) {
    pagination.page = page;
    selectedIds.value = [];
    exportSelection.value = null;
    selected.value = null;
    load();
}

function openExport(selection) {
    justification.value = '';
    exportError.value = '';
    exportSelection.value = selection;
}

async function confirmCatalogExport() {
    if (countingExport.value || !canExport.value) return;
    const active = countRequest = new AbortController();
    countingExport.value = true;
    exportError.value = '';
    try {
        const { meta: catalog } = await listCatalog(apiRoutes.audienceAdminUsersIndex(), { params: { per_page: 1 }, signal: active.signal });
        if (!active.signal.aborted && canExport.value && Number.isInteger(catalog?.total)) {
            openExport({ count: catalog.total, title: 'admin.ui.export-csv' });
        }
    } catch (failure) {
        if (!active.signal.aborted) exportError.value = await mediaError(failure);
    } finally {
        if (active === countRequest) countingExport.value = false;
    }
}

async function exportUsers() {
    if (!canExport.value || exporting.value || !exportSelection.value) return;
    const { ids } = exportSelection.value;
    exporting.value = true;
    exportError.value = '';
    try {
        download(await downloadUsers({ justification: justification.value, ...(ids ? { ids } : {}) }, { responseType: 'blob' }), 'jobboard-users.csv');
        exportSelection.value = null;
        selectedIds.value = [];
    } catch (failure) {
        exportError.value = await mediaError(failure);
    } finally {
        exporting.value = false;
    }
}

function cancelExport() {
    if (!exporting.value) {
        exportSelection.value = null;
        exportError.value = '';
    }
}

function cancelExportCount() {
    countRequest?.abort();
    countRequest = undefined;
    countingExport.value = false;
}
onScopeDispose(cancelExportCount);
watch(canExport, (allowed) => {
    if (!allowed) {
        cancelExportCount();
        cancelExport();
    }
});

async function mediaError(failure) {
    try {
        return JSON.parse(await failure.response?.data?.text()).message;
    } catch {
        return uiText('admin.record.feedback.exportFailed');
    }
}

watch([() => props.page, referenceId], () => {
    pagination.sort = undefined;
    pagination.direction = 'desc';
    cancelExportCount();
    applyQuery({ search: '', filters: { status: definition.value.preset ?? '', moderation_status: '', role: '' } });
}, { immediate: true });

</script>

<template>
  <section class="space-y-4">
    <PageHeader :title="copy.pages[page].title" :description="copy.pages[page].description">
      <template v-if="canExport || page === 'companies'" #actions>
        <UiButton v-if="canExport" icon="export" variant="secondary" :loading="countingExport" @click="confirmCatalogExport">{{ uiText('admin.ui.export-csv') }}</UiButton>
        <UiButton v-if="page === 'companies'" icon="audit" variant="secondary" :aria-expanded="showCompanyQuality" @click="showCompanyQuality = !showCompanyQuality">
          {{ uiText('company.management.quality') }}
        </UiButton>
      </template>
    </PageHeader>
    <TaxonomyContext v-if="referenceId" :entry="referenceId" :catalog="page" />
    <CompanyQualityPanel v-if="page === 'companies' && showCompanyQuality" />

    <UiModal v-if="exportSelection" open :title="uiText(exportSelection.title)" :busy="exporting" :close-on-backdrop="false"
      :description="exportDescription"
      @close="cancelExport">
      <UiForm validation-route="audience.admin.users.export" class="space-y-4" @submit="exportUsers">
        <FormField name="justification" icon="document" :label="uiText('admin.ui.export-justification')" required>
          <FormInput v-model.trim="justification" minlength="10" maxlength="500" :disabled="exporting" />
        </FormField>
        <p v-if="exportError" role="alert" class="text-sm text-danger">{{ exportError }}</p>
        <div class="flex flex-wrap justify-end gap-2">
          <UiButton icon="close" variant="secondary" data-autofocus :disabled="exporting" @click="cancelExport">{{ uiText('editor.cancel') }}</UiButton>
          <UiButton icon="download" type="submit" :loading="exporting" :disabled="justification.length < 10 || !exportSelection.count">{{ uiText('admin.ui.download-catalog') }}</UiButton>
        </div>
      </UiForm>
    </UiModal>
    <p v-else-if="exportError" role="alert" class="text-sm text-danger">{{ exportError }}</p>

    <UiDataTable v-model:selected-ids="selectedIds" :table-key="`admin.catalog.${page}`" layout="auto"
      :columns="columns" :rows="data ?? []" :caption="copy.pages[page].title" :loading="loading" :error="error" :error-state="errorState"
      :query="definition.search || definition.statuses ? tableQuery : undefined" :selectable="canExport" :row-label="rowLabel"
      :page="meta?.current_page ?? 1" :page-size="meta?.per_page ?? 25" :last-page="meta?.last_page ?? 1" :total="meta?.total ?? null" :sort="sort"
      @apply-query="applyQuery" @retry="load" @sort="applySort" @update:page="showPage">
      <template v-if="definition.statuses" #primary-filter="{ filters, setFilter, disabled }">
        <FormField icon="verification" :label="uiText('common.ui.status')">
          <FormSearchActions>
            <FormSelect :model-value="filters.status" :options="statusOptions" :placeholder="uiText('common.ui.all-statuses')"
            :disabled="disabled" @update:model-value="setFilter('status', $event)" />
            <template v-if="!definition.search" #actions>
              <UiButton type="submit" icon="filters" :disabled="disabled">{{ uiText('common.ui.apply-filters') }}</UiButton>
            </template>
          </FormSearchActions>
        </FormField>
      </template>
      <template #filters="{ filters, setFilter, disabled }">
        <FormField icon="profile" v-if="definition.roles" :label="uiText('common.ui.role')">
          <FormSelect :model-value="filters.role" :options="roleOptions" :placeholder="uiText('admin.ui.all-roles')"
            :disabled="disabled" @update:model-value="setFilter('role', $event)" />
        </FormField>
        <FormField icon="companies" v-if="page === 'companies' || page === 'verification'" :label="uiText('company.management.companyStatus')">
          <FormSelect :model-value="filters.company_status" :options="companyStatusOptions" :placeholder="uiText('common.ui.all-statuses')"
            :disabled="disabled" @update:model-value="setFilter('company_status', $event)" />
        </FormField>
        <FormField icon="security" v-if="page === 'jobs'" :label="uiText('navigation.admin.moderation')">
          <FormSelect :model-value="filters.moderation_status" :options="moderationOptions" :placeholder="uiText('admin.ui.all-decisions')"
            :disabled="disabled" @update:model-value="setFilter('moderation_status', $event)" />
        </FormField>
      </template>
      <template v-if="canExport" #bulk="{ ids, count, disabled }">
        <UiButton icon="export" v-if="count" variant="secondary" :disabled="disabled || countingExport"
          @click="openExport({ ids: [...ids], count, title: 'admin.ui.export-selected' })">
          {{ uiText('admin.ui.export-selected') }}
        </UiButton>
      </template>
      <template v-for="column in definition.columns" :key="column.key" #[`cell-${column.key}`]="{ row, value }">
        <span v-if="page === 'users' && column.key === 'name'" class="flex items-center gap-2">
          <UiAvatar :name="row.name" :src="row.avatar_url" :size="32" decorative />
          <span class="min-w-0 wrap-anywhere">{{ displayValue(column.key, value) }}</span>
        </span>
        <span v-else-if="page === 'audit-log' && column.key === 'actor_id' && row.actor?.name" class="flex items-center gap-2">
          <UiAvatar :name="row.actor.name" :src="row.actor.avatar_url" :size="32" decorative />
          <span class="min-w-0 wrap-anywhere">
            {{ row.actor.name }}
            <span class="block text-xs text-secondary">{{ displayValue(column.key, value) }}</span>
          </span>
        </span>
        <template v-else>{{ displayValue(column.key, value) }}</template>
      </template>
      <template #cell-detail="{ row, disabled }">
        <UiButton icon="view" type="button" variant="secondary" size="sm" :disabled="disabled" :aria-expanded="selected?.id === row.id" @click="selected = selected?.id === row.id ? null : row">{{ uiText('common.ui.open') }}</UiButton>
      </template>
    </UiDataTable>

    <AdminRecordDetail v-if="selected" :key="`${page}-${selected.id}`" :path="definition.detail" :row="selected" @close="selected = null" @updated="load" />
  </section>
</template>
