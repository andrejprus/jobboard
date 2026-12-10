<script setup>
import { validationErrors } from '@/components/forms/validationErrors';
import { createReferenceEntry, listReferenceEntries, listReferenceGroups, updateReferenceEntry } from '@/modules/admin/api';
import { computed, defineAsyncComponent, onMounted, reactive, ref, watch } from 'vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import { useLanguageStore } from '@/stores/language';
import PageHeader from '@/components/ui/PageHeader.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useCopy } from '../../../localization/cabinets/admin';
import { useAdminQuery } from '../composables/useAdminQuery';

const copy = useCopy();
const { text } = useGeographyLabels();
const language = useLanguageStore();
const { text: t } = language;
const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));
const geographicKinds = ['countries', 'regions', 'cities'];
const readOnlyKinds = ['application_statuses', 'skill_synonyms'];
const parentKinds = {
    subcategories: ['categories'], professions: ['categories', 'subcategories'],
    positions: ['categories', 'subcategories', 'professions'],
};
const kind = ref('categories');
const page = ref(1);
const record = ref(null);
const form = reactive({});
const error = ref('');
const fieldErrors = ref({});
const busy = ref(false);
const parentSearch = ref('');
const parentQuery = ref('');
const parentLabel = ref('');
const editing = computed(() => record.value !== null);
const canEdit = computed(() => !readOnlyKinds.includes(kind.value));
const allowedParents = computed(() => editing.value ? parentKinds[kind.value] ?? [] : []);
const parentSources = ['categories', 'subcategories', 'professions'].map((source) => useReferenceOptions(
    () => allowedParents.value.includes(source) ? source : null,
    { locale: () => language.current, valueKey: 'registry_id', query: parentQuery, maxPages: 1 },
));
const parentChoices = computed(() => parentSources.flatMap(({ options }) => options.value.filter(({ value }) => value != null)));
const loadingParents = computed(() => parentSources.some(({ loading }) => loading.value));
const parentError = computed(() => parentSources.some(({ error }) => error.value));
const filters = useAdminQuery((signal) => listReferenceGroups({ signal }));
const entries = useAdminQuery((signal) => listReferenceEntries(kind.value, { params: { page: page.value }, signal }));
const columns = computed(() => [
    { key: 'id', labelKey: 'admin.ui.id' }, { key: 'code', labelKey: 'admin.ui.stable-code' }, { key: 'name', labelKey: 'common.ui.name' },
    { key: 'sort_order', labelKey: 'admin.ui.order' }, { key: 'active', labelKey: 'common.ui.active' }, { key: 'registry_id', labelKey: 'admin.ui.registry-id' },
    ...(canEdit.value ? [{ key: 'edit', labelKey: 'common.ui.edit' }] : []),
]);
const synonymError = computed(() => fieldErrors.value.synonyms
    ?? Object.entries(fieldErrors.value).find(([field]) => field.startsWith('synonyms.'))?.[1]);
watch(parentSearch, (value, _, onCleanup) => {
    const timer = setTimeout(() => { parentQuery.value = value.trim(); }, 180);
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
    });
}

async function save() {
    error.value = '';
    fieldErrors.value = {};
    let labels;
    let descriptionLabels;
    try {
        labels = JSON.parse(form.labels);
        descriptionLabels = JSON.parse(form.description_labels);
        if ([labels, descriptionLabels].some((map) => !map || Array.isArray(map) || typeof map !== 'object')) throw new Error();
    } catch {
        error.value = t('admin.references.invalidTranslationMap');
        return;
    }

    busy.value = true;
    try {
        const { code, description, description_labels, synonyms, ...fields } = form;
        const content = typeof description === 'string' ? { description: description || null } : { description_document: description };
        const payload = { ...fields, ...content, labels, description_labels: descriptionLabels };
        if (kind.value === 'skills') payload.synonyms = synonyms.split(/\r?\n/u).map((name) => name.trim()).filter(Boolean);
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
  <section class="mx-auto max-w-screen-2xl space-y-4">
    <PageHeader :title="copy.pages.references.title" :description="copy.pages.references.description">
      <template #actions><UiButton to="/admin/geography" variant="secondary">{{ text('title') }}</UiButton><UiButton v-if="canEdit" type="button" @click="edit()">{{ t('admin.ui.add-entry') }}</UiButton></template>
    </PageHeader>
    <label class="inline-flex items-center gap-3 text-sm font-medium">{{ t('admin.ui.reference-list') }}
      <select v-model="kind" class="form-control" @change="changeKind">
        <option v-for="item in (filters.data.value ?? ['categories']).filter((item) => !geographicKinds.includes(item))" :key="item" :value="item">{{ catalogLabel(item) }}</option>
      </select>
    </label>
    <UiDataTable :columns="columns" :rows="entries.data.value ?? []" :caption="t('admin.ui.reference-entries')"
      :error="entries.error.value" :loading="entries.loading.value" :page="entries.meta.value?.current_page ?? 1"
      :last-page="entries.meta.value?.last_page ?? 1" :total="entries.meta.value?.total ?? null"
      @retry="entries.load" @update:page="showPage">
      <template #cell-name="{ row }">{{ row.labels?.[language.current] ?? row.name }}</template>
      <template #cell-active="{ value }">{{ t(value ? 'admin.references.active' : 'admin.references.inactive') }}</template>
      <template v-if="canEdit" #cell-edit="{ row }"><UiButton type="button" variant="secondary" size="sm" @click="edit(row)">{{ t('common.ui.edit') }}</UiButton></template>
    </UiDataTable>

    <form v-if="editing" class="ui-surface grid gap-4 p-5 text-sm sm:grid-cols-2" @submit.prevent="save">
      <h2 class="text-section-heading font-semibold sm:col-span-2">{{ record.id ? t('admin.ui.edit-reference-entry') : t('admin.ui.new-reference-entry') }}</h2>
      <label class="font-medium">{{ t('common.ui.name') }}<input v-model.trim="form.name" required maxlength="150" class="form-control mt-1" /></label>
      <label class="font-medium">{{ t('admin.ui.stable-code') }}<input v-model.trim="form.code" :disabled="!!record.id" maxlength="80" pattern="[a-z0-9][a-z0-9_\-]*" :placeholder="t('admin.ui.generated-from-the-name')" class="form-control mt-1" /></label>
      <label class="font-medium">{{ t('admin.ui.sort-order') }}<input v-model.number="form.sort_order" type="number" min="0" max="100000" required class="form-control mt-1" /></label>
      <FormField v-if="allowedParents.length" id="reference-parent" :label="t('admin.references.parentEntry')" :error="fieldErrors.parent_id" :disabled="busy">
        <FormCombobox v-model="form.parent_id" :options="parentChoices" :selected-label="parentLabel" :filter="false"
          clearable maxlength="100" @search="parentSearch = $event" @select="parentLabel = $event.label" @clear="parentLabel = ''" />
        <p v-if="loadingParents" role="status" class="text-secondary">{{ t('components.loading') }}</p>
        <p v-if="parentError" role="alert" class="text-danger">{{ t('common.reference.unavailable') }}</p>
      </FormField>
      <FormField id="reference-description" :label="t('editor.referenceDescription')" class="sm:col-span-2"
        :error="fieldErrors.description_document ?? fieldErrors.description" :disabled="busy">
        <FormRichTextEditor v-model="form.description" format="json" />
      </FormField>
      <FormField v-if="kind === 'skills'" id="reference-synonyms" :label="t('admin.references.skillSynonyms')"
        :description="t('admin.references.skillSynonymsHint')" :error="synonymError" :disabled="busy" class="sm:col-span-2">
        <FormTextarea v-model="form.synonyms" :rows="3" maxlength="3630" />
      </FormField>
      <label class="font-medium">{{ t('admin.ui.localized-names-json') }}<textarea v-model="form.labels" rows="4" required class="form-control mt-1 font-mono" /></label>
      <FormField id="reference-description-labels" :label="t('admin.references.localizedDescriptions')" :error="fieldErrors.description_labels" :disabled="busy">
        <FormTextarea v-model="form.description_labels" :rows="4" />
      </FormField>
      <label class="flex items-center gap-2 font-medium"><input v-model="form.active" type="checkbox" class="rounded" />{{ t('common.ui.active') }}</label>
      <div class="flex justify-end gap-2">
        <UiButton type="button" variant="secondary" @click="record = null">{{ t('editor.cancel') }}</UiButton>
        <UiButton :disabled="busy" type="submit">{{ t('admin.ui.save-entry') }}</UiButton>
      </div>
      <p v-if="error" role="alert" class="text-danger sm:col-span-2">{{ error }}</p>
    </form>
  </section>
</template>
