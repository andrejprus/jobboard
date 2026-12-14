<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import JobDiscoveryDirectory from '../components/JobDiscoveryDirectory.vue';
import JobDiscoveryOpenings from '../components/JobDiscoveryOpenings.vue';
import JobDiscoveryTags from '../components/JobDiscoveryTags.vue';
import HiringCompanies from '../components/HiringCompanies.vue';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import type { OccupationSelection } from '@/components/forms/occupationSelection';
import MediaGallery from '@/components/data-display/MediaGallery.vue';
import { computed, defineAsyncComponent, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '@/api/errors';
import StateBlock from '@/components/feedback/StateBlock.vue';
import JobDiscoveryHeading from '../components/JobDiscoveryHeading.vue';
import { useBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { JobDiscoveryResponse } from '@/types/openapi.generated';
import { loadJobDiscovery } from '../api/discovery';
import JobDiscoveryBranches from '../components/JobDiscoveryBranches.vue';
import { discoveryGroup, discoveryKind, discoveryLink, discoveryRoots, type DiscoveryRoot } from '../utils/discoveryRoutes';
import { savedSearchSelection, searchQuery, searchSelection, selectedIds, withOccupations } from '../utils/searchFilters';

const OccupationProfile = defineAsyncComponent(() => import('../components/OccupationProfile.vue'));
const props = defineProps<{ root: DiscoveryRoot }>();
const route = useRoute();
const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const data = shallowRef<JobDiscoveryResponse['data']>();
const loading = ref(true);
const error = ref('');
const notFound = ref(false);
const retry = ref(0);
const previousTitle = document.title;

const continuous = computed(() => props.root === 'countries' && (!route.params.entry || route.params.kind === 'regions'));
const page = computed(() => !continuous.value && typeof route.query.page === 'string' && /^\d{1,7}$/u.test(route.query.page)
    ? Math.max(1, Math.min(1_000_000, Number(route.query.page))) : 1);
const entry = computed(() => typeof route.params.entry === 'string' ? route.params.entry : null);
const kind = computed(() => entry.value === null ? props.root : route.params.kind);
const localizedUrl = computed(() => typeof route.query.lang === 'string' ? language.current : undefined);
const jobSearch = computed(() => ({ lang: localizedUrl.value, ...data.value?.filters }));
const geography = computed(() => props.root === 'countries');
const searchContext = computed(() => ({
    ...searchSelection(route.query),
    ...(geography.value ? savedSearchSelection(data.value?.filters ?? {}) : {}),
}));
const occupations = computed(() => {
    const current = searchContext.value;
    const selected = current.category_ids || current.subcategory_ids || current.category_id || current.subcategory_id
        ? current : savedSearchSelection(data.value?.filters ?? {});
    return { categories: selectedIds(selected, 'category_id'), subcategories: selectedIds(selected, 'subcategory_id') };
});
const rootTitle = computed(() => t(discoveryRoots[props.root].label));
const activeNode = computed(() => data.value?.hierarchy.at(-1));
const title = computed(() => notFound.value ? t('errors.notFound.title') : activeNode.value?.name ?? rootTitle.value);
const jobCount = (value: number) => t('jobs.search.total', undefined, { count: value });

const professionLinks = computed(() => (data.value?.popular_professions ?? []).map(({ id, name, jobs_count }) => ({
    id, label: name + ' · ' + jobCount(jobs_count),
    to: discoveryLink('categories', localizedUrl.value, { kind: 'professions', id }),
})));
const skillLinks = computed(() => (data.value?.skills ?? []).map(({ id, name }) => ({
    id, label: name, to: { name: 'jobs', query: { ...jobSearch.value, skills: String(id) } },
})));

const nodeIcons = {
    countries: 'flag', regions: 'map', cities: 'location',
    categories: 'category', subcategories: 'lucide:network', professions: 'jobs',
} as const;
useBreadcrumbs(() => ({
    label: t('jobs.detail.breadcrumbs'),
    items: [
        { label: rootTitle.value, icon: geography.value ? 'location' : 'category', to: discoveryLink(props.root, localizedUrl.value) },
        ...(data.value?.hierarchy ?? []).map(node => ({
            id: node.kind + '-' + node.id,
            label: node.name,
            icon: nodeIcons[node.kind],
            to: discoveryLink(props.root, localizedUrl.value, node),
            country: node.kind === 'countries' ? node.country_code : undefined,
        })),
        ...(notFound.value ? [{ label: title.value, icon: 'error' as const }] : []),
    ],
}));

watch(title, (value) => { document.title = value; }, { immediate: true });
onBeforeUnmount(() => {
    if (document.title === title.value) document.title = previousTitle;
});

watch([kind, entry, page, () => language.current, retry], async ([group, id, selectedPage, , attempt], prior, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    if (!prior || prior[0] !== group || prior[1] !== id || prior[3] !== language.current) data.value = undefined;
    notFound.value = false;
    error.value = '';
    if (!discoveryKind(group) || discoveryGroup[group] !== props.root || (id !== null && !/^\d{1,19}$/u.test(id))) {
        notFound.value = true;
        loading.value = false;
        return;
    }
    const initial = document.getElementById('public-directory');
    if (initial) {
        initial.remove();
        if (continuous.value && !attempt && initial.dataset.path === route.path && initial.dataset.locale === language.current) {
            try {
                const payload: JobDiscoveryResponse['data'] = JSON.parse(initial.textContent ?? '');
                if (payload?.kind === group && payload.page === 1 && payload.last_page === 1 && Array.isArray(payload.children)) {
                    data.value = payload;
                    loading.value = false;
                    return;
                }
            } catch { /* Fall back to the API for an incomplete first document. */ }
        }
    }
    loading.value = true;
    try {
        const response = await loadJobDiscovery(group, id, selectedPage, { signal: controller.signal, fresh: attempt > 0 });
        if (controller.signal.aborted) return;
        const result = response.data.data;
        if (continuous.value && result.last_page > 1) {
            const nodes = [...result.children];
            for (let next = 2; next <= result.last_page; next++) {
                const batch = await loadJobDiscovery(group, id, next, { signal: controller.signal, fresh: attempt > 0 });
                if (controller.signal.aborted) return;
                const part = batch.data.data;
                if (part.page !== next || part.last_page !== result.last_page || !part.children.length) throw new Error();
                nodes.push(...part.children);
            }
            if (new Set(nodes.map(node => node.id)).size !== nodes.length) throw new Error();
            data.value = { ...result, children: nodes, last_page: 1 };
        } else data.value = result;
    } catch (reason) {
        if (!controller.signal.aborted) {
            notFound.value = reason instanceof ApiError && reason.status === 404;
            error.value = errorMessage(reason);
        }
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}, { immediate: true });

function browseOccupations({ categories, subcategories }: OccupationSelection) {
    const filters = withOccupations(searchContext.value, categories, subcategories);
    void router.push({ name: 'jobs', query: { ...searchQuery(filters), lang: localizedUrl.value } });
}

function changePage(next: number) {
    void router.push({ query: { ...route.query, page: next > 1 ? String(next) : undefined } });
}
</script>

<template>
    <UiRegion class="min-w-0 space-y-6 pb-5 sm:pb-6">
        <JobDiscoveryHeading :title="title" :node="activeNode" :hierarchy="data?.hierarchy ?? []" :geography="geography && (!entry || Boolean(activeNode))"
                :locale="localizedUrl" :show-jobs="Boolean(data && (data.jobs_count || geography))" :job-search="jobSearch"
                :jobs-count="data?.jobs_count" :place-count="data?.children.length">

            <OccupationPicker v-if="data && (!geography || entry)" class="sm:max-w-md" multiple filter
                :category="occupations.categories" :subcategory="occupations.subcategories" @apply="browseOccupations" />
        </JobDiscoveryHeading>
        <MediaGallery v-if="geography && activeNode?.image" :images="[activeNode.image]" :title="activeNode.name"
            :synthetic="activeNode.image.synthetic" featured />

        <StateBlock v-if="notFound" :title="t('errors.notFound.description')">
            <template #action><UiButton icon="category" :to="discoveryLink(root, localizedUrl)" variant="secondary">{{ rootTitle }}</UiButton></template>
        </StateBlock>
        <StateBlock v-else-if="error" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="retry++" />
        <StateBlock v-else-if="loading && !data" state="loading" />
        <template v-else-if="data">
            <StateBlock v-if="data.page > data.last_page" :action-label="t('jobs.search.previous')" @action="changePage(data.last_page)" />
            <StateBlock v-else-if="!entry && !data.children.length" :title="t('jobs.discovery.emptyDirectory')">
                <template v-if="!geography" #action><UiButton icon="jobs" :to="{ name: 'jobs', query: jobSearch }" variant="secondary">{{ t('navigation.browseJobs') }}</UiButton></template>
            </StateBlock>
            <UiRegion v-else class="space-y-8" :aria-busy="loading || undefined">
                <JobDiscoveryDirectory :data="data" :entry="entry" :localized-url="localizedUrl"
                    :continuous="continuous" :loading="loading" :root-title="rootTitle" @page="changePage" />

                <OccupationProfile v-if="data.kind === 'professions' && data.filters.profession_id" :profession="data.filters.profession_id" expanded />
                <JobDiscoveryTags heading-id="job-discovery-roles" kind="professions"
                    :title="t('jobs.discovery.popularProfessions')" :links="professionLinks" />
                <JobDiscoveryBranches :title="t('home.cities')" :nodes="data.cities" :localized-url="localizedUrl"
                    :search-filters="root === 'categories' ? data.filters : undefined" heading />

                <JobDiscoveryOpenings :data="data" :entry="entry" :geography="geography" :job-search="jobSearch" />

                <JobDiscoveryBranches class="location-categories" :title="t('jobs.discovery.categories')" :nodes="data.categories" :localized-url="localizedUrl" :search-filters="data.filters" heading />

                <JobDiscoveryTags heading-id="job-discovery-skills" kind="skills" :title="t('common.ui.skills')" :links="skillLinks" />
                <HiringCompanies :companies="data.companies" />
            </UiRegion>
        </template>
    </UiRegion>
</template>
