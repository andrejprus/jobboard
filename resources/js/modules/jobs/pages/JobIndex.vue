<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import { computed, defineAsyncComponent, nextTick, ref, shallowRef, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { JobSearchSort } from '@/generated/enums';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
import { loadReferencePage } from '@/api/references';
import { readFailure } from '@/api/errors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';
import type { PageMeta } from '@/types/api';
import { useSavedJobSearch } from '../composables/useSavedJobSearch';
import type { PartnerVacancy, PublicJob, SavedJobSearch, UztVacancy } from '@/types/openapi.generated';
import { publicJobs } from '../api/publicJobs';
import JobList from '@/components/jobs/JobList.vue';
import JobListSkeleton from '@/components/jobs/JobListSkeleton.vue';
import JobSearchEmptyState from '@/components/jobs/JobSearchEmptyState.vue';
import JobResultsHeader from '../components/JobResultsHeader.vue';
import JobSearchHero from '../components/JobSearchHero.vue';
import { activeFilterLabels, defaultSalarySearch, flagFilters, isSalarySort, hasFilters, jobSearchFiltersId, listFilters, savedSearchLocation, scalarFilters, searchPage, searchQuery, searchSelection, taxonomyFields, withoutFilter, type FilterKey, type FilterLabels, type FlagFilter, type SearchParams, type SearchSelection, type SearchSort } from '../utils/searchFilters';

const UztVacancies = defineAsyncComponent(() => import('../components/UztVacancies.vue'));
const PartnerVacancies = defineAsyncComponent(() => import('../components/PartnerVacancies.vue'));
const partners = shallowRef<PartnerVacancy[]>([]);
const partnerCountries = ['LV', 'SE'] as const;
const external = shallowRef<UztVacancy[]>([]);
const OccupationProfile = defineAsyncComponent(() => import('../components/OccupationProfile.vue'));

type Listing = PublicJob & { is_favorite?: boolean };
type PreviewMode = 'none' | 'drawer' | 'inline';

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
const filterTrigger = ref<HTMLElement>();
const filterPanel = ref<HTMLElement>();
const columns = ref<HTMLElement>();
const desktopFilters = ref(false);
const previewMode = ref<PreviewMode>('none');
const saveOpen = ref(false);
const notice = ref(false);
const labels = shallowRef<FilterLabels>({});
const filters = shallowRef<SearchSelection>(searchSelection(route.query));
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
const jobs = shallowRef<Listing[]>([]);
const meta = shallowRef<PageMeta>({});
const loading = ref(true);
const error = ref('');
const errorState = ref('error');
const fieldErrors = shallowRef<ReturnType<typeof validationErrors>>({});
const fieldMessages = computed(() => [...new Set(Object.values(fieldErrors.value).flat())]);
const retry = ref(0);
const sort = computed<SearchSort>({
    get: () => filters.value.sort ?? JobSearchSort.Relevance,
    set: (value) => {
        const next = { ...filters.value, sort: value === JobSearchSort.Relevance ? undefined : value };
        if (isSalarySort(value)) {
            next.salary_currency ??= defaultSalarySearch.salary_currency;
            next.salary_period ??= defaultSalarySearch.salary_period;
        }
        apply(next);
    },
});
const canPreview = computed(() => platform.settings.ui_job_preview && previewMode.value !== 'none');
const visiblePreview = computed(() => canPreview.value && !loading.value && !error.value && jobs.value.some((job) => job.slug === preview.value)
    ? preview.value : undefined);
const canSave = computed(() => props.candidate || auth.isSeeker || !auth.isAuthenticated);

watch(columns, (element, _, onCleanup) => {
    if (!element) return;
    const measure = () => {
        const mode = getComputedStyle(element).getPropertyValue('--job-preview-mode').trim();
        previewMode.value = mode === 'drawer' || mode === 'inline' ? mode : 'none';
        desktopFilters.value = Boolean(filterPanel.value?.getClientRects().length);
        if (drawer.value && desktopFilters.value) {
            drawer.value = false;
            void nextTick(() => filterPanel.value?.focus());
        }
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

watch([loading, columns], ([pending, element]) => {
    if (!pending && element && !visiblePreview.value) restoreResultsScroll();
}, { flush: 'post' });

watch([advanced, filterTrigger, filterPanel], ([open, trigger, panel], [wasOpen]) => {
    if (!open) {
        if (wasOpen && drawer.value) closeDrawer();
        return;
    }
    if (!trigger || !panel) return;
    if (trigger.getClientRects().length) {
        drawer.value = true;
    } else {
        panel.focus({ preventScroll: true });
        panel.scrollIntoView({ block: 'start' });
    }
}, { flush: 'post' });

watch(() => JSON.stringify(searchSelection(route.query)), (serialized) => {
    filterDraft.value = undefined;
    keywordDraft.value = undefined;
    saveError.value = '';
    filters.value = JSON.parse(serialized) as SearchSelection;
    labels.value = activeFilterLabels(filters.value, {}, labels.value);
    notice.value = false;
});

function updateLabels(resolved: FilterLabels) {
    const next = activeFilterLabels(filters.value, resolved, labels.value);
    if (JSON.stringify(next) !== JSON.stringify(labels.value)) labels.value = next;
}

watch([filters, page, retry, () => props.candidate, () => language.current], async ([selection, currentPage, revision, candidate], _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    loading.value = true;
    error.value = '';
    errorState.value = 'error';
    fieldErrors.value = {};
    const params: SearchParams = { ...selection, page: currentPage };

    try {
        const options = { signal: controller.signal, ...(revision ? { fresh: true } : {}) };
        const byCode = taxonomyFields.filter(({ alias }) => selection[alias]);
        if (byCode.length) {
            const resolved = await Promise.all(byCode.map(async ({ alias, kind, primary }) => {
                const code = selection[alias];
                const { data } = await loadReferencePage(kind, { ...options, params: { codes: [code], locale: language.current, per_page: 1 } });
                const match = data.data.find((entry) => entry.code === code);
                if (!match || (selection[primary] && selection[primary] !== String(match.id))) return null;
                return { [alias]: undefined, [primary]: String(match.id) };
            }));
            if (controller.signal.aborted) return;
            // Conflicting or unavailable codes must reach server validation unchanged.
            if (resolved.every(Boolean)) {
                await router.replace({ name: route.name, query: Object.assign({ ...route.query }, ...resolved), hash: route.hash });
                return;
            }
        }
        const response = candidate
            ? await (await import('../api/candidateJobs')).listDiscoveryJobs('jobs', { params, ...options })
            : (await publicJobs.list(params, options)).data;
        if (controller.signal.aborted) return;
        if (response.filter_labels) {
            updateLabels(Object.fromEntries(response.filter_labels.map(({ field, value, label }) => [`${field}:${value}`, label])));
        }
        jobs.value = response.data;
        partners.value = response.partners?.data ?? [];
        external.value = response.uzt?.data ?? [];
        meta.value = {
            ...response.meta,
            total: (response.meta?.total ?? 0) + (response.uzt?.total ?? 0) + (response.partners?.total ?? 0),
            last_page: Math.max(response.meta?.last_page ?? 1, response.uzt?.last_page ?? 1, response.partners?.last_page ?? 1),
        };
        if (page.value > (meta.value.last_page ?? 1)) {
            void router.replace({ name: route.name, query: resultQuery(filters.value, meta.value.last_page) });
        }
    } catch (reason) {
        if (!controller.signal.aborted) {
            error.value = errorMessage(reason, t('jobs.store.listFailed'));
            errorState.value = readFailure(reason).state;
            fieldErrors.value = validationErrors(reason);
        }
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}, { immediate: true });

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
    return apply({ ...selection, q: (keywordDraft.value ?? current.q) || undefined });
}

function apply(selection: SearchSelection) {
    if (drawer.value) closeDrawer();
    return router.push({ name: route.name, query: resultQuery(selection) });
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
    const titles = columns.value?.querySelectorAll<HTMLAnchorElement>('[data-test="job-card"] header a');
    const title = Array.from(titles ?? []).find((link) => link.getAttribute('href') === href);
    const trigger = canPreview.value ? title?.closest('article')?.querySelector<HTMLButtonElement>('.job-preview-trigger button') : undefined;
    const target = trigger ?? title ?? document.getElementById('job-search-results');
    target?.focus({ preventScroll: true });
}

function openDrawer() {
    filterTrigger.value?.querySelector('button')?.focus({ preventScroll: true });
    drawer.value = true;
}

function closeDrawer() {
    filterDraft.value = undefined;
    drawer.value = false;
    void nextTick(() => filterTrigger.value?.querySelector('button')?.focus({ preventScroll: true }));
}

function changeDrawer(open: boolean) {
    if (open) {
        drawer.value = true;
        return;
    }
    closeDrawer();
    if (advanced.value) void router.replace({ query: { ...route.query, advanced: undefined } });
}

function remove(key: FilterKey, value?: string) {
    if (value !== undefined) {
        const list = listFilters.find((field) => field === key);
        if (list) {
            const remaining = filters.value[list]?.filter((item) => item !== value);
            apply(remaining?.length ? { ...filters.value, [list]: remaining } : withoutFilter(filters.value, list));
            return;
        }
    }
    apply(withoutFilter(filters.value, key));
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
    <div class="job-search-center py-4 sm:py-6">
        <JobSearchHero :validation-route="searchValidationRoute" :filters="filters" :errors="fieldErrors.q" :pending="loading"
            :saved-title="savedSearch?.title" @draft="keywordDraft = $event" @search="apply({ ...filters, q: $event || undefined })" @toggle="toggleQuickFilter">
            <template #action>
                <UiButton v-if="lookupFailed" class="job-search-save" variant="secondary" icon="refresh" :aria-label="t('jobs.search.retry')" @click="retryLookup">
                    <span class="job-search-save-label">{{ t('jobs.search.retry') }}</span>
                </UiButton>
                <UiButton v-else-if="canSave && (changed || !savedSearch)" class="job-search-save" :variant="changed ? 'primary' : 'secondary'"
                    :disabled="findingSearch" :loading="savingChanges" :icon="changed ? 'save' : 'favorites'" :aria-label="t(changed ? 'jobs.ui.save-changes' : 'candidate.ui.save-search')" @click="startSaving">
                    <span class="job-search-save-label">{{ t(changed ? 'jobs.ui.save-changes' : 'candidate.ui.save-search') }}</span>
                </UiButton>
            </template>
            <template v-if="lookupFailed || saveError || (notice && !changed)" #feedback>
                <p v-if="lookupFailed" role="alert" class="text-sm text-danger">{{ t('errors.sectionLoadFailed') }}</p>
                <p v-if="saveError" role="alert" class="text-sm text-danger">{{ saveError }}</p>
                <p v-if="notice && !changed" role="status" class="flex flex-wrap items-center gap-2 text-sm text-success">
                    <UiIcon name="success" />{{ t('jobs.search.saved') }}
                    <UiButton icon="favorites" variant="secondary" size="sm" :to="{ name: 'candidate.saved-searches' }">{{ t('navigation.candidate.saved-searches') }}</UiButton>
                </p>
            </template>
        </JobSearchHero>

        <div class="job-search-refinements" :data-filtered="hasFilters(filters)">
            <div ref="filterTrigger" class="job-filter-trigger">
                <UiButton variant="secondary" icon="filters" aria-haspopup="dialog" :aria-expanded="drawer" @click="openDrawer">
                    {{ t('home.search.filters') }}
                    <span v-if="activeFilterCount" class="job-search-filter-count" aria-hidden="true">{{ activeFilterCount }}</span>
                </UiButton>
            </div>
            <JobFilterChips v-if="hasFilters(filters)" :filters="filters" :labels="labels" @remove="remove" @reset="reset" />
        </div>

        <OccupationProfile v-if="!error && Number(filters.profession_id) > 0 && !filters.profession_ids?.length"
            :profession="Number(filters.profession_id)" :specialization="Number(filters.specialization_id) || undefined" />

        <div ref="columns" class="job-search-columns" :data-preview="Boolean(visiblePreview && previewMode === 'inline')">
            <aside :id="jobSearchFiltersId" ref="filterPanel" tabindex="-1" class="job-search-sidebar job-search-panel" :aria-label="t('home.search.filters')">
                <div class="job-search-sidebar-header">
                    <UiHeading as="h2" size="sm" class="flex items-center gap-2">
                        <UiIcon name="filters" size="navigation" class="text-primary" />{{ t('home.search.filters') }}
                    </UiHeading>
                    <span v-if="activeFilterCount" class="job-search-filter-count" aria-hidden="true">{{ activeFilterCount }}</span>
                </div>
                <JobFilters :validation-route="searchValidationRoute" v-if="desktopFilters && !drawer" :filters="filters" :errors="fieldErrors" @draft="filterDraft = $event" @apply="apply({ ...$event, q: keywordDraft ?? filters.q })" @labels="updateLabels" />
            </aside>

            <section class="job-search-results" aria-labelledby="job-search-results" :aria-busy="loading || undefined">
                <JobResultsHeader v-model="sort" :total="loading || error ? null : meta.total ?? 0"
                    :salary-comparable="Boolean(filters.salary_currency && filters.salary_period)" :salary-controls="platform.settings.ui_search_salary" />
                <div class="flex flex-wrap items-center gap-2 text-sm text-secondary">
                    {{ t('jobs.partners.heading') }}
                    <UiButton v-for="code in partnerCountries" :key="code" size="sm" icon="location"
                        :variant="filters.country_code === code ? 'primary' : 'secondary'"
                        :to="{ name: route.name, query: { ...localeQuery, country_code: code } }">
                        {{ t(code === 'LV' ? 'jobs.partners.lv' : 'jobs.partners.se') }}
                    </UiButton>
                </div>
                <JobListSkeleton v-if="loading" :label="t('jobs.search.loading')" />
                <StateBlock v-else-if="error" :state="errorState" :message="error"
                    :action-label="fieldMessages.length || ['forbidden', 'not-found'].includes(errorState) ? '' : t('jobs.search.retry')" @action="retry += 1">
                    <p>{{ error }}</p>
                    <ul v-if="fieldMessages.length" class="mt-2 space-y-1">
                        <li v-for="message in fieldMessages" :key="message">{{ message }}</li>
                    </ul>
                    <template v-if="fieldMessages.length" #action>
                        <UiButton icon="restore" variant="secondary" @click="reset">{{ t('jobs.search.reset') }}</UiButton>
                    </template>
                </StateBlock>
                <JobSearchEmptyState v-else-if="!jobs.length && !external.length && !partners.length" :filtered="hasFilters(filters)" @reset="reset" />
                <JobList v-else-if="jobs.length" :jobs="jobs" variant="search" :preview="visiblePreview" :quick-preview="canPreview" load-logos-when-visible @preview="changePreview" />

                <PartnerVacancies v-if="!loading && !error && partners.length" :items="partners" />
                <UztVacancies v-if="!loading && !error && external.length" :items="external" />
                <div v-if="!loading && !error && (meta.last_page ?? 1) > 1" class="space-y-2">
                    <p class="text-center text-sm text-secondary">{{ t('jobs.search.page', undefined, { page, total: meta.last_page }) }}</p>
                    <UiPagination :page="page" :last-page="meta.last_page" :label="t('common.ui.pagination')" :previous-label="t('jobs.search.previous')"
                        :next-label="t('jobs.search.next')" :page-label="(current: number) => t('jobs.search.page', undefined, { page: current, total: meta.last_page })"
                        @change="goToPage" />
                </div>
            </section>

            <JobQuickPreview v-if="visiblePreview" :slug="visiblePreview" :drawer="previewMode === 'drawer'" @close="changePreview()" @ready="restoreResultsScroll" />
        </div>
        <JobFilterDrawer v-if="drawer" :open="drawer" :filtered="hasFilters(filters)" @update:open="changeDrawer" @reset="reset">
            <template #save>
                <UiButton v-if="changed && !lookupFailed" icon="save" :disabled="findingSearch" :loading="savingChanges" @click="startSaving">{{ t('jobs.ui.save-changes') }}</UiButton>
            </template>
            <JobFilters :validation-route="searchValidationRoute" v-if="drawer" :filters="filters" :errors="fieldErrors" external-submit @draft="filterDraft = $event" @apply="apply({ ...$event, q: keywordDraft ?? filters.q })" @labels="updateLabels" />
        </JobFilterDrawer>
        <SavedSearchDialog v-if="saveOpen" v-model:open="saveOpen" :filters="filters" :candidate="Boolean(candidate || auth.isSeeker)" :redirect="route.fullPath"
            @saved="created" />
    </div>
</template>
