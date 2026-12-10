<script setup>
import { FormField, FormInput, FormSelect } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import { ModerationStatus } from '@/generated/enums';
import { exportUsers as downloadUsers, listCatalog } from '@/modules/admin/api';
import { useLanguageStore } from '@/stores/language';
import { computed, reactive, ref, watch } from 'vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import AdminRecordDetail from '../components/AdminRecordDetail.vue';
import { useAuthStore } from '@/stores/auth';
import { useCopy } from '../../../localization/cabinets/admin';
import { catalogs, readableValue } from '../workbench';
import { useAdminQuery } from '../composables/useAdminQuery';
import { download } from '../download';

const copy = useCopy();
const props = defineProps({ page: { type: String, required: true } });
const auth = useAuthStore();
const language = useLanguageStore();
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
const fields = reactive({ search: '', status: '', moderation_status: '', role: '' });
const pagination = reactive({ page: 1, sort: undefined, direction: 'desc' });
const sort = computed(() => ({ key: pagination.sort, dir: pagination.direction }));
const selected = ref(null);
const exportVisible = ref(false);
const justification = ref('');
const exporting = ref(false);
const exportError = ref('');
const columns = computed(() => definition.value.detail
    ? [...definition.value.columns, { key: 'detail', labelKey: 'common.ui.details' }]
    : definition.value.columns);
const statusOptions = computed(() => enumChoices(statusGroups[props.page], definition.value.statuses));
const roleOptions = computed(() => enumChoices('cabinet', definition.value.roles));
const moderationOptions = computed(() => enumChoices('moderation_status', Object.values(ModerationStatus)));

function enumChoices(group, values = []) {
    return values.map((value) => ({ value, label: readableValue(group, value, language, group) }));
}

function displayValue(key, value) {
    const group = key === 'status' ? statusGroups[props.page] : {
        role: 'cabinet',
        verification_status: 'company_verification_status',
        moderation_status: 'moderation_status',
    }[key];
    return readableValue(key, value, language, group);
}

const { data, meta, loading, error, load } = useAdminQuery((signal) => listCatalog(definition.value.detail || `/${props.page}`, {
    params: Object.fromEntries(Object.entries({ ...fields, ...pagination }).filter(([, value]) => value !== '')),
    signal,
}));

function applyFilters() {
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
    selected.value = null;
    load();
}

async function exportUsers() {
    exporting.value = true;
    exportError.value = '';
    try {
        download(await downloadUsers({ justification: justification.value }, { responseType: 'blob' }), 'jobboard-users.csv');
        exportVisible.value = false;
        justification.value = '';
    } catch (failure) {
        exportError.value = await mediaError(failure);
    } finally {
        exporting.value = false;
    }
}

async function mediaError(failure) {
    try {
        return JSON.parse(await failure.response?.data?.text()).message;
    } catch {
        return uiText('admin.record.feedback.exportFailed');
    }
}

watch(() => props.page, () => {
    fields.search = '';
    fields.status = definition.value.preset ?? '';
    fields.moderation_status = '';
    fields.role = '';
    pagination.sort = undefined;
    pagination.direction = 'desc';
    exportVisible.value = false;
    applyFilters();
}, { immediate: true });

</script>

<template>
  <section class="space-y-4">
    <PageHeader :title="copy.pages[page].title" :description="copy.pages[page].description">
      <template v-if="page === 'users' && auth.can('admin.users.export')" #actions>
        <UiButton variant="secondary" :aria-expanded="exportVisible" @click="exportVisible = !exportVisible">{{ uiText('admin.ui.export-csv') }}</UiButton>
      </template>
    </PageHeader>

    <form v-if="exportVisible" class="ui-surface flex flex-wrap items-end gap-3 p-4" @submit.prevent="exportUsers">
      <label class="w-full min-w-0 text-sm font-medium sm:flex-1">{{ uiText('admin.ui.export-justification') }}
        <input v-model.trim="justification" required minlength="10" maxlength="500" class="form-control mt-1" />
      </label>
      <UiButton type="submit" :disabled="exporting">{{ uiText('admin.ui.download-catalog') }}</UiButton>
      <p v-if="exportError" role="alert" class="w-full text-sm text-danger">{{ exportError }}</p>
    </form>

    <form v-if="definition.search || definition.statuses" class="ui-surface flex flex-wrap items-end gap-3 p-4" :aria-label="uiText('admin.ui.catalog-filters')" @submit.prevent="applyFilters">
      <FormField v-if="definition.search" :label="uiText('common.ui.search')" class="w-full min-w-0 sm:flex-1">
        <FormInput v-model.trim="fields.search" type="search" maxlength="255" />
      </FormField>
      <FormField v-if="definition.statuses" :label="uiText('common.ui.status')">
        <FormSelect v-model="fields.status" :options="statusOptions" :placeholder="uiText('common.ui.all-statuses')" />
      </FormField>
      <FormField v-if="definition.roles" :label="uiText('common.ui.role')">
        <FormSelect v-model="fields.role" :options="roleOptions" :placeholder="uiText('admin.ui.all-roles')" />
      </FormField>
      <FormField v-if="page === 'jobs'" :label="uiText('navigation.admin.moderation')">
        <FormSelect v-model="fields.moderation_status" :options="moderationOptions" :placeholder="uiText('admin.ui.all-decisions')" />
      </FormField>
      <UiButton type="submit">{{ uiText('common.ui.apply-filters') }}</UiButton>
    </form>

    <UiDataTable :columns="columns" :rows="data ?? []" :caption="copy.pages[page].title" :loading="loading" :error="error"
      :page="meta?.current_page ?? 1" :last-page="meta?.last_page ?? 1" :total="meta?.total ?? null" :sort="sort"
      @retry="load" @sort="applySort" @update:page="showPage">
      <template v-for="column in definition.columns" :key="column.key" #[`cell-${column.key}`]="{ value }">{{ displayValue(column.key, value) }}</template>
      <template #cell-detail="{ row }">
        <UiButton type="button" variant="secondary" size="sm" :aria-expanded="selected?.id === row.id" @click="selected = selected?.id === row.id ? null : row">{{ uiText('common.ui.open') }}</UiButton>
      </template>
    </UiDataTable>

    <AdminRecordDetail v-if="selected" :key="`${page}-${selected.id}`" :path="definition.detail" :row="selected" @close="selected = null" @updated="load" />
  </section>
</template>
