<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { pagePath } from '../../../router/pagePath.ts';
import UiForm from '@/components/forms/UiForm.vue';
import '@/../scss/layouts/_candidate-search.scss';
import { computed, inject, nextTick, onScopeDispose, ref, useTemplateRef, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useQueryClient } from '@tanstack/vue-query';
import { loadReferencePage } from '@/api/references';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { FormErrorSummary, FormField, FormInput } from '@/components/forms';
import FormSkillsSelect from '@/components/forms/FormSkillsSelect.vue';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import CandidateCard from '@/components/candidates/CandidateCard.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { panel, useCompanyContext, useOperation } from '@/composables/employerWorkspace';
import CandidateBooleanSearch from '../components/CandidateBooleanSearch.vue';
import CandidateQuickPreview from '../components/CandidateQuickPreview.vue';
import CandidateSearchFilters from '../components/CandidateSearchFilters.vue';
import CandidateSearchSelection from '../components/CandidateSearchSelection.vue';
import { findCompanyCandidates, loadSavedCandidateSearch, removeCandidateFavorite, saveCandidateFavorite, saveCandidateSearch } from '../api/workspace';

const route = useRoute();
const client = useQueryClient();
const auth = useAuthStore();
const { companyId, scoped } = useCompanyContext();
const company = inject('selectedEmployerCompany', ref(null));
const activeCompanyId = computed(() => {
    const id = companyId.value ?? company.value?.id ?? auth.user?.company?.id;
    return id == null ? null : String(id);
});
const params = computed(() => activeCompanyId.value ? { company_id: activeCompanyId.value } : {});
const canRecommend = computed(() => company.value?.abilities?.includes('jobs.view'));
const language = useLanguageStore();
const { text: t } = language;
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
const selection = useTemplateRef('selection');
const columns = useTemplateRef('columns');
const inlinePreview = ref(false);
const preview = shallowRef(null);
const previewCandidate = computed(() => preview.value && preview.value.companyId === activeCompanyId.value && preview.value.viewerId === auth.user?.id
    ? candidates.value.find(({ id }) => id === preview.value.id)
    : undefined);
let previewTrigger;
const favoritePending = ref(new Set());
const favoriteError = ref('');
const savedSearchFailed = ref(false);
const reload = ref(0);
let lookup;
let appliedFilters = {};
let requestedPage = 1;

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
    const company = activeCompanyId.value;
    const activeFilters = currentFilters();
    fieldErrors.value = {};
    await submit(async () => {
        await saveCandidateSearch({ name: searchName.value, filters: activeFilters }, { params: params.value });
        if (activeCompanyId.value === company) searchName.value = '';
    }, t('employer.workspace.searchSaved'));
    if (activeCompanyId.value === company) {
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

async function search(targetPage = 1, criteria = currentFilters(), preserveSelection = false, refreshLocale = false) {
    lookup?.abort();
    lookup = new AbortController();
    const { signal } = lookup;
    if (!refreshLocale) closePreview(false);
    if (!preserveSelection) selected.value = [];
    requestedPage = targetPage;
    if (!refreshLocale || !candidates.value.length) loading.value = true;
    savedSearchFailed.value = false;
    error.value = '';
    fieldErrors.value = {};
    appliedFilters = criteria;
    try {
        const requestParams = { ...criteria, ...params.value, ...(targetPage > 1 ? { page: targetPage } : {}) };
        const response = await client.fetchQuery({
            queryKey: ['employer-candidate-search', auth.user?.id, language.current, requestParams],
            queryFn: ({ signal: querySignal }) => findCompanyCandidates({ params: requestParams, signal: AbortSignal.any([signal, querySignal]) }),
            staleTime: 0, gcTime: 0, retry: false,
        });
        if (signal.aborted) return;
        candidates.value = response.data ?? [];
        if (preview.value && !previewCandidate.value) closePreview(false);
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

function select(candidateId) {
    if (selected.value.includes(candidateId)) selected.value = selected.value.filter((id) => id !== candidateId);
    else selected.value = [...selected.value, candidateId];
}

function showPreview(candidate, trigger) {
    if (previewCandidate.value?.id === candidate.id) {
        closePreview();
        return;
    }
    preview.value = { id: candidate.id, companyId: activeCompanyId.value, viewerId: auth.user?.id };
    previewTrigger = trigger;
}

function closePreview(restore = true) {
    const trigger = previewTrigger;
    preview.value = null;
    previewTrigger = undefined;
    if (restore && trigger) void nextTick(() => trigger.isConnected && trigger.focus({ preventScroll: true }));
}

async function addPreviewToList() {
    const context = preview.value;
    if (!context || !previewCandidate.value) return;
    closePreview();
    await nextTick();
    if (activeCompanyId.value === context.companyId && auth.user?.id === context.viewerId) selection.value?.openLists([context.id]);
}

async function toggleFavorite(candidate) {
    if (favoritePending.value.has(candidate.id)) return;
    favoritePending.value.add(candidate.id);
    favoriteError.value = '';
    const company = activeCompanyId.value;
    const saved = !candidate.search_actions.is_favorite;
    const operation = saved ? saveCandidateFavorite : removeCandidateFavorite;
    try {
        await operation(candidate.id, { params: params.value });
        if (company === activeCompanyId.value) {
            for (const result of candidates.value.filter(({ id }) => id === candidate.id)) {
                result.search_actions.is_favorite = saved;
            }
        }
    } catch (issue) {
        if (company === activeCompanyId.value) favoriteError.value = errorMessage(issue, t('errors.actionFailed'));
    } finally {
        favoritePending.value.delete(candidate.id);
    }
}

watch(() => columns.value?.element, (element, _, onCleanup) => {
    if (!element) return;
    const measure = () => {
        inlinePreview.value = getComputedStyle(element).getPropertyValue('--candidate-preview-inline').trim() === '1';
    };
    measure();
    let frame = 0;
    const observer = new ResizeObserver(() => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(measure);
    });
    observer.observe(element);
    onCleanup(() => {
        cancelAnimationFrame(frame);
        observer.disconnect();
    });
}, { flush: 'post' });

watch([activeCompanyId, () => auth.user?.id, () => route.query.search_id, reload], async ([, , searchId], _, onCleanup) => {
    lookup?.abort();
    lookup = undefined;
    resetCriteria();
    candidates.value = [];
    selected.value = [];
    closePreview(false);
    favoriteError.value = '';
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

watch(() => language.current, async (locale, _, onCleanup) => {
    // Re-fetch the applied request, leaving the unsent draft and the active preview in place.
    if (lookup && !savedSearchFailed.value) void search(requestedPage, appliedFilters, true, true);
    const ids = selectedSkills.value.map(({ id }) => id);
    if (!ids.length) return;
    const request = new AbortController();
    onCleanup(() => request.abort());
    try {
        const names = new Map();
        const pageSize = 20;
        for (let offset = 0; offset < ids.length; offset += pageSize) {
            const { data } = await loadReferencePage('skills', {
                params: { ids: ids.slice(offset, offset + pageSize), locale, per_page: pageSize }, signal: request.signal,
            });
            if (request.signal.aborted) return;
            for (const { id, name } of data.data) names.set(id, name);
        }
        selectedSkills.value = selectedSkills.value.map((skill) => ({ ...skill, name: names.get(skill.id) ?? skill.name }));
    } catch {
        // The selected skill IDs still apply if a localized name is unavailable.
    }
});

onScopeDispose(() => lookup?.abort());
</script>

<template>
  <UiRegion class="candidate-search w-full min-w-0 max-w-none">
  <PageHeader :title="t('common.ui.candidate-search')" :description="t('candidate.search.intro')">
    <template #actions>
      <UiButton icon="candidate-search" v-if="canRecommend" :to="scoped(pagePath('employer.recommended-candidates'))" variant="secondary">{{ t('navigation.employer.recommended-candidates') }}</UiButton>
      <UiButton icon="notifications" :to="scoped(pagePath('employer.saved-searches'))" variant="secondary">{{ t('navigation.employer.alerts') }}</UiButton>
      <UiButton icon="list-details" :to="scoped(pagePath('employer.candidate-lists'))" variant="secondary">{{ t('candidate.search.lists') }}</UiButton>
    </template>
  </PageHeader>

  <UiForm :class="panel" class="w-full min-w-0 max-w-none space-y-3" validation-route="audience.employer.candidate-search" @submit="search()">
    <CandidateBooleanSearch :key="activeCompanyId" v-model="searchQuery" v-model:mode="searchMode" :candidates="loading ? [] : candidates"
      :error="fieldErrors.search" :mode-error="fieldErrors.search_mode">
      <template #actions>
        <UiButton type="submit" :loading="loading" :loading-label="t('common.ui.loading')">
          <template #leading><UiIcon name="search" size="button" /></template>
          {{ t('candidate.ui.search-candidates') }}
        </UiButton>
        <UiButton icon="restore" v-if="hasCriteria || Object.keys(appliedFilters).length" variant="ghost" @click="resetSearch">{{ t('jobs.search.reset') }}</UiButton>
      </template>
    </CandidateBooleanSearch>
  </UiForm>

  <UiRegion ref="columns" class="candidate-search-columns mt-4 w-full min-w-0 max-w-none" :data-preview="Boolean(previewCandidate && inlinePreview)">
    <UiRegion as="aside" :class="panel" class="min-w-0 space-y-4" aria-labelledby="candidate-filters-heading">
      <UiHeading id="candidate-filters-heading">{{ t('candidate.search.filters') }}</UiHeading>
      <UiForm class="min-w-0 space-y-3" validation-route="audience.employer.candidate-search" @submit="search()">
        <FormErrorSummary v-if="Object.keys(fieldErrors).some((field) => !['search', 'search_mode'].includes(field))"
          :errors="fieldErrors" :field-ids="fieldIds" :title="t('candidate.search.checkFilters')" focus-on-error />
        <FormField name="skills" icon="search" id="candidate-skills" :label="t('candidate.ui.skills-smart-search')" :error="filterMessages('skills')">
          <FormSkillsSelect v-model="selectedSkills">
            <template #actions>
              <UiButton icon="filters" type="submit" :loading="loading" :loading-label="t('common.ui.loading')">{{ t('common.ui.apply-filters') }}</UiButton>
            </template>
          </FormSkillsSelect>
        </FormField>
        <CandidateSearchFilters v-model:filters="filters" v-model:location="location" v-model:open="expanded" :errors="fieldErrors" />
      </UiForm>
      <UiForm validation-route="audience.employer.saved-searches.store" v-if="hasCriteria" class="space-y-3 border-t border-subtle pt-4" @submit="saveSearch">
        <FormField name="name" icon="search" id="saved-candidate-search" :label="t('employer.workspace.searchName')" :error="errors.name">
          <FormInput v-model.trim="searchName" :maxlength="150" required />
        </FormField>
        <UiButton icon="save" type="submit" variant="secondary" :loading="saving" :loading-label="t('common.ui.loading')">{{ t('employer.workspace.saveSearch') }}</UiButton>
      </UiForm>
      <OperationNotice :notice="notice" :problem="problem" />
    </UiRegion>

    <UiRegion as="section" class="min-w-0" aria-labelledby="candidate-results-heading">
      <UiRegion layout="actions" class="mb-3 items-baseline justify-between">
        <UiHeading id="candidate-results-heading">{{ t('candidate.search.results') }}</UiHeading>
        <UiText inherit v-if="!loading && !error" class="text-sm text-secondary" role="status">{{ t('candidate.search.pagination', undefined, { value1: page, value2: lastPage, value3: total }) }}</UiText>
      </UiRegion>
      <UiRegion v-if="candidates.length && !loading" class="mb-3">
        <CandidateSearchSelection ref="selection" :ids="selected" />
      </UiRegion>
      <OperationNotice :problem="favoriteError" />
      <WorkspaceStatus :loading="loading" :error="Object.keys(fieldErrors).length ? '' : error" @retry="retrySearch">
        <template v-if="candidates.length">
          <UiRecordList class="grid min-w-0 gap-3" :items="candidates"
            item-class="min-w-0" item-test="candidate" v-slot="{ item: candidate }">
            <CandidateCard :candidate="candidate" :to="scoped(pagePath('employer.candidate-detail', { id: candidate.id }))" :selected="selected.includes(candidate.id)"
              :previewing="previewCandidate?.id === candidate.id" :saving="favoritePending.has(candidate.id)"
              @select="select(candidate.id)" @favorite="toggleFavorite(candidate)" @preview="showPreview(candidate, $event)" />
          </UiRecordList>
          <UiPagination class="mt-4" :page="page" :last-page="lastPage" size="md" compact @update:page="search($event, appliedFilters, true)" />
        </template>
        <StateBlock v-else-if="!Object.keys(fieldErrors).length" :title="t('candidate.ui.no-candidates-found')">
          <template v-if="hasCriteria" #action>
            <UiButton icon="restore" variant="secondary" @click="resetSearch">{{ t('jobs.search.reset') }}</UiButton>
          </template>
        </StateBlock>
      </WorkspaceStatus>
    </UiRegion>
    <CandidateQuickPreview v-if="previewCandidate" :key="previewCandidate.id" :candidate="previewCandidate" :company-id="activeCompanyId" :inline="inlinePreview"
      @close="closePreview()" @add-to-list="addPreviewToList" />
  </UiRegion>
  </UiRegion>
</template>
