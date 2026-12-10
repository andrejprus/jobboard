<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { JobSearchSort } from '@/generated/enums';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
import { readFailure } from '@/api/errors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';
import type { PageMeta } from '@/types/api';
import type { PublicJob } from '@/types/openapi.generated';
import { publicJobs } from '../api/publicJobs';
import JobFilterChips from '../components/JobFilterChips.vue';
import JobList from '@/components/jobs/JobList.vue';
import JobListSkeleton from '@/components/jobs/JobListSkeleton.vue';
import JobSearchEmptyState from '@/components/jobs/JobSearchEmptyState.vue';
import JobResultsHeader from '../components/JobResultsHeader.vue';
import JobSearchBar from '../components/JobSearchBar.vue';
import { activeFilterLabels, hasFilters, jobSearchFiltersId, listFilters, searchPage, searchQuery, searchSelection, withoutFilter, type FilterKey, type FilterLabels, type SearchParams, type SearchSelection, type SearchSort } from '../utils/searchFilters';

type Listing = PublicJob & { is_favorite?: boolean };

const JobFilterDrawer = defineAsyncComponent(() => import('../components/JobFilterDrawer.vue'));
const JobFilters = defineAsyncComponent(() => import('../components/JobFilters.vue'));
const JobQuickPreview = defineAsyncComponent(() => import('../components/JobQuickPreview.vue'));
const SavedSearchDialog = defineAsyncComponent(() => import('../components/SavedSearchDialog.vue'));
const props = defineProps<{ candidate?: boolean }>();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const language = useLanguageStore();
const platform = usePlatformUi();
const { text: t } = language;
const drawer = ref(false);
const filterTrigger = ref<HTMLElement>();
const filterPanel = ref<HTMLElement>();
const columns = ref<HTMLElement>();
const previewPanel = ref<InstanceType<typeof JobQuickPreview>>();
const desktopFilters = ref(false);
const widePreview = ref(false);
const saveOpen = ref(false);
const notice = ref(false);
const labels = shallowRef<FilterLabels>({});
const filters = shallowRef<SearchSelection>(searchSelection(route.query));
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
const previewTrigger = shallowRef<HTMLElement>();
const sort = computed<SearchSort>({
    get: () => filters.value.sort ?? JobSearchSort.Relevance,
    set: (value) => apply({ ...filters.value, sort: value === JobSearchSort.Relevance ? undefined : value }),
});
const canPreview = computed(() => platform.settings.ui_job_preview && widePreview.value);
const visiblePreview = computed(() => canPreview.value && !loading.value && !error.value && jobs.value.some((job) => job.slug === preview.value)
    ? preview.value : undefined);
const canSave = computed(() => props.candidate || auth.isSeeker || !auth.isAuthenticated);

watch(columns, (element, _, onCleanup) => {
    if (!element) return;
    const measure = () => {
        widePreview.value = getComputedStyle(element).getPropertyValue('--job-preview-available').trim() === '1';
        desktopFilters.value = Boolean(filterPanel.value?.getClientRects().length);
        if (drawer.value && desktopFilters.value) {
            drawer.value = false;
            void nextTick(() => filterPanel.value?.focus());
        }
    };

    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(element);
    onCleanup(() => observer.disconnect());
}, { flush: 'post' });

watch(previewPanel, (panel) => panel?.focus(), { flush: 'post' });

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
    filters.value = JSON.parse(serialized) as SearchSelection;
    labels.value = activeFilterLabels(filters.value, {}, labels.value);
    notice.value = false;
});

function updateLabels(resolved: FilterLabels) {
    labels.value = activeFilterLabels(filters.value, resolved, labels.value);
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
        const response = candidate
            ? await (await import('../api/candidateJobs')).listDiscoveryJobs('jobs', { params, ...options })
            : (await publicJobs.list(params, options)).data;
        if (controller.signal.aborted) return;
        jobs.value = response.data;
        meta.value = response.meta ?? {};
        if (page.value > (meta.value.last_page ?? 1)) {
            void router.replace({ path: route.path, query: searchQuery(filters.value, meta.value.last_page) });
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

function apply(selection: SearchSelection) {
    if (drawer.value) closeDrawer();
    return router.push({ path: route.path, query: searchQuery(selection) });
}

async function reset() {
    const fromDrawer = drawer.value;
    await apply({});
    if (!fromDrawer) focusResults();
}

function focusResults() {
    document.getElementById('job-search-results')?.focus();
}

function openDrawer() {
    filterTrigger.value?.querySelector('button')?.focus({ preventScroll: true });
    drawer.value = true;
}

function closeDrawer() {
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

async function changePreview(slug?: string) {
    const element = document.activeElement;
    if (slug && element instanceof HTMLElement) previewTrigger.value = element;
    const target = slug === preview.value ? undefined : slug;
    await router.push({ path: route.path, query: searchQuery(filters.value, page.value, target) });
    await nextTick();
    if (target) previewPanel.value?.focus();
    else if (previewTrigger.value?.isConnected) previewTrigger.value.focus();
    else focusResults();
}

async function goToPage(next: number) {
    await router.push({ path: route.path, query: searchQuery(filters.value, next) });
    focusResults();
}
</script>

<template>
    <div class="job-search-center py-4 sm:py-6">
        <header class="space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <h1 class="text-page-title">{{ t('jobs.search.title') }}</h1>
                <UiButton v-if="canSave" variant="secondary" @click="saveOpen = true">
                    <UiIcon name="favorites" size="button" />{{ t('candidate.ui.save-search') }}
                </UiButton>
            </div>
            <JobSearchBar :keyword="filters.q ?? ''" :errors="fieldErrors.q" @search="apply({ ...filters, q: $event || undefined })" />
            <JobFilterChips :filters="filters" :labels="labels" @remove="remove" @reset="reset" />
            <div ref="filterTrigger" class="job-filter-trigger">
                <UiButton variant="secondary" :aria-expanded="drawer" @click="openDrawer">
                    <UiIcon name="filters" size="button" />{{ t('home.search.filters') }}
                </UiButton>
            </div>
            <p v-if="notice" role="status" class="flex flex-wrap items-center gap-2 text-sm text-success">
                <UiIcon name="success" />{{ t('jobs.search.saved') }}
                <RouterLink class="text-primary underline" :to="{ name: 'candidate.saved-searches' }">{{ t('navigation.candidate.saved-searches') }}</RouterLink>
            </p>
        </header>

        <div ref="columns" class="job-search-columns mt-4" :data-preview="Boolean(visiblePreview)">
            <aside :id="jobSearchFiltersId" ref="filterPanel" tabindex="-1" class="job-search-sidebar job-search-panel" :aria-label="t('home.search.filters')">
                <h2 class="mb-4 text-card-title">{{ t('home.search.filters') }}</h2>
                <JobFilters v-if="desktopFilters && !drawer" :filters="filters" :errors="fieldErrors" @apply="apply" @labels="updateLabels" />
            </aside>

            <section class="min-w-0 space-y-4" aria-labelledby="job-search-results">
                <JobResultsHeader v-model="sort" :total="loading || error ? null : meta.total ?? 0"
                    :salary-comparable="Boolean(filters.salary_currency && filters.salary_period)" :salary-controls="platform.settings.ui_search_salary" />
                <JobListSkeleton v-if="loading" :label="t('jobs.search.loading')" />
                <StateBlock v-else-if="error" :state="errorState" :message="error"
                    :action-label="fieldMessages.length || ['forbidden', 'not-found'].includes(errorState) ? '' : t('jobs.search.retry')" @action="retry += 1">
                    <p>{{ error }}</p>
                    <ul v-if="fieldMessages.length" class="mt-2 space-y-1">
                        <li v-for="message in fieldMessages" :key="message">{{ message }}</li>
                    </ul>
                    <template v-if="fieldMessages.length" #action>
                        <UiButton variant="secondary" @click="reset">{{ t('jobs.search.reset') }}</UiButton>
                    </template>
                </StateBlock>
                <JobSearchEmptyState v-else-if="!jobs.length" :filtered="hasFilters(filters)" @reset="reset" />
                <JobList v-else :jobs="jobs" :preview="visiblePreview" :quick-preview="canPreview" @preview="changePreview" />

                <div v-if="!loading && !error && (meta.last_page ?? 1) > 1" class="space-y-2">
                    <p class="text-center text-sm text-secondary">{{ t('jobs.search.page', undefined, { page, total: meta.last_page }) }}</p>
                    <UiPagination :page="page" :last-page="meta.last_page" :label="t('common.ui.pagination')" :previous-label="t('jobs.search.previous')"
                        :next-label="t('jobs.search.next')" :page-label="(current: number) => t('jobs.search.page', undefined, { page: current, total: meta.last_page })"
                        @change="goToPage" />
                </div>
            </section>

            <JobQuickPreview v-if="visiblePreview" ref="previewPanel" :slug="visiblePreview" @close="changePreview()" />
        </div>
        <JobFilterDrawer v-if="drawer" :open="drawer" :filtered="hasFilters(filters)" @update:open="changeDrawer" @reset="reset">
            <JobFilters v-if="drawer" :filters="filters" :errors="fieldErrors" external-submit @apply="apply" @labels="updateLabels" />
        </JobFilterDrawer>
        <SavedSearchDialog v-if="saveOpen" v-model:open="saveOpen" :filters="filters" :candidate="Boolean(candidate || auth.isSeeker)" :redirect="route.fullPath"
            @saved="notice = true" />
    </div>
</template>
