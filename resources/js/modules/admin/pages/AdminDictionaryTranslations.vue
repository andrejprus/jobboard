<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { TranslationStatus } from '@/generated/enums';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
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
const localeOptions = computed(() => locales.value.map(({ code, name }) => ({ value: code, label: `${name} (${code})` })));
const fields = computed(() => groups.value.find(({ id }) => id === kind.value)?.fields ?? []);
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
  <section class="min-w-0 space-y-5">
    <PageHeader :title="t('admin.translations.dictionaries.title')" :description="t('admin.translations.dictionaries.description')" />
    <StateBlock v-if="metadata.isPending.value" state="loading" />
    <StateBlock v-else-if="metadata.error.value" state="error" :message="errorMessage(metadata.error.value)"
      :action-label="t('common.retry')" @action="metadata.refetch()" />
    <StateBlock v-else-if="!locales.length" :title="t('admin.translations.noLanguages')" />
    <StateBlock v-else-if="!groups.length" :title="t('admin.translations.empty')" />
    <template v-else>
      <UiCard as="section" :aria-label="t('admin.ui.catalog-filters')">
        <UiForm validation-route="audience.admin.translation-workspace.dictionaries.index" class="space-y-3" @submit="find">
          <div class="grid gap-3 sm:grid-cols-2">
            <FormField icon="category" id="dictionary-translation-kind" :label="t('admin.translations.dictionaries.kind')">
              <FormSelect v-model="kind" :options="kindOptions" />
            </FormField>
            <FormField name="locale" icon="languages" id="dictionary-translation-locale" :label="t('candidate.settings.language')">
              <FormSelect v-model="locale" flag-kind="language" :options="localeOptions" />
            </FormField>
          </div>
          <div class="flex flex-wrap items-end gap-3">
            <FormField name="q" icon="search" id="dictionary-translation-search" class="min-w-0 flex-1" :label="t('admin.translations.dictionaries.search')">
              <FormSearchActions>
                <FormSearchInput v-model="search" maxlength="100" />
                <template #actions>
                  <UiButton icon="search" type="submit" variant="secondary">{{ t('common.ui.search') }}</UiButton>
                  <UiButton icon="restore" v-if="search || query" variant="ghost" @click="clear"><span class="sr-only sm:not-sr-only">{{ t('admin.translations.clearFilters') }}</span></UiButton>
                </template>
              </FormSearchActions>
            </FormField>
          </div>
        </UiForm>
      </UiCard>
      <UiDataTable table-key="admin.dictionary-translations" v-model:page="page" :columns="columns" :rows="entries.data.value?.data ?? []" row-key="id"
        :row-label="(row: unknown) => entry(row).name"
        :caption="t('admin.translations.dictionaries.title')" :last-page="entries.data.value?.meta.last_page ?? 1"
        :total="entries.data.value?.meta.total" :loading="entries.isPending.value && entries.isFetching.value"
        :error="entries.error.value ? errorMessage(entries.error.value) : ''" :empty-title="t('admin.translations.empty')"
        :empty-message="t('admin.translations.emptyHelp')" @retry="entries.refetch()">
        <template #cell-source="{ row }">
          <div class="min-w-0 space-y-1">
            <div class="flex items-center gap-2">
              <UiCountryFlag v-if="kind === 'countries'" :code="entry(row).code" />
              <bdi class="wrap-anywhere font-semibold">{{ entry(row).name }}</bdi>
            </div>
            <bdi class="block break-all text-sm text-secondary">{{ entry(row).code }}</bdi>
            <p v-if="entry(row).parent_id !== null && entry(row).parent_kind" class="wrap-anywhere text-sm text-secondary">
              {{ t('admin.translations.dictionaries.parent') }}
              <bdi>{{ kindLabel(entry(row).parent_kind!) }} #{{ entry(row).parent_id }}</bdi>
            </p>
          </div>
        </template>
        <template v-for="field in fields" :key="field" #[`cell-${field}`]="{ row }">
          <div v-if="fieldEntry(row, field)" class="min-w-0 space-y-2">
            <UiBadge :variant="statusTone(fieldStatus(row, field))">{{ statusLabel(fieldStatus(row, field)) }}</UiBadge>
            <p v-if="fieldEntry(row, field)?.text" :lang="locale" dir="auto" class="line-clamp-3 whitespace-pre-wrap wrap-anywhere">
              {{ fieldEntry(row, field)?.text }}
            </p>
            <p v-else class="text-sm text-secondary">{{ t('admin.translations.noValue') }}</p>
            <UiButton icon="view" variant="secondary" size="sm"
              :aria-label="[t('common.ui.open'), t('admin.translations.dictionaries.editField', undefined, { field: fieldLabel(field), name: entry(row).name })].join(' · ')"
              @click="open(row, field)">{{ t('common.ui.open') }}</UiButton>
          </div>
        </template>
      </UiDataTable>
    </template>
    <DictionaryTranslationEditor v-if="selected" :target="selected.target" :row="selected.row" @close="selected = null" @updated="entries.refetch()" />
  </section>
</template>
