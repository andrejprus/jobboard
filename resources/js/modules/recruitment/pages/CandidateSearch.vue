<script setup>
import { computed, inject, nextTick, onScopeDispose, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { FormCheckbox, FormErrorSummary, FormField, FormInput, FormSelect } from '@/components/forms';
import FormSkillsSelect from '@/components/forms/FormSkillsSelect.vue';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import CandidateSummary from '@/components/candidates/CandidateSummary.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { panel, useCompanyContext, useOperation } from '@/composables/employerWorkspace';
import CandidateSearchFilters from '../components/CandidateSearchFilters.vue';
import CandidateSearchSelection from '../components/CandidateSearchSelection.vue';
import { findCompanyCandidates, loadSavedCandidateSearch, saveCandidateSearch } from '../api/workspace';

const route = useRoute();
const { params, scoped } = useCompanyContext();
const company = inject('selectedEmployerCompany', ref(null));
const canRecommend = computed(() => company.value?.abilities?.includes('jobs.view'));
const { text: t } = useLanguageStore();
const { saving, notice, problem, errors, submit } = useOperation();
const emptyLocation = () => ({ country: null, region: null, city: null });
const location = ref(emptyLocation());
const candidates = ref([]);
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const loading = ref(false);
const error = ref('');
const fieldErrors = ref({});
const { messages: filterMessages } = useFieldValidation(fieldErrors);
const searchQuery = ref('');
const searchMode = ref('keyword');
const selectedSkills = ref([]);
const filters = ref({});
const expanded = ref(false);
const searchName = ref('');
const selected = ref([]);
const savedSearchFailed = ref(false);
const reload = ref(0);
let lookup;
let appliedFilters = {};

const modeOptions = computed(() => [
    { value: 'keyword', label: t('candidate.search.modeKeyword') },
    { value: 'boolean', label: t('candidate.search.modeBoolean') },
]);
const fieldIds = {
    search: 'keywords', search_mode: 'candidate-search-mode', skills: 'candidate-skills',
    country_code: 'candidate-search-location', region_id: 'candidate-search-location-region', city_id: 'candidate-search-location-city',
};

function currentFilters() {
    const { country: country_code, region: region_id, city: city_id } = location.value;
    const search = searchQuery.value.trim();
    const values = {
        ...filters.value, country_code, region_id, city_id,
        search, search_mode: search ? searchMode.value : null,
        skills: selectedSkills.value.map(({ id }) => id),
    };
    if (typeof values.salary_max === 'string') values.salary_max = values.salary_max.replace(',', '.');

    return Object.fromEntries(Object.entries(values)
        .filter(([, value]) => value != null && value !== '' && (!Array.isArray(value) || value.length)));
}

const hasCriteria = computed(() => Object.keys(currentFilters()).length > 0);

async function saveSearch() {
    if (saving.value) return;
    const companyId = route.query.company_id;
    const activeFilters = currentFilters();
    fieldErrors.value = {};
    await submit(async () => {
        await saveCandidateSearch({ name: searchName.value, filters: activeFilters }, { params: params.value });
        if (route.query.company_id === companyId) searchName.value = '';
    }, t('employer.workspace.searchSaved'));
    if (route.query.company_id === companyId) {
        await showFilterErrors(Object.fromEntries(Object.entries(errors.value)
            .filter(([field]) => field.startsWith('filters.'))
            .map(([field, messages]) => [field.slice('filters.'.length), messages])));
    }
}

async function showFilterErrors(messages, signal) {
    fieldErrors.value = messages;
    if (Object.keys(messages).some((field) => !['search', 'search_mode', 'skills'].includes(field.split('.')[0]))) {
        expanded.value = true;
    }
    if (messages.search) {
        await nextTick();
        if (!signal?.aborted) document.getElementById('keywords')?.focus();
    }
}

async function search(targetPage = 1, criteria = currentFilters()) {
    lookup?.abort();
    lookup = new AbortController();
    const { signal } = lookup;
    selected.value = [];
    loading.value = true;
    savedSearchFailed.value = false;
    error.value = '';
    fieldErrors.value = {};
    appliedFilters = criteria;
    try {
        const response = await findCompanyCandidates({
            params: { ...criteria, ...params.value, ...(targetPage > 1 ? { page: targetPage } : {}) }, signal,
        });
        if (signal.aborted) return;
        candidates.value = response.data ?? [];
        page.value = response.current_page ?? 1;
        lastPage.value = response.last_page ?? 1;
        total.value = response.total ?? candidates.value.length;
    } catch (issue) {
        if (signal.aborted) return;
        candidates.value = [];
        error.value = errorMessage(issue, t('candidate.ui.failed-to-search-candidates'));
        await showFilterErrors(validationErrors(issue), signal);
    } finally {
        if (!signal.aborted) loading.value = false;
    }
}

function resetCriteria() {
    filters.value = {};
    searchQuery.value = '';
    searchMode.value = 'keyword';
    selectedSkills.value = [];
    location.value = emptyLocation();
}

function resetSearch() {
    resetCriteria();
    search();
}

watch([() => route.query.company_id, () => route.query.search_id, reload], async ([, searchId], _, onCleanup) => {
    lookup?.abort();
    resetCriteria();
    candidates.value = [];
    selected.value = [];
    searchName.value = '';
    notice.value = '';
    problem.value = '';
    if (typeof searchId !== 'string' || !/^[1-9]\d{0,14}$/.test(searchId)) {
        await search();
        return;
    }

    const controller = new AbortController();
    onCleanup(() => controller.abort());
    loading.value = true;
    error.value = '';
    fieldErrors.value = {};
    try {
        const { data: saved } = await loadSavedCandidateSearch(searchId, { params: params.value, signal: controller.signal });
        if (controller.signal.aborted) return;
        const { search: keywords, search_mode: mode, skills, country_code, region_id, city_id, ...rest } = saved.filters;
        filters.value = rest;
        searchQuery.value = keywords ?? '';
        searchMode.value = mode ?? (keywords ? 'boolean' : 'keyword');
        selectedSkills.value = (skills ?? []).map((id) => saved.skills?.find((skill) => skill.id === Number(id)) ?? { id: Number(id), name: String(id) });
        location.value = { country: country_code ?? null, region: region_id ?? null, city: city_id ?? null };
        expanded.value = expanded.value || Object.keys(rest).length > 0 || Boolean(country_code || region_id || city_id);
        await search(1, saved.filters);
    } catch (issue) {
        if (!controller.signal.aborted) {
            error.value = errorMessage(issue, t('candidate.ui.failed-to-search-candidates'));
            loading.value = false;
            savedSearchFailed.value = true;
        }
    }
}, { immediate: true });

function retrySearch() {
    if (savedSearchFailed.value) reload.value++;
    else search(page.value, appliedFilters);
}

onScopeDispose(() => lookup?.abort());
</script>

<template>
  <PageHeader :title="t('common.ui.candidate-search')" :description="t('candidate.search.intro')">
    <template #actions>
      <UiButton v-if="canRecommend" :to="scoped('/employer/recommended-candidates')" variant="secondary">{{ t('navigation.employer.recommended-candidates') }}</UiButton>
      <UiButton :to="scoped('/employer/saved-searches')" variant="secondary">{{ t('navigation.employer.alerts') }}</UiButton>
      <UiButton :to="scoped('/employer/candidate-lists')" variant="secondary">{{ t('candidate.search.lists') }}</UiButton>
    </template>
  </PageHeader>

  <div :class="panel" class="grid min-w-0 gap-4">
    <form class="grid min-w-0 gap-4" @submit.prevent="search()">
      <FormErrorSummary v-if="Object.keys(fieldErrors).some((field) => field !== 'search')" :errors="fieldErrors" :field-ids="fieldIds"
        :title="t('candidate.search.checkFilters')" focus-on-error />
      <div class="grid min-w-0 gap-4 lg:grid-cols-3">
        <FormField id="candidate-search-mode" :label="t('candidate.search.modeLabel')" :error="fieldErrors.search_mode">
          <FormSelect v-model="searchMode" :options="modeOptions" />
        </FormField>
        <FormField id="keywords" name="search" class="lg:col-span-2"
          :label="t(searchMode === 'boolean' ? 'candidate.ui.keywords-boolean-search' : 'candidate.search.keywords')"
          :description="searchMode === 'boolean' ? t('candidate.search.booleanGuide') : undefined"
          :error="fieldErrors.search">
          <FormInput v-model="searchQuery" :placeholder="searchMode === 'boolean' ? t('candidate.search.expressionExample') : undefined" maxlength="255" />
        </FormField>
      </div>
      <FormField id="candidate-skills" :label="t('candidate.ui.skills-smart-search')" :error="filterMessages('skills')">
        <FormSkillsSelect v-model="selectedSkills" :max-skills="50" />
      </FormField>
      <CandidateSearchFilters v-model:filters="filters" v-model:location="location" v-model:open="expanded" :errors="fieldErrors" />
      <div class="flex flex-wrap gap-2">
        <UiButton type="submit" :loading="loading" :loading-label="t('common.ui.loading')">
          <template #leading><UiIcon name="search" size="button" /></template>
          {{ t('candidate.ui.search-candidates') }}
        </UiButton>
        <UiButton v-if="hasCriteria || Object.keys(appliedFilters).length" variant="secondary" @click="resetSearch">{{ t('jobs.search.reset') }}</UiButton>
      </div>
    </form>
    <form v-if="hasCriteria" class="flex min-w-0 flex-wrap items-end gap-3 border-t border-subtle pt-4" @submit.prevent="saveSearch">
      <FormField id="saved-candidate-search" class="min-w-0" :label="t('employer.workspace.searchName')" :error="errors.name">
        <FormInput v-model.trim="searchName" maxlength="150" required />
      </FormField>
      <UiButton type="submit" variant="secondary" :loading="saving" :loading-label="t('common.ui.loading')">{{ t('employer.workspace.saveSearch') }}</UiButton>
    </form>
    <OperationNotice :notice="notice" :problem="problem" />
  </div>

  <section class="mt-6 min-w-0" :aria-label="t('candidate.search.results')">
    <WorkspaceStatus :loading="loading" :error="Object.keys(fieldErrors).length ? '' : error" @retry="retrySearch">
      <template v-if="candidates.length">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
          <UiHeading class="wrap-anywhere">{{ t('candidate.search.results') }}</UiHeading>
          <p class="text-sm text-secondary" role="status">{{ t('candidate.search.pagination', undefined, { value1: page, value2: lastPage, value3: total }) }}</p>
        </div>
        <div class="mb-3">
          <CandidateSearchSelection :ids="selected" />
        </div>
        <ul class="divide-y divide-subtle rounded-lg border border-subtle bg-surface">
          <li v-for="candidate in candidates" :key="candidate.id" class="flex min-w-0 flex-wrap items-start gap-1" data-test="candidate">
            <CandidateSummary :candidate="candidate" class="min-w-0 flex-1 wrap-anywhere" />
            <FormCheckbox v-model="selected" :value="candidate.id" :disabled="selected.length >= 4 && !selected.includes(candidate.id)"
              class="m-4 min-h-11 max-w-full items-center wrap-anywhere"
              :aria-label="t('candidate.search.selectNamed', undefined, { name: candidate.name })">{{ t('candidate.search.select') }}</FormCheckbox>
          </li>
        </ul>
        <UiPagination class="mt-4" :page="page" :last-page="lastPage" size="md" compact @update:page="search($event, appliedFilters)" />
      </template>
      <StateBlock v-else-if="!Object.keys(fieldErrors).length" :title="t('candidate.ui.no-candidates-found')" />
    </WorkspaceStatus>
  </section>
</template>
