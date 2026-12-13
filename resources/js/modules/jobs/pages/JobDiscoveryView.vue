<script setup lang="ts">
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import type { OccupationSelection } from '@/components/forms/occupationSelection';
import MediaGallery from '@/components/data-display/MediaGallery.vue';
import { computed, defineAsyncComponent, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '@/api/errors';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import JobList from '@/components/jobs/JobList.vue';
import JobDiscoveryHeading from '../components/JobDiscoveryHeading.vue';
import UiBreadcrumbs from '@/components/navigation/UiBreadcrumbs.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { JobDiscoveryResponse } from '@/types/openapi.generated';
import { loadJobDiscovery } from '../api/discovery';
import LocationDirectory from '../components/LocationDirectory.vue';
import JobDiscoveryBranches from '../components/JobDiscoveryBranches.vue';
import { discoveryGroup, discoveryKind, discoveryLink, discoveryRoots, type DiscoveryRoot } from '../utils/discoveryRoutes';

const UztVacancies = defineAsyncComponent(() => import('../components/UztVacancies.vue'));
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
const rootTitle = computed(() => t(discoveryRoots[props.root].label));
const activeNode = computed(() => data.value?.hierarchy.at(-1));
const title = computed(() => notFound.value ? t('errors.notFound.title') : activeNode.value?.name ?? rootTitle.value);
const jobCount = (value: number) => t('jobs.search.total', undefined, { count: value });

const branchTitle = computed(() => {
    switch (data.value?.children_kind) {
        case 'subcategories': return t('jobs.discovery.subcategories');
        case 'professions': return t('jobs.discovery.professions');
        case 'regions': return t('geography.regions');
        case 'cities': return t('geography.cities');
        case 'countries': return t('geography.countries');
        default: return rootTitle.value;
    }
});

const branchNodes = computed(() => {
    const current = data.value;
    if (!current) return [];
    if (current.kind === 'categories') return current.children.filter((child) => child.kind !== 'professions');
    const country = current.filters.country_code;
    return country ? current.children.map((child) => ({ ...child, country_code: child.country_code ?? country })) : current.children;
});
const directoryOnly = computed(() => geography.value && branchNodes.value.length > 0
    && branchNodes.value.every((node) => node.jobs_count === null));
const directProfessions = computed(() => data.value?.kind === 'categories'
    ? data.value.children.filter((child) => child.kind === 'professions') : []);

const breadcrumbs = computed(() => [
    { id: 'home', icon: 'home' as const, label: t('navigation.public.home'), to: { name: 'home', query: { lang: localizedUrl.value } } },
    { id: props.root, label: rootTitle.value, to: discoveryLink(props.root, localizedUrl.value) },
    ...(data.value?.hierarchy ?? []).map((node) => ({
        id: node.kind + '-' + node.id,
        label: node.name,
        to: discoveryLink(props.root, localizedUrl.value, node),
        country: node.kind === 'countries' ? node.country_code : undefined,
    })),
    ...(notFound.value ? [{ label: title.value }] : []),
]);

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
    const location = geography.value ? data.value?.filters : {};
    void router.push({ name: 'jobs', query: { ...location, lang: localizedUrl.value, 'category_ids[]': categories, 'subcategory_ids[]': subcategories } });
}

function changePage(next: number) {
    void router.push({ query: { ...route.query, page: next > 1 ? String(next) : undefined } });
}
</script>

<template>
    <div class="min-w-0 space-y-6 py-5 sm:py-6">
        <UiBreadcrumbs :items="breadcrumbs" :label="t('jobs.detail.breadcrumbs')" />
        <JobDiscoveryHeading :title="title" :node="activeNode" :hierarchy="data?.hierarchy ?? []" :geography="geography"
                :locale="localizedUrl" :show-jobs="Boolean(data && (data.jobs_count || geography))" :job-search="jobSearch" />

        <OccupationPicker v-if="data && (!geography || entry)" class="sm:max-w-md" multiple filter
            :category="data.filters.category_id" :subcategory="data.filters.subcategory_id" @apply="browseOccupations" />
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
            <div v-else class="space-y-8" :aria-busy="loading || undefined">
                <p v-if="directoryOnly && !entry" class="flex min-w-0 items-center gap-2 text-sm text-secondary wrap-anywhere">
                    <UiIcon name="info" decorative /> {{ t('jobs.discovery.emptyDirectory') }}
                </p>
                <section v-if="branchNodes.length || directProfessions.length" class="space-y-4" :class="{ 'location-directory': geography }">
                    <LocationDirectory v-if="data.kind === 'regions'" :key="entry ?? undefined" :nodes="branchNodes" :localized-url="localizedUrl" />
                    <JobDiscoveryBranches v-else :title="branchTitle" :nodes="branchNodes" :localized-url="localizedUrl" :heading="Boolean(entry) || geography" />
                    <JobDiscoveryBranches :title="t('jobs.discovery.professions')" :nodes="directProfessions" :localized-url="localizedUrl" heading />
                    <div v-if="!continuous && data.last_page > 1" class="space-y-2 text-center">
                        <p class="text-sm text-secondary tabular-nums">{{ t('jobs.search.page', undefined, { page: data.page, total: data.last_page }) }}</p>
                        <UiPagination :label="`${branchTitle} · ${t('common.ui.pagination')}`" :page="data.page" :last-page="data.last_page"
                            :loading="loading" size="md" compact @update:page="changePage" />
                    </div>
                </section>

                <OccupationProfile v-if="data.kind === 'professions' && data.filters.profession_id" :profession="data.filters.profession_id" expanded />
                <section v-if="data.popular_professions?.length" aria-labelledby="job-discovery-roles" class="ui-section-flow">
                    <UiHeading id="job-discovery-roles" as="h2">{{ t('jobs.discovery.popularProfessions') }}</UiHeading>
                    <ul class="flex flex-wrap gap-2" role="list">
                        <li v-for="role in data.popular_professions" :key="role.id" class="min-w-0">
                            <UiButton icon="jobs" variant="secondary" size="sm"
                                :to="discoveryLink('categories', localizedUrl, { kind: 'professions', id: role.id })">
                                {{ role.name }} · {{ jobCount(role.jobs_count) }}
                            </UiButton>
                        </li>
                    </ul>
                </section>
                <JobDiscoveryBranches :title="t('home.cities')" :nodes="data.cities" :localized-url="localizedUrl"
                    :search-filters="root === 'categories' ? data.filters : undefined" heading />

                <section v-if="data.latest_jobs.length" aria-labelledby="job-discovery-openings" class="ui-section-flow">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <UiHeading id="job-discovery-openings" as="h2">{{ t('home.featuredJobs') }}</UiHeading>
                        <p v-if="data.jobs_count !== null" class="text-sm text-secondary">{{ jobCount(data.jobs_count) }}</p>
                    </div>
                    <JobList :jobs="data.latest_jobs" :columns="3" />
                </section>
                <section v-else-if="entry && !data.uzt?.total" class="ui-section-flow" aria-labelledby="job-discovery-openings">
                    <UiHeading id="job-discovery-openings" as="h2">{{ t('home.featuredJobs') }}</UiHeading>
                    <StateBlock :title="t('jobs.discovery.emptyNode')">
                        <template v-if="!geography" #action><UiButton icon="jobs" :to="{ name: 'jobs', query: jobSearch }" variant="secondary">{{ t('navigation.browseJobs') }}</UiButton></template>
                    </StateBlock>
                </section>

                <div v-if="data.uzt?.data.length" class="ui-section-flow">
                    <UztVacancies :items="data.uzt.data" />
                    <UiButton icon="jobs" :to="{ name: 'jobs', query: jobSearch }" variant="secondary">
                        {{ t('navigation.browseJobs') }} · {{ jobCount(data.jobs_count ?? data.uzt.total) }}
                    </UiButton>
                </div>

                <JobDiscoveryBranches :title="t('jobs.discovery.categories')" :nodes="data.categories" :localized-url="localizedUrl" :search-filters="data.filters" heading />

                <section v-if="data.skills.length" aria-labelledby="job-discovery-skills" class="ui-section-flow">
                    <UiHeading id="job-discovery-skills" as="h2">{{ t('common.ui.skills') }}</UiHeading>
                    <ul class="flex flex-wrap gap-2" role="list">
                        <li v-for="skill in data.skills" :key="skill.id">
                            <UiButton icon="skills" variant="secondary" size="sm"
                                :to="{ name: 'jobs', query: { ...jobSearch, skills: String(skill.id) } }">{{ skill.name }}</UiButton>
                        </li>
                    </ul>
                </section>

                <section v-if="data.companies.length" aria-labelledby="job-discovery-companies" class="ui-section-flow">
                    <UiHeading id="job-discovery-companies" as="h2">{{ t('home.companies') }}</UiHeading>
                    <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" role="list">
                        <li v-for="company in data.companies" :key="company.id" class="min-w-0">
                            <UiLink purpose="record" variant="plain" :to="{ name: 'company-details', params: { slug: company.slug } }"
                                class="ui-surface flex h-full items-center gap-3 rounded-lg p-4 hover:border-control">
                                <UiAvatar :name="company.name" :src="company.logo ?? ''" decorative />
                                <span class="min-w-0 space-y-1 wrap-anywhere">
                                    <span class="block font-semibold text-strong">{{ company.name }}</span>
                                    <span class="block text-caption text-secondary">{{ jobCount(company.jobs_count) }}</span>
                                    <UiStatusBadge v-if="company.verified" status="verified" :label="t('common.status.verified')" :dot="false" />
                                </span>
                            </UiLink>
                        </li>
                    </ul>
                </section>
            </div>
        </template>
    </div>
</template>
