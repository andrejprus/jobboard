<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { apiValidationErrors } from '@/api/errors';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { TranslationDomain, TranslationPermission } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { computed, onMounted, reactive, ref } from 'vue';
import { terminologyApi, type Locale, type MemoryRow, type MemorySearch, type Term, type TermPage } from '../api/terminology';
import { useAdminQuery } from '../composables/useAdminQuery';

const language = useLanguageStore();
const { text: t } = language;
const auth = useAuthStore();
const label = (key: string) => t(`translations.settings.terminology.${key}`);
const canManage = computed(() => auth.can(TranslationPermission.ManageGlossary));
const languages = useAdminQuery(terminologyApi.languages);
const languageRows = computed(() => (languages.data.value ?? []) as Locale[]);
const sourceOptions = computed(() => languageRows.value.map(({ code, name }) => ({ value: code, label: name })));
const targetOptions = computed(() => languageRows.value.filter(row => row.available_as_target)
    .map(({ code, name }) => ({ value: code, label: name })));
const domainLabel = (value: TranslationDomain) => t(`enums.translation_domain.${value}.label`);
const domainOptions = computed(() => Object.values(TranslationDomain).map(value => ({ value, label: domainLabel(value) })));
const tabs = computed(() => [{ id: 'glossary', icon: 'address-book', label: label('glossary') }, { id: 'memory', icon: 'history', label: label('memory') }]);
const target = ref('');
const search = ref('');
const termQuery = ref('');
const page = ref(1);
const text = ref('');
const domain = ref<TranslationDomain | ''>('');
const includeSimilar = ref(false);
const memoryInput = ref<MemorySearch | null>(null);
const results = useAdminQuery((signal: AbortSignal) => terminologyApi.glossary({ target_locale: target.value, q: termQuery.value, page: page.value }, signal));
const resultMeta = computed(() => results.meta.value as TermPage['meta'] | null);
const memory = useAdminQuery((signal: AbortSignal) => terminologyApi.memory(memoryInput.value!, signal));
const memoryRows = computed(() => memoryInput.value?.target_locale === target.value ? (memory.data.value ?? []) as MemoryRow[] : []);
const term = (row: unknown) => row as Term;
const reviewed = (row: unknown) => row as MemoryRow;
const memoryMatchLabel = (row: MemoryRow) => row.match === 'similar'
    ? t('translations.settings.terminology.similar_match', undefined, { score: formatNumber(row.score, undefined, language.current) })
    : label('exact_match');
const editor = ref<{ id: number | null } | null>(null);
const deleting = ref<Term | null>(null);
const busy = ref(false);
const notice = ref('');
const actionError = ref('');
const fieldErrors = ref<Record<string, string[]>>({});
const form = reactive({
    source_locale: '', target_locale: '', source_term: '', preferred_translation: '',
    context: '', notes: '', alternatives: '', forbidden: '', is_required: false,
});
const columns = computed(() => [
    { key: 'source_term', label: label('source_term') },
    { key: 'preferred_translation', label: label('preferred_translation') },
    { key: 'context', label: label('context') },
    ...(canManage.value ? [{ key: 'actions', label: t('admin.ui.manage') }] : []),
]);
const memoryColumns = computed(() => [
    { key: 'source_text', label: label('source_term') },
    { key: 'target_text', label: label('target_text') },
    { key: 'domain', label: label('domain') },
    ...(memoryInput.value?.include_similar ? [{ key: 'match', label: label('match') }] : []),
]);

function glossaryPage(next = 1) {
    page.value = next;
    if (target.value) return results.load();
}

async function loadLanguages() {
    await languages.load();
    target.value = targetOptions.value.find(({ value }) => value !== 'en')?.value ?? targetOptions.value[0]?.value ?? '';
    await glossaryPage();
}

function changeTarget() {
    memoryInput.value = null;
    glossaryPage();
}

function searchGlossary() {
    termQuery.value = search.value.trim();
    glossaryPage();
}

function searchMemory() {
    if (!target.value || !text.value.trim()) return;
    memoryInput.value = {
        target_locale: target.value, source_text: text.value.trim(), domain: domain.value || null,
        ...(includeSimilar.value && { include_similar: true }),
    };
    void memory.load();
}

function editTerm(term?: Term) {
    notice.value = '';
    actionError.value = '';
    fieldErrors.value = {};
    editor.value = { id: term?.id ?? null };
    Object.assign(form, {
        source_locale: term?.source_locale ?? sourceOptions.value.find(({ value }) => value !== target.value)?.value ?? '',
        target_locale: term?.target_locale ?? target.value,
        source_term: term?.source_term ?? '',
        preferred_translation: term?.preferred_translation ?? '',
        context: term?.context ?? '',
        notes: term?.notes ?? '',
        alternatives: term?.alternatives.join('\n') ?? '',
        forbidden: term?.forbidden.join('\n') ?? '',
        is_required: term?.is_required ?? false,
    });
}

const lines = (value: string) => [...new Set(value.split(/\r?\n/).map(line => line.trim()).filter(Boolean))];
const termPayload = computed(() => ({ ...form, alternatives: lines(form.alternatives), forbidden: lines(form.forbidden) }));
const listErrors = (list: string) => Object.entries(fieldErrors.value)
    .filter(([name]) => name === list || name.startsWith(`${list}.`)).flatMap(([, errors]) => errors);

async function save() {
    if (editor.value === null || busy.value) return;
    busy.value = true;
    fieldErrors.value = {};
    actionError.value = '';
    try {
        await terminologyApi.save(termPayload.value, editor.value.id);
        editor.value = null;
        if (target.value !== form.target_locale) memoryInput.value = null;
        target.value = form.target_locale;
        notice.value = label('saved');
        await glossaryPage();
    } catch (error) {
        fieldErrors.value = apiValidationErrors(error);
        actionError.value = errorMessage(error, label('save_failed'));
    } finally { busy.value = false; }
}

async function remove() {
    if (deleting.value === null || busy.value) return;
    busy.value = true;
    actionError.value = '';
    try {
        await terminologyApi.remove(deleting.value.id);
        deleting.value = null;
        notice.value = label('removed');
        await glossaryPage();
    } catch (error) { actionError.value = errorMessage(error, label('delete_failed')); }
    finally { busy.value = false; }
}

onMounted(loadLanguages);
</script>

<template>
  <section class="space-y-4">
    <PageHeader :title="label('title')" :description="label('description')" />
    <StateBlock v-if="languages.loading.value" state="loading" />
    <StateBlock v-else-if="languages.error.value" state="error" :message="languages.error.value" :action-label="t('common.retry')" @action="loadLanguages" />
    <StateBlock v-else-if="!targetOptions.length" :title="label('no_target')" />
    <template v-else>
      <FormField name="target_locale" icon="languages" :label="label('target_locale')" class="max-w-sm">
        <FormSelect v-model="target" flag-kind="language" :options="targetOptions" @change="changeTarget" />
      </FormField>
      <p v-if="notice" role="status" class="text-sm text-success">{{ notice }}</p>
      <UiTabs :items="tabs" :label="label('title')">
        <template #glossary>
          <div class="space-y-4">
            <UiForm validation-route="audience.admin.translation-terminology.glossary" class="flex flex-wrap items-start gap-3" @submit="searchGlossary">
              <FormField name="q" icon="search" :label="label('search')">
                <FormSearchActions>
                  <FormSearchInput v-model="search" maxlength="200" />
                  <template #actions>
                    <UiButton icon="search" type="submit" variant="secondary">{{ t('common.ui.search') }}</UiButton>
                  </template>
                </FormSearchActions>
              </FormField>
              <UiButton icon="add" v-if="canManage" type="button" @click="editTerm()">{{ label('create') }}</UiButton>
            </UiForm>
            <UiDataTable table-key="admin.translation-glossary" :columns="columns" :rows="results.data.value ?? []" :caption="label('glossary')"
              :page="resultMeta?.current_page ?? 1" :last-page="resultMeta?.last_page ?? 1" :total="resultMeta?.total"
              :loading="results.loading.value" :error="results.error.value" :error-state="results.errorState.value" :empty-title="label('empty_glossary')"
              @retry="glossaryPage(page)" @update:page="glossaryPage">
              <template #cell-source_term="{ row }">
                <span class="wrap-anywhere" :lang="term(row).source_locale" dir="auto">{{ term(row).source_term }}</span>
                <UiFlagLabel class="ms-2 text-sm text-secondary" :locale="term(row).source_locale" :label="term(row).source_locale" />
              </template>
              <template #cell-preferred_translation="{ row }">
                <UiFlagLabel :locale="term(row).target_locale"><bdi :lang="term(row).target_locale">{{ term(row).preferred_translation }}</bdi></UiFlagLabel>
                <span v-if="term(row).is_required" class="ms-2 text-sm font-medium">{{ label('required_term') }}</span>
                <details v-if="term(row).alternatives.length || term(row).forbidden.length || term(row).notes">
                  <summary class="cursor-pointer text-sm text-secondary">{{ label('details') }}</summary>
                  <p v-if="term(row).alternatives.length" class="wrap-anywhere" dir="auto">{{ label('alternatives_display') }} · {{ term(row).alternatives.join(', ') }}</p>
                  <p v-if="term(row).forbidden.length" class="wrap-anywhere" dir="auto">{{ label('forbidden_display') }} · {{ term(row).forbidden.join(', ') }}</p>
                  <p v-if="term(row).notes" class="wrap-anywhere" dir="auto">{{ term(row).notes }}</p>
                </details>
              </template>
              <template #cell-actions="{ row }">
                <div class="flex flex-wrap gap-2">
                  <UiButton icon="edit" type="button" size="sm" variant="secondary" @click="editTerm(term(row))">{{ t('common.ui.edit') }}</UiButton>
                  <UiButton icon="delete" type="button" size="sm" variant="danger" @click="actionError = ''; deleting = term(row)">{{ label('delete') }}</UiButton>
                </div>
              </template>
            </UiDataTable>
          </div>
        </template>
        <template #memory>
          <UiForm validation-route="audience.admin.translation-terminology.memory" class="space-y-4" @submit="searchMemory">
            <FormField name="source_text" icon="search" :label="label('search_memory')" :description="label('memory_hint')" required>
              <FormSearchActions>
                <FormTextarea v-model="text" rows="3" maxlength="10000" dir="auto" />
                <template #actions>
                  <UiButton icon="search" type="submit" :loading="memory.loading.value">{{ t('common.ui.search') }}</UiButton>
                </template>
              </FormSearchActions>
            </FormField>
            <div class="flex flex-wrap items-end gap-3">
              <FormField name="domain" icon="link" :label="label('domain')">
                <FormSelect v-model="domain" :options="domainOptions" :placeholder="label('all_domains')" />
              </FormField>
              <FormCheckbox icon="confirm" v-model="includeSimilar" :label="label('include_similar')" />
            </div>
            <UiDataTable table-key="admin.translation-memory" v-if="memoryInput" :columns="memoryColumns"
              :rows="memoryRows" row-key="key" :caption="label('memory')" :loading="memory.loading.value" :error="memory.error.value" :error-state="memory.errorState.value"
              :empty-title="label('empty_memory')" @retry="searchMemory">
              <template #cell-source_text="{ row }">
                <span class="wrap-anywhere" lang="en" dir="auto">{{ reviewed(row).source_text }}</span>
                <bdi class="block break-all text-sm text-secondary">{{ reviewed(row).key }}</bdi>
              </template>
              <template #cell-target_text="{ row }"><span class="wrap-anywhere" :lang="target" dir="auto">{{ reviewed(row).target_text }}</span></template>
              <template #cell-domain="{ row }">{{ domainLabel(reviewed(row).domain) }}</template>
              <template #cell-match="{ row }">{{ memoryMatchLabel(reviewed(row)) }}</template>
            </UiDataTable>
          </UiForm>
        </template>
      </UiTabs>
    </template>

    <UiModal :open="editor !== null" :busy="busy" :title="label(editor?.id ? 'edit' : 'create')" size="lg" @close="editor = null">
      <UiForm :validation-route="editor?.id ? 'audience.admin.translation-terminology.update' : 'audience.admin.translation-terminology.store'" :validation-values="termPayload" class="space-y-4" @submit="save">
        <fieldset :disabled="busy" class="grid gap-3 sm:grid-cols-2">
          <FormField name="source_locale" icon="languages" :label="label('source_locale')" :error="fieldErrors.source_locale" required><FormSelect v-model="form.source_locale" flag-kind="language" :options="sourceOptions" /></FormField>
          <FormField name="target_locale" icon="languages" :label="label('target_locale')" :error="fieldErrors.target_locale" required><FormSelect v-model="form.target_locale" flag-kind="language" :options="targetOptions" /></FormField>
          <FormField name="source_term" icon="languages" :label="label('source_term')" :error="fieldErrors.source_term" required><FormInput v-model.trim="form.source_term" maxlength="200" dir="auto" data-autofocus /></FormField>
          <FormField name="preferred_translation" icon="languages" :label="label('preferred_translation')" :error="fieldErrors.preferred_translation" required><FormInput v-model.trim="form.preferred_translation" maxlength="200" dir="auto" /></FormField>
          <FormField name="alternatives" icon="document" :label="label('alternatives')" :error="listErrors('alternatives')"><FormTextarea v-model="form.alternatives" rows="3" dir="auto" /></FormField>
          <FormField name="forbidden" icon="document" :label="label('forbidden')" :error="listErrors('forbidden')"><FormTextarea v-model="form.forbidden" rows="3" dir="auto" /></FormField>
          <FormField name="context" icon="document" :label="label('context')" :error="fieldErrors.context"><FormInput v-model.trim="form.context" maxlength="160" dir="auto" /></FormField>
          <FormField name="notes" icon="document" :label="label('notes')" :error="fieldErrors.notes"><FormTextarea v-model.trim="form.notes" rows="2" maxlength="1000" dir="auto" /></FormField>
          <FormCheckbox icon="confirm" v-model="form.is_required" :label="label('required')" />
        </fieldset>
        <p v-if="actionError" role="alert" class="text-sm text-danger">{{ actionError }}</p>
        <div class="flex flex-wrap gap-3">
          <UiButton icon="save" type="submit" :loading="busy">{{ label('save') }}</UiButton>
          <UiButton icon="close" type="button" variant="secondary" :disabled="busy" @click="editor = null">{{ t('editor.cancel') }}</UiButton>
        </div>
      </UiForm>
    </UiModal>
    <UiConfirmDialog :open="deleting !== null" :title="label('delete_title')" :description="label('delete_description')"
      :confirm-label="label('delete')" :close-on-confirm="false" :loading="busy" @confirm="remove" @cancel="deleting = null">
      <p v-if="actionError" role="alert" class="text-sm text-danger">{{ actionError }}</p>
    </UiConfirmDialog>
  </section>
</template>
