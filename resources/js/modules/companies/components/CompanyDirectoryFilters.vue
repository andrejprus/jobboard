<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import { computed, ref, watch } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import CompanyAdvancedFilters from './public/CompanyAdvancedFilters.vue';
import { listPublicCompanies } from '../api';
import { selectedFilters, sortKeys, toQuery } from './public/directoryCriteria';
import type { CompanyDirectorySelection } from './public/directoryCriteria';

const props = defineProps<{
    filters: CompanyDirectorySelection;
    errors: Record<string, string[]>;
    busy: boolean;
}>();
const emit = defineEmits<{ apply: [selection: CompanyDirectorySelection]; clear: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const draft = ref<CompanyDirectorySelection>({ ...props.filters });
const advanced = ref(false);
const selection = computed(() => selectedFilters(draft.value));
const companyScope = computed(() => toQuery({ ...selection.value, q: undefined }));
const contextKey = computed(() => JSON.stringify(companyScope.value));

async function loadSuggestions(query: string, signal: AbortSignal) {
    const { data } = await listPublicCompanies({ params: { ...companyScope.value, q: query }, signal });
    if (signal.aborted) return [];
    return data.data.map(({ name }) => ({ value: name, icon: 'companies' }));
}

watch(() => props.filters, (next) => { draft.value = { ...next }; });

const industry = useReferenceOptions('industries', { locale: () => language.current, maxPages: 5 });
const primaryIndustry = computed(() => industry.options.value.filter(({ parent_id, value }) =>
    parent_id === null || value === draft.value.industry_id));
const location = computed({
    get: () => ({ country: draft.value.country_code ?? null, region: draft.value.region_id ?? null, city: draft.value.city_ids?.length === 1 ? draft.value.city_ids[0] : null }),
    set: (value: { country: string | null; region: number | null; city: number | null }) => {
        Object.assign(draft.value, { country_code: value.country, region_id: value.region, city_ids: value.city === null ? [] : [value.city] });
    },
});
const label = (name: string) => {
    const keys: Record<string, string> = {
        q: 'common.fields.search', country_code: 'geography.country', region_id: 'geography.region', city_ids: 'geography.city',
        size: 'company.editor.field.size', verified: 'jobs.search.verifiedCompany', industry_id: 'company.editor.field.industry',
        has_jobs: 'company.directory.hiringOnly',
    };
    return t(keys[name] ?? 'company.directory.field.' + name);
};
const sortOptions = computed(() => sortKeys.map((value) => ({ value, label: t('company.directory.sort.' + value) })));
const chips = computed(() => Object.keys(toQuery(props.filters)).filter((name) => name !== 'sort')
    .map((name) => ({ name: name as keyof CompanyDirectorySelection, label: label(name) })));
const canClear = computed(() => Object.keys(toQuery(draft.value)).length || Object.keys(toQuery(props.filters)).length);

function clear() {
    draft.value = {};
    emit('clear');
}

function remove(name: keyof CompanyDirectorySelection) {
    const next = { ...props.filters };
    delete next[name];
    if (name === 'country_code') delete next.region_id;
    if (name === 'country_code' || name === 'region_id') delete next.city_ids;
    if (name === 'category_id') delete next.subcategory_id;
    if (name === 'category_id' || name === 'subcategory_id') delete next.profession_id;
    if (name === 'category_id' || name === 'subcategory_id' || name === 'profession_id') delete next.specialization_id;
    emit('apply', next);
}
</script>

<template>
    <UiForm validation-route="audience.public.companies.index" :validation-values="selection" class="ui-surface space-y-4 p-4 sm:p-5" :aria-label="t('common.ui.apply-filters')"
        @submit="emit('apply', selection)">
        <FormField icon="search" id="company-directory-query" name="q" :label="label('q')" :error="errors.q">
            <FormSearchActions>
                <FormAutocomplete v-model="draft.q" type="search" icon="companies" maxlength="100"
                    :load-suggestions="loadSuggestions" :context-key="contextKey" />
                <template #actions>
                    <UiButton icon="filters" type="submit" :disabled="busy" :title="t('common.ui.apply-filters')">
                        <span class="sr-only sm:not-sr-only">{{ t('common.ui.apply-filters') }}</span>
                    </UiButton>
                    <UiButton icon="restore" v-if="canClear" variant="secondary" :title="t('jobs.search.reset')" @click="clear">
                        <span class="sr-only sm:not-sr-only">{{ t('jobs.search.reset') }}</span>
                    </UiButton>
                </template>
            </FormSearchActions>
        </FormField>
        <FormLocationSelect v-model="location" />
        <p v-if="errors.country_code?.length || errors.region_id?.length || errors.city_ids?.length" role="alert" class="text-danger">
            {{ [...(errors.country_code ?? []), ...(errors.region_id ?? []), ...(errors.city_ids ?? [])].join(' ') }}
        </p>
        <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <FormField id="company-directory-industry" name="industry_id" :label="label('industry_id')"
                :loading="industry.loading.value" :error="errors.industry_id ?? (industry.error.value ? t('common.reference.unavailable') : undefined)">
                <FormSelect v-model="draft.industry_id" :options="primaryIndustry" :placeholder="t('company.editor.selectIndustry')" />
                <UiButton icon="refresh" v-if="industry.error.value" variant="ghost" size="sm" @click="industry.reload">{{ t('common.retry') }}</UiButton>
            </FormField>
            <FormField id="company-directory-size" name="size" :label="label('size')" :error="errors.size">
                <FormInput v-model="draft.size" maxlength="100" />
            </FormField>
            <FormField id="company-directory-order" name="sort" :label="t('company.directory.sortLabel')" :error="errors.sort">
                <FormSelect v-model="draft.sort" :options="sortOptions" :placeholder="t('company.directory.sort.relevance')" />
            </FormField>
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
            <FormCheckbox icon="security" v-model="draft.verified" :label="label('verified')" />
            <FormCheckbox icon="jobs" v-model="draft.has_jobs" :label="label('has_jobs')" />
            <UiButton :icon="advanced ? 'collapse' : 'expand'" variant="secondary"
                :aria-expanded="advanced" aria-controls="company-directory-advanced" @click="advanced = !advanced">
                {{ t('company.directory.advanced') }}
            </UiButton>
        </div>
        <div id="company-directory-advanced" v-show="advanced">
            <CompanyAdvancedFilters v-if="advanced" v-model="draft" :errors="errors" />
        </div>
        <ul v-if="chips.length" class="ui-wrap">
            <li v-for="chip in chips" :key="chip.name">
                <UiButton icon="close" size="sm" variant="secondary" :aria-description="t('company.directory.removeFilter', undefined, { filter: chip.label })" @click="remove(chip.name)">
                    {{ chip.label }}
                </UiButton>
            </li>
        </ul>
    </UiForm>
</template>
