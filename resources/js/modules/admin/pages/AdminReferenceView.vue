<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { FormCheckbox, FormInput, FormSelect } from '@/components/forms';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { createReferenceEntry, listReferenceEntries, listReferenceGroups, updateReferenceEntry } from '@/modules/admin/api';
import { computed, defineAsyncComponent, onMounted, reactive, ref, watch } from 'vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormIdentifierInput from '@/components/forms/FormIdentifierInput.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import { useLanguageStore } from '@/stores/language';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useCopy } from '../../../localization/cabinets/admin';
import { useAdminQuery } from '../composables/useAdminQuery';

const copy = useCopy();
const { text } = useGeographyLabels();
const language = useLanguageStore();
const { text: t } = language;
const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));
const IconPicker = defineAsyncComponent(() => import('@/components/icon-picker/IconPicker.vue'));
const OccupationLinksEditor = defineAsyncComponent(() => import('../components/OccupationLinksEditor.vue'));
const geographicKinds = ['countries', 'regions', 'cities'];
const readOnlyKinds = ['application_statuses', 'skill_synonyms'];
const companyKinds = [
    'legal_forms', 'business_models', 'ownership_types', 'benefit_categories', 'benefits', 'culture_attributes',
    'workplace_facilities', 'technology_categories', 'technologies', 'technology_specializations', 'social_platforms',
    'department_templates', 'hiring_stage_templates', 'company_certification_types',
];
const parentKinds = {
    subcategories: ['categories'], professions: ['categories', 'subcategories'],
    positions: ['categories', 'subcategories', 'professions'],
    industries: ['industries'], benefits: ['benefit_categories'],
    technologies: ['technology_categories'], technology_specializations: ['technologies'],
};
const kind = ref('categories');
const page = ref(1);
const record = ref(null);
const form = reactive({});
const error = ref('');
const fieldErrors = ref({});
const validation = useFieldValidation(fieldErrors);
const busy = ref(false);
const parentSearch = ref('');
const search = ref('');
const appliedSearch = ref('');
const parentQuery = ref('');
const parentLabel = ref('');
const editing = computed(() => record.value !== null);
const canEdit = computed(() => !readOnlyKinds.includes(kind.value));
const hasTaxonomyIcon = computed(() => ['categories', 'subcategories', 'professions', 'positions', 'industries', ...companyKinds].includes(kind.value));
const inheritedIcon = computed(() => !form.icon_code && form.parent_id === (record.value?.parent_id ?? null) ? record.value?.default_icon : null);
const allowedParents = computed(() => editing.value ? parentKinds[kind.value] ?? [] : []);
const parentSources = [...new Set(Object.values(parentKinds).flat())].map((source) => useReferenceOptions(
    () => allowedParents.value.includes(source) ? source : null,
    { locale: () => language.current, valueKey: 'registry_id', query: parentQuery, maxPages: 1 },
));
const registrationCountries = useReferenceOptions(() => editing.value && kind.value === 'legal_forms' ? 'countries' : null, { locale: () => language.current });
const pendingParentSearch = computed(() => parentSearch.value.trim() !== parentQuery.value);
const parentChoices = computed(() => pendingParentSearch.value ? []
    : parentSources.flatMap(({ options }) => options.value.filter(({ value }) => value != null && value !== record.value?.registry_id)));
const loadingParents = computed(() => pendingParentSearch.value || parentSources.some(({ loading }) => loading.value));
const parentError = computed(() => parentSources.some(({ error }) => error.value));
const filters = useAdminQuery((signal) => listReferenceGroups({ signal }));
const entries = useAdminQuery((signal) => listReferenceEntries(kind.value, { params: { page: page.value, q: appliedSearch.value || undefined }, signal }));
const columns = computed(() => [
    { key: 'id', labelKey: 'admin.ui.id' }, { key: 'code', labelKey: 'admin.ui.stable-code' }, { key: 'name', labelKey: 'common.recordName' },
    { key: 'sort_order', labelKey: 'admin.ui.order' }, { key: 'active', labelKey: 'common.ui.active' }, { key: 'registry_id', labelKey: 'admin.ui.registry-id' },
    ...(canEdit.value ? [{ key: 'edit', labelKey: 'common.ui.edit' }] : []),
]);
const synonymError = computed(() => fieldErrors.value.synonyms
    ?? Object.entries(fieldErrors.value).find(([field]) => field.startsWith('synonyms.'))?.[1]);
watch(parentSearch, (value, _, onCleanup) => {
    const timer = setTimeout(() => { parentQuery.value = value.trim(); }, 180);
    onCleanup(() => clearTimeout(timer));
});
watch(search, (value, _, onCleanup) => {
    const timer = setTimeout(() => {
        appliedSearch.value = value.trim();
        page.value = 1;
        entries.load();
    }, value ? 180 : 0);
    onCleanup(() => clearTimeout(timer));
});

const catalogLabel = (key) => t(`admin.references.kinds.${key}`, key);

function changeKind() {
    page.value = 1;
    record.value = null;
    entries.load();
}

function showPage(next) {
    page.value = next;
    entries.load();
}

function edit(entry = {}) {
    if (!canEdit.value) return;
    record.value = entry;
    error.value = '';
    fieldErrors.value = {};
    parentSearch.value = '';
    parentQuery.value = '';
    parentLabel.value = entry.parent_name ?? '';

    Object.assign(form, {
        name: entry.name ?? '', code: entry.code ?? '', description: entry.description_document ?? entry.description ?? '',
        sort_order: entry.sort_order ?? 0, parent_id: entry.parent_id == null ? null : Number(entry.parent_id),
        labels: JSON.stringify(entry.labels ?? {}, null, 2), active: entry.active ?? true,
        description_labels: JSON.stringify(entry.description_labels ?? {}, null, 2),
        synonyms: (entry.synonyms ?? []).join('\n'),
        icon_code: entry.icon_code ?? '', country_id: entry.country_id ?? null,
    });
}

function translationMap(text) {
    try {
        const value = JSON.parse(text);
        return value && typeof value === 'object' && !Array.isArray(value) ? value : null;
    } catch {
        return null;
    }
}

const referenceValues = computed(() => ({
    ...form,
    labels: translationMap(form.labels),
    description_labels: translationMap(form.description_labels),
    synonyms: (form.synonyms ?? '').split(/\r?\n/u).map((name) => name.trim()).filter(Boolean),
}));
const translationIssues = computed(() => Object.fromEntries(['labels', 'description_labels']
    .filter((key) => referenceValues.value[key] === null)
    .map((key) => [key, t('admin.references.invalidTranslationMap')])));

async function save() {
    error.value = '';
    fieldErrors.value = {};
    if (Object.keys(translationIssues.value).length) {
        fieldErrors.value = translationIssues.value;
        return;
    }
    const { labels, description_labels: descriptionLabels } = referenceValues.value;
    busy.value = true;
    try {
        const { code, description, description_labels, synonyms, icon_code, country_id, ...fields } = form;
        const content = typeof description === 'string' ? { description: description || null } : { description_document: description };
        const payload = { ...fields, ...content, labels, description_labels: descriptionLabels, ...(kind.value === 'legal_forms' ? { country_id } : {}) };
        if (hasTaxonomyIcon.value && icon_code !== (record.value.icon_code ?? '')) payload.icon_code = icon_code || null;
        if (kind.value === 'skills') payload.synonyms = referenceValues.value.synonyms;
        if (record.value.id) {
            await updateReferenceEntry(kind.value, record.value.id, payload);
        } else {
            await createReferenceEntry(kind.value, { ...payload, ...(code ? { code } : {}) });
        }
        record.value = null;
        await entries.load();
    } catch (failure) {
        fieldErrors.value = validationErrors(failure);
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

onMounted(() => { filters.load(); entries.load(); });
</script>

<template>
  <section class="space-y-4">
    <PageHeader :title="copy.pages.references.title" :description="copy.pages.references.description">
      <template #actions><UiButton icon="map" :to="{ name: 'admin.geography' }" variant="secondary">{{ text('title') }}</UiButton><UiButton icon="add" v-if="canEdit" type="button" @click="edit()">{{ t('admin.ui.add-entry') }}</UiButton></template>
    </PageHeader>
    <div class="grid gap-3 sm:grid-cols-2">
      <FormField icon="category" :label="t('admin.ui.reference-list')">
        <FormSelect v-model="kind" @change="changeKind">
          <template #options>
            <option v-for="item in (filters.data.value ?? ['categories']).filter((item) => !geographicKinds.includes(item))" :key="item" :value="item">{{ catalogLabel(item) }}</option>
          </template>
        </FormSelect>
      </FormField>
      <FormField icon="search" :label="t('common.fields.search')">
        <FormSearchInput v-model="search" :pending="entries.loading.value" maxlength="100" />
      </FormField>
    </div>
    <UiDataTable table-key="admin.reference" :columns="columns" :rows="entries.data.value ?? []" :caption="t('admin.ui.reference-entries')"
      :error="entries.error.value" :error-state="entries.errorState.value" :loading="entries.loading.value" :page="entries.meta.value?.current_page ?? 1"
      :last-page="entries.meta.value?.last_page ?? 1" :total="entries.meta.value?.total ?? null"
      @retry="entries.load" @update:page="showPage">
      <template #cell-name="{ row }">
        <span class="inline-flex items-center gap-2">
          <UiIcon v-if="row.icon" :name="row.icon" class="shrink-0 text-primary" />
          <UiFlagLabel v-if="kind === 'languages'" :locale="row.code" :label="row.labels?.[language.current] ?? row.name" />
          <span v-else>{{ row.labels?.[language.current] ?? row.name }}</span>
        </span>
      </template>
      <template #cell-active="{ value }">{{ t(value ? 'admin.references.active' : 'admin.references.inactive') }}</template>
      <template v-if="canEdit" #cell-edit="{ row }"><UiButton icon="edit" type="button" variant="secondary" size="sm" @click="edit(row)">{{ t('common.ui.edit') }}</UiButton></template>
    </UiDataTable>

    <UiForm :validation-route="record.id ? 'audience.admin.references.update' : 'audience.admin.references.store'" :validation-values="referenceValues" :validation-issues="translationIssues" v-if="editing" class="ui-surface grid gap-4 p-5 text-sm sm:grid-cols-2" @submit="save">
      <FormErrorSummary :errors="fieldErrors" focus-on-error class="sm:col-span-2" />
      <UiHeading as="h2" class="text-section-heading sm:col-span-2">{{ record.id ? t('admin.ui.edit-reference-entry') : t('admin.ui.new-reference-entry') }}</UiHeading>
      <FormField :label="t('common.recordName')" required name="name" :error="fieldErrors.name" :loading="busy">
        <FormInput v-model.trim="form.name" maxlength="150" />
      </FormField>
      <FormField :label="t('admin.ui.stable-code')" name="code" :error="fieldErrors.code" :loading="busy">
        <FormIdentifierInput v-model="form.code" :source="form.name" :readonly="!!record.id" :maxlength="80" pattern="[a-z0-9][a-z0-9_\-]*" :placeholder="t('admin.ui.generated-from-the-name')" />
      </FormField>
      <FormField :label="t('admin.ui.sort-order')" required name="sort_order" :error="fieldErrors.sort_order" :loading="busy">
        <FormInput v-model.number="form.sort_order" type="number" min="0" max="100000" />
      </FormField>
      <FormField v-if="kind === 'legal_forms'" name="country_id" required :label="t('company.management.registrationCountry')" :error="fieldErrors.country_id">
        <FormSelect v-model="form.country_id" :options="registrationCountries.options.value" flag-kind="country" />
      </FormField>
      <FormField icon="category" v-if="allowedParents.length" id="reference-parent" name="parent_id" :label="t('admin.references.parentEntry')" :error="fieldErrors.parent_id" :disabled="busy">
        <FormCombobox v-model="form.parent_id" :options="parentChoices" :selected-label="parentLabel" :filter="false"
          clearable maxlength="100" @search="parentSearch = $event" @select="parentLabel = $event.label" @clear="parentLabel = ''" />
        <p v-if="loadingParents" role="status" class="text-secondary">{{ t('components.loading') }}</p>
        <p v-if="parentError" role="alert" class="text-danger">{{ t('common.reference.unavailable') }}</p>
      </FormField>
      <FormField icon="category" v-if="hasTaxonomyIcon" id="reference-icon" name="icon_code" :label="t('icons.reference')" :error="fieldErrors.icon_code" :disabled="busy">
        <div class="flex min-w-0 items-center gap-2">
          <UiIcon v-if="inheritedIcon" :name="inheritedIcon" class="shrink-0 text-primary" />
          <IconPicker v-model="form.icon_code" :label="t('icons.picker.open')" :disabled="busy" />
        </div>
      </FormField>
      <FormField id="reference-description" name="description_document" :label="t('editor.referenceDescription')" class="sm:col-span-2"
        :error="fieldErrors.description_document ?? fieldErrors.description" :disabled="busy">
        <FormRichTextEditor v-model="form.description" format="json" />
      </FormField>
      <FormField icon="skills" v-if="kind === 'skills'" id="reference-synonyms" name="synonyms" :label="t('admin.references.skillSynonyms')"
        :description="t('admin.references.skillSynonymsHint')" :error="synonymError" :disabled="busy" class="sm:col-span-2">
        <FormTextarea v-model="form.synonyms" :rows="3" maxlength="3630" />
      </FormField>
      <FormField icon="settings" :label="t('admin.ui.localized-names-json')" required name="labels" :error="validation.messages('labels')" :loading="busy">
        <FormTextarea v-model="form.labels" rows="4" />
      </FormField>
      <FormField id="reference-description-labels" name="description_labels" :label="t('admin.references.localizedDescriptions')" :error="validation.messages('description_labels')" :disabled="busy">
        <FormTextarea v-model="form.description_labels" :rows="4" />
      </FormField>
      <FormField name="active" :error="fieldErrors.active" :loading="busy">
        <FormCheckbox icon="verification" v-model="form.active" :label="t('common.ui.active')" />
      </FormField>
      <div class="flex justify-end gap-2">
        <UiButton icon="close" type="button" variant="secondary" @click="record = null">{{ t('editor.cancel') }}</UiButton>
        <UiButton icon="save" :disabled="busy" type="submit">{{ t('admin.ui.save-entry') }}</UiButton>
      </div>
      <p v-if="error" role="alert" class="text-danger sm:col-span-2">{{ error }}</p>
    </UiForm>
    <OccupationLinksEditor v-if="kind === 'professions' && record?.registry_id" :key="record.registry_id" :profession="record.registry_id" />
  </section>
</template>
