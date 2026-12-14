<script setup>
import { useDraftGuard } from '@/composables/useDraftGuard';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import LpkRecordNotice from '../components/LpkRecordNotice.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import TaxonomyContext from '../components/TaxonomyContext.vue';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import { useQueryClient } from '@tanstack/vue-query';
import { fetchTaxonomyEntry } from '../api/taxonomy';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { FormCheckbox, FormInput, FormSelect } from '@/components/forms';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { computed, defineAsyncComponent, nextTick, onScopeDispose, reactive, ref, useTemplateRef, watch } from 'vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormIdentifierInput from '@/components/forms/FormIdentifierInput.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import { useLanguageStore } from '@/stores/language';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useCopy } from '../../../localization/cabinets/admin';
import { useReferenceCatalog, useReferenceParents } from '../api/occupationLinks';

const copy = useCopy();
const { text } = useGeographyLabels();
const language = useLanguageStore();
const { text: t } = language;
const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));
const IconPicker = defineAsyncComponent(() => import('@/components/icon-picker/IconPicker.vue'));
const OccupationAliasEditor = defineAsyncComponent(() => import('../components/OccupationAliasEditor.vue'));
const OccupationLinksEditor = defineAsyncComponent(() => import('../components/OccupationLinksEditor.vue'));
const ReferenceTranslations = defineAsyncComponent(() => import('../components/ReferenceTranslations.vue'));
const TaxonomyBrowser = defineAsyncComponent(() => import('../components/TaxonomyBrowser.vue'));
const view = ref('table');
const listing = computed(() => view.value === 'table');
const views = computed(() => [
    { id: 'table', icon: 'lucide:table', label: t('admin.taxonomy.table') },
    { id: 'tree', icon: 'lucide:network', label: t('admin.taxonomy.tree') },
    { id: 'quality', icon: 'analytics', label: t('admin.taxonomy.quality') },
]);
const queries = useQueryClient();
const loadingNode = ref(false);
const selectionError = ref('');
let request;
let opener;
onScopeDispose(() => request?.abort());
const readOnlyKinds = ['application_statuses', 'skill_synonyms'];
const companyKinds = [
    'legal_forms', 'business_models', 'ownership_types', 'benefit_categories', 'benefits', 'culture_attributes',
    'workplace_facilities', 'technology_categories', 'technologies', 'technology_specializations', 'social_platforms',
    'department_templates', 'hiring_stage_templates', 'company_certification_types',
];
const {
    viewer, authorized, groups, groupsLoading, groupsFailed, kind, page, pageSize, search, applied, apply, searching,
    rows, meta, error: loadError, errorState, refresh, saveEntry,
} = useReferenceCatalog(listing);
const ProfessionSuggestions = defineAsyncComponent(() => import('../components/ProfessionSuggestions.vue'));
const occupational = computed(() => ['categories', 'subcategories', 'professions', 'positions', 'skills', 'skill_groups', 'isco_groups', 'industries', 'certifications'].includes(kind.value));
const record = ref(null);
const descriptionPanel = ref(null);
const translations = computed(() => occupational.value && record.value !== null);
const editor = useTemplateRef('editor');
const saved = ref(false);
const form = reactive({});
const error = ref('');
const fieldErrors = ref({});
watch(fieldErrors, (errors) => {
    if (Object.keys(errors).some((key) => key.startsWith('description_labels.'))) descriptionPanel.value = 'descriptions';
});
const validation = useFieldValidation(fieldErrors);
const busy = ref(false);
const linksBusy = ref(false);
const aliasesBusy = ref(false);
const mergeBusy = ref(false);
const initialForm = ref('');
const modified = computed(() => initialForm.value !== JSON.stringify(referenceValues.value));
const locked = computed(() => busy.value || linksBusy.value || aliasesBusy.value || mergeBusy.value || loadingNode.value);
watch(record, () => { mergeBusy.value = false; });
const {
    country: countryParent, field: parentField, required: requiresParent, sources: allowedParents, open: parentOpen,
    search: parentSearch, select: selectParent, close: closeParents, label: parentLabel, choices: parentChoices,
    unavailable: parentUnavailable, loading: loadingParents, source: parentSource,
    hasMore: hasMoreParents, loadMore: loadMoreParents, retry: retryParents, labelFailed: parentLabelFailed,
} = useReferenceParents(kind, record, rows, searching);
const hasBranchParent = computed(() => allowedParents.value.includes('categories'));
const parentLabels = computed(() => form.parent_id && parentLabel.value ? { [form.parent_id]: parentLabel.value } : {});

function chooseBranch(selection) {
    const id = Number(selection.subcategories[0] ?? selection.categories[0]) || null;
    if (form.parent_id === id || (!id && parentSource.value === 'professions')) return;
    const entry = selection.subcategory ?? selection.category;
    if (id && !entry) return;
    form.parent_id = id;
    selectParent(entry ? {
        id: entry.id, source: selection.subcategory ? 'subcategories' : 'categories', label: entry.name,
    } : null);
}

function chooseProfession(option) {
    if (!option && parentSource.value !== 'professions') return;
    form.parent_id = option?.value ?? null;
    selectParent(option);
}
const editing = computed(() => record.value !== null);
const { confirmation, canLeave } = useDraftGuard(() => editing.value && modified.value, () => editing.value && locked.value);

async function cancelEdit() {
    if (await canLeave()) await closeEditor();
}

async function switchKind(value) {
    if (kind.value !== value && await canLeave()) kind.value = value;
}
const canEdit = computed(() => authorized.value && errorState.value !== 'forbidden' && !readOnlyKinds.includes(kind.value));
const hasTaxonomyIcon = computed(() => occupational.value || companyKinds.includes(kind.value));
const inheritedIcon = computed(() => !form.icon_code && form.parent_id === (record.value?.parent_id ?? null) ? record.value?.default_icon : null);
const localizedName = (row) => row.labels?.[language.current] || row.name;
const referenceNames = computed(() => {
    if (!authorized.value || searching.value || loadError.value) return [];
    return rows.value.map(row => ({ value: localizedName(row), icon: row.icon || 'category' }));
});
const rowLabel = (row) => [localizedName(row), row.missing_locales?.length ? t('admin.translations.missing') : '']
    .filter(Boolean).join(' · ');
const columns = computed(() => [
    { key: 'name', labelKey: 'common.recordName' },
    ...(occupational.value ? [{ key: 'missing_locales', labelKey: 'admin.references.localizedNames' }] : []),
    { key: 'sort_order', labelKey: 'admin.ui.order' }, { key: 'active', labelKey: 'common.ui.active' }, { key: 'registry_id', labelKey: 'admin.ui.registry-id' },
    ...(canEdit.value ? [{ key: 'edit', labelKey: 'common.ui.edit' }] : []),
]);
const synonymError = computed(() => fieldErrors.value.synonyms
    ?? Object.entries(fieldErrors.value).find(([field]) => field.startsWith('synonyms.'))?.[1]);
const catalogLabel = (key) => t(`admin.references.kinds.${key}`, key);

watch([viewer, authorized, kind], () => {
    record.value = null;
    linksBusy.value = false;
    aliasesBusy.value = false;
    saved.value = false;
    search.value = '';
    apply();
});
watch(canEdit, (allowed) => {
    if (allowed) return;
    record.value = null;
    linksBusy.value = false;
    aliasesBusy.value = false;
});

watch([viewer, authorized, view], () => {
    request?.abort();
    selectionError.value = '';
    saved.value = false;
});

async function openNode(row, trigger) {
    if (!authorized.value || locked.value || editing.value) return;
    opener = trigger ?? document.activeElement;
    request?.abort();
    request = new AbortController();
    const { signal } = request;
    selectionError.value = '';
    loadingNode.value = true;
    try {
        const entry = await fetchTaxonomyEntry(row, language.current, signal);
        if (signal.aborted) return;
        if (!entry) {
            selectionError.value = t('components.noData');
            return;
        }
        kind.value = row.kind;
        await nextTick();
        loadingNode.value = false;
        if (!signal.aborted) await edit(entry);
    } catch (failure) {
        if (!signal.aborted) selectionError.value = errorMessage(failure);
    } finally {
        loadingNode.value = false;
    }
}

async function edit(entry = {}) {
    if (!canEdit.value || locked.value) return;
    if (editing.value && (!await canLeave() || !canEdit.value)) return;
    record.value = entry;
    descriptionPanel.value = null;
    saved.value = false;
    error.value = '';
    fieldErrors.value = {};
    Object.assign(form, {
        name: entry.name ?? '', code: entry.code ?? '', description: entry.description_document ?? entry.description ?? '',
        sort_order: entry.sort_order ?? 0, parent_id: entry.parent_id == null ? null : Number(entry.parent_id),
        labels: translations.value ? { ...entry.labels } : JSON.stringify(entry.labels ?? {}, null, 2), active: entry.active ?? true,
        description_labels: translations.value ? { ...entry.description_labels } : JSON.stringify(entry.description_labels ?? {}, null, 2),
        synonyms: (entry.synonyms ?? []).join('\n'),
        icon_code: entry.icon_code ?? '', country_id: entry.country_id ?? null,
    });
    initialForm.value = JSON.stringify(referenceValues.value);
    await nextTick();
    editor.value?.$el.focus();
}

async function merged() {
    saved.value = true;
    await closeEditor();
}

async function closeEditor() {
    const id = record.value?.id ? `reference-edit-${record.value.id}` : 'reference-add';
    record.value = null;
    await nextTick();
    if (!listing.value) {
        const target = opener?.isConnected ? opener : document.querySelector('.ui-tab[aria-selected="true"]');
        target?.focus();
        return;
    }
    const target = document.getElementById(id);
    const summary = target?.closest('details:not([open])')?.querySelector('summary');
    (summary ?? target ?? document.getElementById('reference-search'))?.focus();
}

function translationMap(text) {
    try {
        const value = JSON.parse(text);
        return value && typeof value === 'object' && !Array.isArray(value) ? value : null;
    } catch {
        return null;
    }
}

const translatedValues = (values) => translations.value
    ? Object.fromEntries(Object.entries(values).filter(([, label]) => label?.trim()).map(([code, label]) => [code, label.trim()]))
    : translationMap(values);
const referenceValues = computed(() => ({
    ...form,
    labels: translatedValues(form.labels),
    description_labels: translatedValues(form.description_labels),
    synonyms: (form.synonyms ?? '').split(/\r?\n/u).map((name) => name.trim()).filter(Boolean),
}));
const translationIssues = computed(() => Object.fromEntries(['labels', 'description_labels']
    .filter((key) => referenceValues.value[key] === null)
    .map((key) => [key, t('admin.references.invalidTranslationMap')])));

function occupationChanges(payload) {
    const entry = record.value;
    const changes = {};
    for (const key of ['name', 'parent_id', 'sort_order', 'active', 'icon_code']) {
        if (entry.lpk && ['name', 'parent_id'].includes(key)) continue;
        if (Object.hasOwn(payload, key) && payload[key] !== entry[key]) changes[key] = payload[key];
    }

    const labels = Object.entries(payload.labels).filter(([code, name]) =>
        !(entry.lpk && code === 'lt') && name !== entry.labels?.[code]);
    if (labels.length) changes.labels = Object.fromEntries(labels);
    const descriptions = Object.entries(payload.description_labels).filter(([code, text]) => text !== entry.description_labels?.[code]);
    if (descriptions.length) changes.description_labels = Object.fromEntries(descriptions);
    if (kind.value === 'skills' && JSON.stringify(payload.synonyms) !== JSON.stringify(entry.synonyms ?? [])) {
        changes.synonyms = payload.synonyms;
    }
    if (JSON.stringify(form.description) !== JSON.stringify(entry.description_document ?? entry.description ?? '')) {
        if (typeof form.description === 'string') changes.description = payload.description;
        else changes.description_document = payload.description_document;
    }
    return changes;
}

async function save() {
    const target = record.value;
    if (!target || locked.value || !canEdit.value) return;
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
        if (hasTaxonomyIcon.value && icon_code !== (target.icon_code ?? '')) payload.icon_code = icon_code || null;
        if (kind.value === 'skills') payload.synonyms = referenceValues.value.synonyms;
        const changes = target.id && translations.value ? occupationChanges(payload) : payload;
        if (!target.id && code) changes.code = code;
        if (!Object.keys(changes).length) {
            busy.value = false;
            await closeEditor();
            return;
        }
        const { data } = await saveEntry({ kind: kind.value, id: target.id, payload: changes });
        if (target !== record.value || !canEdit.value) return;
        if (!target.id && occupational.value && data.name) search.value = data.name;
        saved.value = true;
        if (!listing.value) await queries.invalidateQueries({ queryKey: ['admin', viewer.value, language.current, 'references'] });
        else if (applied.value !== search.value.trim()) apply();
        else await refresh();
        if (target !== record.value) return;
        busy.value = false;
        await closeEditor();
    } catch (failure) {
        if (target !== record.value) return;
        fieldErrors.value = validationErrors(failure);
        if (!Object.keys(fieldErrors.value).length) error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
  <UiRegion as="section" class="space-y-4">
    <AdminPageHeader :title="copy.pages.references.title" :description="copy.pages.references.description">
      <template #actions>
        <UiButton icon="map" :to="{ name: 'admin.geography' }" variant="secondary">{{ text('title') }}</UiButton>
        <UiButton icon="add" v-if="listing && canEdit" id="reference-add" type="button" :disabled="locked" @click="edit()">{{ t('admin.ui.add-entry') }}</UiButton>
      </template>
    </AdminPageHeader>
    <UiText inherit v-if="saved" role="status" class="inline-flex items-center gap-2"><UiIcon name="success" /> {{ t('admin.record.feedback.saved') }}</UiText>
    <UiText inherit v-if="selectionError" role="alert">{{ selectionError }}</UiText>
    <UiTabs v-model="view" :items="views" :label="copy.pages.references.title" :disabled="locked || editing">
      <template #table>
        <UiRegion v-if="listing" class="space-y-4">
          <UiForm validation-route="audience.admin.references.index" :validation-route-params="{ kind }" :validation-values="{ q: search }"
            class="grid gap-3 sm:grid-cols-2" @submit="apply">
            <FormField name="kind" icon="category" :label="t('admin.ui.reference-list')" :disabled="locked">
              <FormSelect searchable :model-value="kind" :clearable="false" :options="groups.map(value => ({ value, label: catalogLabel(value) }))"
                :options-loading="groupsLoading" :options-failed="groupsFailed" @retry="refresh" @update:model-value="switchKind" />
            </FormField>
            <FormField name="q" id="reference-search" icon="search" :label="t('common.fields.search')"
              :description="occupational ? t('admin.references.searchByCodeOrTranslation') : undefined" :disabled="busy">
              <FormSearchActions>
                <FormAutocomplete v-model="search" type="search" icon="search" dir="auto" :suggestions="referenceNames" prefiltered
                  :context-key="kind" :pending="searching" maxlength="100" @select="apply" />
                <template #actions>
                  <UiButton icon="search" type="submit" :disabled="busy" :loading="searching">{{ t('common.fields.search') }}</UiButton>
                </template>
              </FormSearchActions>
            </FormField>
          </UiForm>
          <ProfessionSuggestions v-if="kind === 'professions' && canEdit" :key="viewer" @reviewed="refresh" />
          <UiDataTable table-key="admin.reference" :columns="columns" :rows="rows" :caption="t('admin.ui.reference-entries')"
            :error="loadError" :error-state="errorState" :loading="searching" :page="meta?.current_page ?? 1"
            :row-label="rowLabel" :page-size="pageSize" :disabled="locked"
            :last-page="meta?.last_page ?? 1" :total="meta?.total ?? null"
            @retry="refresh" @update:page="page = $event">
            <template #cell-name="{ row }">
              <UiText as="span" inherit class="inline-flex min-w-0 items-center gap-2 wrap-anywhere">
                <UiIcon v-if="row.icon" :name="row.icon" class="shrink-0 text-primary" />
                <UiFlagLabel v-if="kind === 'languages'" :locale="row.code" :label="localizedName(row)" />
                <UiText as="span" inherit v-else dir="auto">{{ localizedName(row) }}</UiText>
              </UiText>
            </template>
            <template #cell-missing_locales="{ value }">
              <UiText as="span" inherit v-if="value?.length" class="inline-flex items-center gap-2 wrap-anywhere">
                <UiIcon name="languages" class="shrink-0" />
                {{ t('admin.translations.missingLanguages', undefined, { languages: value.map(code => displayName(language.current, 'language', code)).join(', ') }) }}
              </UiText>
              <UiText as="span" inherit v-else-if="Array.isArray(value)" class="inline-flex items-center gap-2">
                <UiIcon name="success" class="shrink-0" />{{ t('admin.translations.metric.translated') }}
              </UiText>
            </template>
            <template #cell-active="{ value }">{{ t(value ? 'admin.references.active' : 'admin.references.inactive') }}</template>
            <template v-if="canEdit" #cell-edit="{ row, disabled }">
              <UiButton icon="edit" :id="`reference-edit-${row.id}`" type="button" variant="secondary" size="sm" :disabled="disabled"
                :title="rowLabel(row)" @click="edit(row)">{{ t('common.ui.edit') }}</UiButton>
            </template>
          </UiDataTable>
        </UiRegion>
      </template>
      <template #panel="{ item }">
        <TaxonomyBrowser v-if="authorized && item.id === view" v-show="!editing" :key="viewer" :quality="view === 'quality'"
          :disabled="locked || editing" @select="openNode" />
      </template>
    </UiTabs>

    <UiForm v-if="editing" ref="editor" :inert="mergeBusy || undefined" :key="record.id ?? 'new'" tabindex="-1" aria-labelledby="reference-title"
      :validation-route="record.id ? 'audience.admin.references.update' : 'audience.admin.references.store'"
      :validation-route-params="{ kind, entry: record.id }" :validation-values="referenceValues" :validation-issues="translationIssues"
      class="ui-editor-inline ui-surface ui-editor-grid text-sm" @submit="save">
      <FormErrorSummary :errors="fieldErrors" focus-on-error class="ui-editor-wide" />
      <UiHeading as="h2" id="reference-title" class="ui-editor-wide flex items-center gap-2 text-section-heading">
        <UiIcon :name="record.id ? 'edit' : 'add'" decorative />
        {{ record.id ? t('admin.ui.edit-reference-entry') : t('admin.ui.new-reference-entry') }}
      </UiHeading>
      <LpkRecordNotice v-if="record.lpk" />
      <FormField icon="edit" :label="t('common.recordName')" :required="!record.lpk" :readonly="record.lpk" name="name" :error="fieldErrors.name" :loading="busy">
        <FormTextarea v-if="record.lpk" :model-value="form.name" lang="en" dir="auto"
          class="field-sizing-content wrap-anywhere" :rows="Math.max(1, Math.ceil(form.name.length / 18))" />
        <FormInput v-else v-model="form.name" maxlength="150" dir="auto" />
      </FormField>
      <FormField v-if="!record.id" icon="verification" :label="t('admin.ui.stable-code')" name="code" :error="fieldErrors.code" :loading="busy">
        <FormIdentifierInput v-model="form.code" :source="form.name" :maxlength="80" pattern="[a-z0-9][a-z0-9_\-]*" :placeholder="t('admin.ui.generated-from-the-name')" />
      </FormField>
      <FormField icon="sort" :label="t('admin.ui.sort-order')" required name="sort_order" :error="fieldErrors.sort_order" :loading="busy">
        <FormInput v-model.number="form.sort_order" type="number" min="0" max="100000" />
      </FormField>
      <FormField v-if="record.lpk && record.parent_id" icon="category" id="reference-parent" name="parent_id" readonly
        :label="t('admin.references.parentEntry')" :error="fieldErrors.parent_id">
        <FormTextarea :model-value="parentLabel" :aria-busy="loadingParents || undefined" dir="auto"
          class="field-sizing-content wrap-anywhere" :rows="Math.max(1, Math.ceil(parentLabel.length / 18))" />
        <UiLoadingState v-if="loadingParents" layout="inline" />
        <UiText inherit v-else-if="parentUnavailable" role="alert" class="text-danger">{{ t('common.reference.unavailable') }}</UiText>
      </FormField>
      <FormField v-else-if="allowedParents.length" :icon="countryParent ? 'location' : 'category'" id="reference-parent" :name="parentField"
        :label="t(countryParent ? 'company.management.registrationCountry' : 'admin.references.parentEntry')"
        :required="requiresParent" :error="fieldErrors[parentField]" :disabled="busy">
        <OccupationPicker v-if="hasBranchParent" registry :category-only="kind === 'subcategories'" :labels="parentLabels"
          :category="parentSource === 'categories' ? form.parent_id : null"
          :subcategory="parentSource === 'subcategories' ? form.parent_id : null"
          :exclude-registry-id="record.registry_id" @apply="chooseBranch" />
        <FormCombobox v-else v-model="form[parentField]" :options="parentChoices" :selected-label="parentLabel" :filter="false"
          :options-loading="loadingParents" :options-failed="parentUnavailable" :has-more="hasMoreParents" aria-autocomplete="list" maxlength="100"
          @open="parentOpen = true" @close="closeParents" @more="loadMoreParents" @retry="retryParents"
          @search="parentSearch = $event" @select="selectParent" @clear="selectParent(null)">
          <template #option="{ option }">
            <UiFlagLabel v-if="countryParent" :code="option.code" :label="option.label" />
            <UiText as="span" inherit v-else class="wrap-anywhere">{{ option.label }}</UiText>
          </template>
        </FormCombobox>
        <UiText inherit v-if="hasBranchParent && parentLabelFailed && parentSource !== 'professions'" role="alert" class="text-danger">{{ t('common.reference.unavailable') }}</UiText>
      </FormField>
      <FormField v-if="allowedParents.includes('professions')" icon="jobs" id="reference-parent-profession" name="parent_id"
        :label="t('candidate.search.profession')" :error="fieldErrors.parent_id" :disabled="busy">
        <FormCombobox :model-value="parentSource === 'professions' ? form.parent_id : null"
          :selected-label="parentSource === 'professions' ? parentLabel : ''"
          :options="parentChoices" :filter="false" :options-loading="loadingParents && (parentOpen || parentSource === 'professions')"
          :options-failed="parentUnavailable && (parentOpen || parentSource === 'professions')"
          :has-more="hasMoreParents" @more="loadMoreParents" @retry="retryParents" aria-autocomplete="list" maxlength="100"
          @open="parentOpen = true" @close="closeParents" @search="parentSearch = $event"
          @select="chooseProfession" @clear="chooseProfession(null)" />
      </FormField>
      <FormField icon="category" v-if="hasTaxonomyIcon" id="reference-icon" name="icon_code" :label="t('icons.reference')" :error="fieldErrors.icon_code" :disabled="busy">
        <UiRegion class="ui-row min-w-0">
          <UiIcon v-if="inheritedIcon" :name="inheritedIcon" class="shrink-0 text-primary" />
          <IconPicker v-model="form.icon_code" :label="t('icons.picker.open')" :disabled="busy" />
        </UiRegion>
      </FormField>
      <FormField icon="document" id="reference-description" name="description_document" :label="t('editor.referenceDescription')" class="ui-editor-wide"
        :error="fieldErrors.description_document ?? fieldErrors.description" :disabled="busy">
        <FormRichTextEditor v-model="form.description" format="json" />
      </FormField>
      <FormField icon="skills" v-if="kind === 'skills'" id="reference-synonyms" name="synonyms" :label="t('admin.references.skillSynonyms')"
        :description="t('admin.references.skillSynonymsHint')" :error="synonymError" :disabled="busy" class="ui-editor-wide">
        <FormTextarea v-model="form.synonyms" :rows="3" maxlength="3630" />
      </FormField>
      <ReferenceTranslations v-if="translations" v-model="form.labels" :original="record.labels" :missing-locales="record.missing_locales"
        :lpk="record.lpk" :busy="busy" :errors="fieldErrors" class="ui-editor-wide" />
      <FormField v-else icon="languages" :label="t('admin.ui.localized-names-json')" required name="labels" :error="validation.messages('labels')" :loading="busy">
        <FormTextarea v-model="form.labels" rows="4" />
      </FormField>
      <UiAccordion v-if="translations" v-model="descriptionPanel" :disabled="busy" class="ui-editor-wide"
        :items="[{ id: 'descriptions', label: t('admin.taxonomy.descriptions') }]">
        <template #descriptions>
          <ReferenceTranslations v-if="descriptionPanel" v-model="form.description_labels" descriptions
            :original="record.description_labels" :busy="busy" :errors="fieldErrors" />
        </template>
      </UiAccordion>
      <FormField v-else icon="languages" id="reference-description-labels" name="description_labels" :label="t('admin.references.localizedDescriptions')"
        :class="{ 'ui-editor-wide': translations }" :error="validation.messages('description_labels')" :disabled="busy">
        <FormTextarea v-model="form.description_labels" :rows="4" />
      </FormField>
      <FormField name="active" :error="fieldErrors.active" :loading="busy">
        <FormCheckbox icon="verification" v-model="form.active" :label="t('common.ui.active')" />
      </FormField>
      <UiRegion class="ui-editor-actions ui-editor-wide">
        <UiButton icon="close" type="button" variant="secondary" :disabled="locked" :aria-haspopup="modified ? 'dialog' : undefined" @click="cancelEdit">{{ t('editor.cancel') }}</UiButton>
        <UiButton icon="save" :disabled="locked" :loading="busy" type="submit">{{ t('admin.ui.save-entry') }}</UiButton>
      </UiRegion>
      <UiText inherit v-if="error" role="alert" class="text-danger ui-editor-wide">{{ error }}</UiText>
    </UiForm>
    <TaxonomyContext v-if="record?.registry_id && occupational" :entry="record.registry_id"
      :disabled="busy || linksBusy || aliasesBusy || modified" @locked="mergeBusy = $event" @merged="merged" />
    <OccupationAliasEditor v-if="['professions', 'positions'].includes(kind) && record?.registry_id" :key="'aliases-' + record.registry_id"
      :entry="record.registry_id" :disabled="busy || linksBusy || mergeBusy" @locked="aliasesBusy = $event" />
    <OccupationLinksEditor v-if="kind === 'professions' && record?.registry_id" :key="record.registry_id"
      :profession="record.registry_id" :lpk="record.lpk" :parent-id="record.parent_id" :disabled="busy || aliasesBusy || mergeBusy" @locked="linksBusy = $event" />
    <UiConfirmDialog v-bind="confirmation" />
  </UiRegion>
</template>
