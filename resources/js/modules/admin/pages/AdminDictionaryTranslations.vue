<script setup lang="ts">
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import TranslationExcerpt from '../components/TranslationExcerpt.vue';
import TranslationSearchField from '../components/TranslationSearchField.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { TranslationStatus } from '@/generated/enums';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import type { TranslationRow } from '../translation-workspace/api';
import { dictionaryFieldLabels, dictionaryTranslationApi, type DictionaryEntry, type DictionaryField, type DictionaryTarget } from '../translation-workspace/dictionaries';
import { statusTone } from '../translation-workspace/presentation';

const DictionaryTranslationEditor = defineAsyncComponent(() => import('../translation-workspace/DictionaryTranslationEditor.vue'));

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const kind = ref('');
const locale = ref('');
const search = ref('');
const query = ref('');
const page = ref(1);
const selected = ref<{ target: DictionaryTarget; row: TranslationRow } | null>(null);
const viewer = computed(() => (auth.user as { id: number } | null)?.id);

const metadata = useQuery({
    queryKey: computed(() => ['admin', viewer.value, language.current, 'dictionary-translation-metadata'] as const),
    queryFn: ({ signal }) => dictionaryTranslationApi.metadata(signal),
    gcTime: 0,
    retry: false,
});
const entries = useQuery({
    queryKey: computed(() => ['admin', viewer.value, language.current, 'dictionary-translations', kind.value, locale.value, query.value, page.value] as const),
    queryFn: ({ signal, queryKey: [, , , , selectedKind, locale, q, page] }) =>
        dictionaryTranslationApi.entries(selectedKind, { locale, ...(q && { q }), page }, signal),
    enabled: computed(() => Boolean(kind.value && locale.value)),
    gcTime: 0,
    retry: false,
});

const nameLabels: Readonly<Record<string, string>> = {
    countries: 'geography.countries',
    regions: 'geography.regions',
    cities: 'geography.cities',
};
const kindLabel = (value: string) => t(nameLabels[value] ?? `admin.references.kinds.${value}`, value);
const fieldLabel = (field: DictionaryField) => t(dictionaryFieldLabels[field]);
const statusLabel = (status: TranslationStatus) => t(`enums.translation_status.${status}.label`, status);
const groups = computed(() => metadata.data.value?.data.kinds ?? []);
const locales = computed(() => metadata.data.value?.data.locales ?? []);
const kindOptions = computed(() => groups.value.map(({ id }) => ({ value: id, label: kindLabel(id) })));
const localeOptions = computed(() => locales.value.map(({ code, name }) => ({ value: code, label: name })));
const fields = computed(() => groups.value.find(({ id }) => id === kind.value)?.fields ?? []);
const searchNames = computed(() => entries.isFetching.value || entries.error.value
    ? [] : (entries.data.value?.data ?? []).map(row => row.name));
const columns = computed(() => [
    { key: 'source', labelKey: 'admin.translations.source' },
    ...fields.value.map((field) => ({ key: field, labelKey: dictionaryFieldLabels[field] })),
]);
const entry = (row: unknown) => row as DictionaryEntry;
const fieldEntry = (row: unknown, field: DictionaryField) => entry(row).fields[field];
const fieldStatus = (row: unknown, field: DictionaryField) => fieldEntry(row, field)?.status ?? TranslationStatus.Missing;

watch([groups, locales], ([kinds, languages]) => {
    if (!kinds.some(({ id }) => id === kind.value)) kind.value = kinds[0]?.id ?? '';
    if (!languages.some(({ code }) => code === locale.value)) {
        locale.value = languages.find(({ is_default }) => is_default)?.code ?? languages[0]?.code ?? '';
    }
}, { immediate: true });
watch([kind, locale, query], () => { page.value = 1; }, { flush: 'sync' });

function find() {
    query.value = search.value.trim();
    page.value = 1;
}
function clear() {
    search.value = '';
    find();
}
function open(row: unknown, field: DictionaryField) {
    const record = entry(row);
    const translation = record.fields[field];
    if (!translation) return;
    selected.value = { target: { kind: kind.value, entry: record.id, field }, row: translation };
}
</script>

<template>
  <UiRegion as="section" class="min-w-0 space-y-5">
    <AdminPageHeader :title="t('admin.translations.dictionaries.title')" :description="t('admin.translations.dictionaries.description')" />
    <StateBlock v-if="metadata.isPending.value" state="loading" />
    <StateBlock v-else-if="metadata.error.value" state="error" :message="errorMessage(metadata.error.value)"
      :action-label="t('common.retry')" @action="metadata.refetch()" />
    <StateBlock v-else-if="!locales.length" :title="t('admin.translations.noLanguages')" />
    <StateBlock v-else-if="!groups.length" :title="t('admin.translations.empty')" />
    <template v-else>
      <UiCard as="section" :aria-label="t('admin.ui.catalog-filters')">
        <UiForm validation-route="audience.admin.translation-workspace.dictionaries.index" class="space-y-3" @submit="find">
          <UiRegion class="grid gap-3 sm:grid-cols-2">
            <FormField icon="category" id="dictionary-translation-kind" :label="t('admin.translations.dictionaries.kind')">
              <FormSelect v-model="kind" :options="kindOptions" />
            </FormField>
            <FormField name="locale" icon="languages" id="dictionary-translation-locale" :label="t('candidate.settings.language')">
              <FormSelect v-model="locale" flag-kind="language" :options="localeOptions" />
            </FormField>
          </UiRegion>
          <TranslationSearchField id="dictionary-translation-search" v-model="search" :label="t('admin.translations.dictionaries.search')"
            :suggestions="searchNames" :pending="entries.isFetching.value" :context-key="[viewer, kind, locale, page].join('/')"
            :maxlength="100" :clearable="Boolean(search || query)" @clear="clear" />
        </UiForm>
      </UiCard>
      <UiDataTable table-key="admin.dictionary-translations" v-model:page="page" :columns="columns" :rows="entries.data.value?.data ?? []" row-key="id"
        :row-label="(row: unknown) => entry(row).name"
        :caption="t('admin.translations.dictionaries.title')" :last-page="entries.data.value?.meta.last_page ?? 1"
        :total="entries.data.value?.meta.total" :loading="entries.isPending.value && entries.isFetching.value"
        :error="entries.error.value ? errorMessage(entries.error.value) : ''" :empty-title="t('admin.translations.empty')"
        :empty-message="t('admin.translations.emptyHelp')" @retry="entries.refetch()">
        <template #cell-source="{ row }">
          <UiRegion class="min-w-0 space-y-1">
            <UiRegion class="ui-row">
              <UiCountryFlag v-if="kind === 'countries'" :code="entry(row).code" />
              <UiText as="bdi" inherit class="wrap-anywhere font-semibold">{{ entry(row).name }}</UiText>
            </UiRegion>
            <UiText inherit v-if="entry(row).parent_id !== null && entry(row).parent_kind" class="wrap-anywhere text-sm text-secondary">
              {{ t('admin.translations.dictionaries.parent') }}
              <UiText as="bdi" inherit>{{ kindLabel(entry(row).parent_kind!) }} #{{ entry(row).parent_id }}</UiText>
            </UiText>
          </UiRegion>
        </template>
        <template v-for="field in fields" :key="field" #[`cell-${field}`]="{ row }">
          <UiRegion v-if="fieldEntry(row, field)" class="min-w-0 space-y-2">
            <UiBadge :variant="statusTone(fieldStatus(row, field))">{{ statusLabel(fieldStatus(row, field)) }}</UiBadge>
            <TranslationExcerpt :text="fieldEntry(row, field)?.text" :locale="locale" />
            <UiButton icon="view" variant="secondary" size="sm"
              :aria-label="[t('common.ui.open'), t('admin.translations.dictionaries.editField', undefined, { field: fieldLabel(field), name: entry(row).name })].join(' · ')"
              @click="open(row, field)">{{ t('common.ui.open') }}</UiButton>
          </UiRegion>
        </template>
      </UiDataTable>
    </template>
    <DictionaryTranslationEditor v-if="selected" :target="selected.target" :row="selected.row" @close="selected = null" @updated="entries.refetch()" />
  </UiRegion>
</template>
