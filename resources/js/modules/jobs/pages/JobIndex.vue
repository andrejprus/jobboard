<script setup lang="ts">
import UiText from '@/components/ui/UiText.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import JobSearchFailure from '../components/JobSearchFailure.vue';
import JobSearchLayout, { type PreviewMode } from '../components/JobSearchLayout.vue';
import { computed, defineAsyncComponent, nextTick, ref, useTemplateRef, shallowRef, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { JobSearchSort } from '@/generated/enums';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { useJobFilterRemoval } from '../composables/useJobFilterRemoval';
import { useJobSearchResults } from '../composables/useJobSearchResults';
import { useSavedJobSearch } from '../composables/useSavedJobSearch';
import type { SavedJobSearch } from '@/types/openapi.generated';
import JobList from '@/components/jobs/JobList.vue';
import JobListSkeleton from '@/components/jobs/JobListSkeleton.vue';
import JobSearchEmptyState from '@/components/jobs/JobSearchEmptyState.vue';
import JobResultsHeader from '../components/JobResultsHeader.vue';
import JobSearchHero from '../components/JobSearchHero.vue';
import {
    flagFilters, hasFilters, isSalarySort, jobSearchFiltersId, listFilters, sameFilters, sameSidebarFilters, savedSearchLocation, scalarFilters, searchPage,
    searchQuery, searchSelection, withoutFilter, withLocation, withSalaryUnits, type FlagFilter, type SearchSelection, type SearchSort,
} from '../utils/searchFilters';

const UztVacancies = defineAsyncComponent(() => import('../components/UztVacancies.vue'));
const PartnerVacancies = defineAsyncComponent(() => import('../components/PartnerVacancies.vue'));
const partnerCountries = ['LV', 'SE'] as const;
function countryLink(code: string) {
    const next = withLocation(filters.value, { country: filters.value.country_code === code ? null : code, region: null, city: null });
    return { name: route.name, query: resultQuery(next) };
}
const OccupationProfile = defineAsyncComponent(() => import('../components/OccupationProfile.vue'));

const JobFilterDrawer = defineAsyncComponent(() => import('../components/JobFilterDrawer.vue'));
const JobFilterChips = defineAsyncComponent(() => import('../components/JobFilterChips.vue'));
const JobFilters = defineAsyncComponent(() => import('../components/JobFilters.vue'));
const JobQuickPreview = defineAsyncComponent(() => import('../components/JobQuickPreview.vue'));
const SavedSearchDialog = defineAsyncComponent(() => import('../components/SavedSearchDialog.vue'));
const props = defineProps<{ candidate?: boolean }>();
const searchValidationRoute = computed(() => props.candidate ? 'audience.candidate.jobs' : 'legacy.jobs.index');
const route = useRoute();
const router = useRouter();
const localeQuery = computed(() => typeof route.query.lang === 'string' ? { lang: route.query.lang } : {});
const history = router.options.history;
const savedResultsScroll = history.state.jobSearchScroll;
let scrollToRestore = typeof savedResultsScroll === 'number' ? savedResultsScroll : undefined;
const auth = useAuthStore();
const language = useLanguageStore();
const platform = usePlatformUi();
const { text: t } = language;
const drawer = ref(false);
const layout = useTemplateRef<InstanceType<typeof JobSearchLayout>>('layout');
const previewMode = ref<PreviewMode>('none');
const saveOpen = ref(false);
const notice = ref(false);
const filters = computed<SearchSelection>((previous) => {
    const current = searchSelection(route.query);
    return previous && sameFilters(previous, current) ? previous : current;
});
const activeFilterCount = computed(() =>
    scalarFilters.filter((key) => key !== 'q' && filters.value[key]).length
    + flagFilters.filter((key) => filters.value[key]).length
    + listFilters.reduce((total, key) => total + (filters.value[key]?.length ?? 0), 0));
const filterDraft = shallowRef<SearchSelection>();
const keywordDraft = ref<string>();
const draft = computed<SearchSelection>(() => ({ ...(filterDraft.value ?? filters.value), q: keywordDraft.value ?? filters.value.q }));
const { active: savedSearch, changed, pending: findingSearch, failed: lookupFailed, retry: retryLookup, remember } =
    useSavedJobSearch(() => Boolean(props.candidate), draft);
const savingChanges = ref(false);
const saveError = ref('');
const page = computed(() => searchPage(route.query));
const advanced = computed(() => route.query.advanced === '1');
const preview = computed(() => typeof route.query.preview === 'string' ? route.query.preview : undefined);
const { jobs, partners, external, meta, labels, updateLabels, loading, error, errorState, fieldErrors, fieldMessages, retry } =
    useJobSearchResults(filters, page, () => props.candidate, (lastPage) => resultQuery(filters.value, lastPage));
const { rememberParents, remove, failed: removalFailed } = useJobFilterRemoval(filters, apply);
const sort = computed<SearchSort>({
    get: () => filters.value.sort ?? JobSearchSort.Relevance,
    set: (value) => {
        const next = { ...filters.value, sort: value === JobSearchSort.Relevance ? undefined : value };
        apply(isSalarySort(value) ? withSalaryUnits(next) : next);
    },
});
const canPreview = computed(() => platform.settings.ui_job_preview && previewMode.value !== 'none');
const visiblePreview = computed(() => canPreview.value && !loading.value && !error.value && jobs.value.some((job) => job.slug === preview.value)
    ? preview.value : undefined);
const canSave = computed(() => props.candidate || auth.isSeeker || !auth.isAuthenticated);

watch([visiblePreview, () => route.path], ([selected, path], [previous, previousPath]) => {
    if (!selected && previous && path === previousPath && !loading.value && !error.value) restorePreviewFocus(previous);
}, { flush: 'post' });

onBeforeRouteLeave((to, from) => {
    if (to.name === 'job-details' && history.location === from.fullPath) {
        history.replace(from.fullPath, { jobSearchScroll: window.scrollY });
    }
});

function restoreResultsScroll() {
    if (scrollToRestore === undefined) return;
    window.scrollTo({ top: scrollToRestore, behavior: 'instant' });
    scrollToRestore = undefined;
}

watch([loading, layout], ([pending, element]) => {
    if (!pending && element && !visiblePreview.value) restoreResultsScroll();
}, { flush: 'post' });

watch(filters, (next, previous) => {
    if (!sameSidebarFilters(next, previous)) filterDraft.value = undefined;
    if (next.q !== previous.q) keywordDraft.value = undefined;
    saveError.value = '';
    notice.value = false;
});

// Reopen a rejected mobile submission without forcing a dialog on a shared link.
let drawerSubmission: string | undefined;
watch(loading, (pending) => {
    if (pending || !drawerSubmission) return;
    const submitted = drawerSubmission;
    drawerSubmission = undefined;
    if (route.fullPath !== submitted || !Object.keys(fieldErrors.value).some((field) => field !== 'q' && field !== 'sort')) return;
    const sidebar = document.getElementById(jobSearchFiltersId);
    if (sidebar && !sidebar.getClientRects().length) drawer.value = true;
}, { flush: 'post' });

function applyFilters(selection: SearchSelection) {
    return apply({ ...selection, q: (keywordDraft.value ?? filters.value.q) || undefined });
}

function resultQuery(selection: SearchSelection, currentPage = 1) {
    const id = props.candidate ? (route.query.saved_search_id ?? savedSearch.value?.id) : undefined;
    return { ...localeQuery.value, ...searchQuery(selection, currentPage), ...(id ? { saved_search_id: String(id) } : {}) };
}

async function startSaving() {
    const record = savedSearch.value;
    const selection = { ...draft.value };
    if (!selection.q) delete selection.q;
    if (savingChanges.value) return;
    if (!props.candidate) {
        saveOpen.value = true;
        return;
    }
    savingChanges.value = true;
    saveError.value = '';
    try {
        await apply(selection);
        if (!record) {
            saveOpen.value = true;
            return;
        }
        const { updateSavedSearch } = await import('../api/candidateJobs');
        const { data } = await updateSavedSearch(record.id, selection);
        remember(data);
        if (savedSearch.value?.id === record.id) notice.value = true;
    } catch (reason) {
        saveError.value = errorMessage(reason, t('jobs.search.saveFailed'));
        fieldErrors.value = validationErrors(reason);
    } finally {
        savingChanges.value = false;
    }
}

async function created(record: SavedJobSearch) {
    if (props.candidate) {
        remember(record);
        const location = savedSearchLocation(record);
        await router.replace({ ...location, query: { ...localeQuery.value, ...location.query } });
    }
    notice.value = true;
}

function toggleQuickFilter(flag: FlagFilter) {
    const current = filters.value;
    const selection = current[flag] ? withoutFilter(current, flag) : { ...current, [flag]: '1' };
    return applyFilters(selection);
}

function apply(selection: SearchSelection) {
    const target = { name: route.name, query: resultQuery(selection) };
    if (drawer.value) {
        drawerSubmission = router.resolve(target).fullPath;
        closeDrawer();
    }
    return router.push(target);
}

async function reset() {
    const fromDrawer = drawer.value;
    await apply({});
    if (!fromDrawer) focusResults();
}

function focusResults() {
    document.getElementById('job-search-results')?.focus();
}

function restorePreviewFocus(slug: string) {
    const href = router.resolve({ name: 'job-details', params: { slug } }).href;
    layout.value?.restorePreviewFocus(href, canPreview.value);
}

function closeDrawer() {
    filterDraft.value = undefined;
    drawer.value = false;
    void nextTick(() => layout.value?.focusTrigger());
}

function changeDrawer(open: boolean) {
    if (open) {
        drawer.value = true;
        return;
    }
    closeDrawer();
    if (advanced.value) void router.replace({ query: { ...route.query, advanced: undefined } });
}

function changePreview(slug?: string) {
    const target = slug === preview.value ? undefined : slug;
    return router.push({ name: route.name, query: { ...route.query, preview: target }, hash: route.hash });
}

async function goToPage(next: number) {
    await router.push({ name: route.name, query: resultQuery(filters.value, next) });
    focusResults();
}
</script>

<template>
    <UiRegion class="job-search-center py-4 sm:py-6">
        <JobSearchHero :labels="labels" @place="applyFilters" :validation-route="searchValidationRoute" :filters="filters" :errors="fieldErrors.q" :pending="loading"
            :saved-title="savedSearch?.title" :saved="Boolean(savedSearch)" :can-save="canSave" :changed="changed"
            :finding-search="findingSearch" :lookup-failed="lookupFailed" :saving-changes="savingChanges" :save-error="saveError" :notice="notice"
            @draft="keywordDraft = $event" @search="apply({ ...filters, q: $event || undefined })"
            @toggle="toggleQuickFilter" @retry="retryLookup" @save="startSaving">
            <template #countries>
                <UiRegion class="job-search-markets">
                    <UiText as="span" inherit>{{ t('jobs.partners.heading') }}</UiText>
                    <UiButton v-for="code in partnerCountries" :key="code" size="sm" icon="location"
                        :variant="filters.country_code === code ? 'primary' : 'ghost'" :to="countryLink(code)">
                        <UiCountryFlag :code="code" />
                        {{ t(code === 'LV' ? 'jobs.partners.lv' : 'jobs.partners.se') }}
                    </UiButton>
                </UiRegion>
            </template>
        </JobSearchHero>

        <JobSearchLayout ref="layout" v-model:drawer="drawer" v-model:preview-mode="previewMode"
            :active-filter-count="activeFilterCount" :filtered="hasFilters(filters)" :advanced="advanced"
            :inline-preview="Boolean(visiblePreview && previewMode === 'inline')" @close="closeDrawer">
            <template #chips>
                <UiText v-if="removalFailed" inherit role="alert" class="text-sm text-danger">{{ t('common.reference.unavailable') }}</UiText>
                <JobFilterChips v-if="hasFilters(filters)" :filters="filters" :labels="labels" @remove="remove" @reset="reset" />
            </template>
            <template #profile>
                <OccupationProfile v-if="!error && Number(filters.profession_id) > 0 && !filters.profession_ids?.length"
                    :profession="Number(filters.profession_id)" :specialization="Number(filters.specialization_id) || undefined" />
            </template>
            <template #filters>
                <JobFilters :validation-route="searchValidationRoute" :filters="filters" :errors="fieldErrors" @draft="filterDraft = $event" @apply="applyFilters" @labels="updateLabels" @parents="rememberParents" />
            </template>
            <UiRegion as="section" class="job-search-results" aria-labelledby="job-search-results" :aria-busy="loading || undefined">
                <JobResultsHeader v-model="sort" :total="loading || error ? null : meta.total ?? 0"
                    :salary-comparable="Boolean(filters.salary_currency && filters.salary_period)" :salary-controls="platform.settings.ui_search_salary" />
                <JobListSkeleton v-if="loading" :label="t('jobs.search.loading')" />
                <JobSearchFailure v-else-if="error" :error="error" :error-state="errorState" :field-messages="fieldMessages"
                    @retry="retry" @reset="reset" />
                <JobSearchEmptyState v-else-if="!jobs.length && !external.length && !partners.length" :filtered="hasFilters(filters)" @reset="reset" />
                <JobList v-else-if="jobs.length" :jobs="jobs" variant="search" :preview="visiblePreview" :quick-preview="canPreview" load-logos-when-visible @preview="changePreview" />

                <PartnerVacancies v-if="!loading && !error && partners.length" :items="partners" />
                <UztVacancies v-if="!loading && !error && external.length" :items="external" />
                <UiRegion v-if="!loading && !error && (meta.last_page ?? 1) > 1" class="space-y-2">
                    <UiText inherit class="text-center text-sm text-secondary">{{ t('jobs.search.page', undefined, { page, total: meta.last_page }) }}</UiText>
                    <UiPagination :page="page" :last-page="meta.last_page" :label="t('common.ui.pagination')" :previous-label="t('jobs.search.previous')"
                        :next-label="t('jobs.search.next')" :page-label="(current: number) => t('jobs.search.page', undefined, { page: current, total: meta.last_page })"
                        @change="goToPage" />
                </UiRegion>
            </UiRegion>

            <template #preview>
                <JobQuickPreview v-if="visiblePreview" :slug="visiblePreview" :drawer="previewMode === 'drawer'" @close="changePreview()" @ready="restoreResultsScroll" />
            </template>
        </JobSearchLayout>
        <JobFilterDrawer v-if="drawer" :open="drawer" :filtered="hasFilters(filters)" @update:open="changeDrawer" @reset="reset">
            <template #save>
                <UiButton v-if="changed && !lookupFailed" icon="save" :disabled="findingSearch" :loading="savingChanges" @click="startSaving">{{ t('jobs.ui.save-changes') }}</UiButton>
            </template>
            <JobFilters :validation-route="searchValidationRoute" :filters="filters" :errors="fieldErrors" external-submit @draft="filterDraft = $event" @apply="applyFilters" @labels="updateLabels" @parents="rememberParents" />
        </JobFilterDrawer>
        <SavedSearchDialog v-if="saveOpen" v-model:open="saveOpen" :filters="filters" :candidate="Boolean(candidate || auth.isSeeker)" :redirect="route.fullPath"
            @saved="created" />
    </UiRegion>
</template>
