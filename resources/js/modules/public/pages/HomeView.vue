<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { onMounted, onWatcherCleanup, ref, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import UiContainer from '@/components/ui/UiContainer.vue';
import { errorMessage } from '@/localization/apiErrors';
import { publicHttpUrl } from '@/modules/jobs/utils/jobPresentation';
import { fromPageUrl } from '@/router/pageAddress';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';
import type { PublicHomeResponse } from '@/types/openapi.generated';
import HomeJobSearch from '../components/HomeJobSearch.vue';
import { loadPublicHome } from '../api';
import HomeHero from '../components/HomeHero.vue';
import HomeLatestJobs from '../components/HomeLatestJobs.vue';
import HomeDirectories from '../components/HomeDirectories.vue';
import HomeWorkspaceLinks from '../components/HomeWorkspaceLinks.vue';
import HomeGuides from '../components/HomeGuides.vue';
import HiringCompanies from '@/modules/jobs/components/HiringCompanies.vue';

type Overview = PublicHomeResponse['data'];

function isRecord(value: unknown): value is Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function isOverview(value: unknown): value is Overview {
    if (!isRecord(value) || !isRecord(value.quick_counts)) return false;
    const counts = value.quick_counts;
    const count = (n: unknown) => typeof n === 'number' && Number.isSafeInteger(n) && n >= 0;
    const rows = (items: unknown, valid: (row: Record<string, unknown>) => boolean) =>
        Array.isArray(items) && items.every(item => isRecord(item) && valid(item));
    const named = (row: Record<string, unknown>) => typeof row.name === 'string' && count(row.jobs_count);
    const entry = (row: Record<string, unknown>) => Number.isInteger(row.id) && named(row);
    const feed = (section: unknown, source: 'uzt' | 'partners') => section === undefined || (isRecord(section)
        && count(section.total) && count(section.last_page)
        && rows(section.data, row => typeof row.title === 'string' && typeof row.expires_on === 'string'
            && (row.employer === null || typeof row.employer === 'string')
            && publicHttpUrl(row.url) !== null && publicHttpUrl(row.source_url) !== null
            && (source === 'uzt' ? publicHttpUrl(row.license_url) !== null : typeof row.country === 'string')));

    return count(value.total_jobs) && count(value.total_hiring_companies)
        && [counts.today, counts.week, counts.salary, counts.remote].every(count)
        && rows(value.popular_professions, entry)
        && rows(value.categories, row => entry(row) && (row.icon === null || typeof row.icon === 'string'))
        && rows(value.companies, row => entry(row) && typeof row.slug === 'string')
        && rows(value.cities, row => named(row) && typeof row.country === 'string')
        && rows(value.latest_jobs, row => Number.isInteger(row.id) && typeof row.slug === 'string'
            && typeof row.title === 'string' && isRecord(row.company) && typeof row.company.name === 'string')
        && feed(value.uzt, 'uzt') && feed(value.partners, 'partners');
}

function takeInitialHome(locale: string): Overview | null {
    const node = document.getElementById('initial-home');
    if (!node) return null;
    node.remove();
    if (!(node instanceof HTMLScriptElement) || node.type !== 'application/json'
        || node.dataset.path !== fromPageUrl(location.pathname).split('?')[0] || node.dataset.locale !== locale) return null;
    try {
        const data: unknown = JSON.parse(node.textContent ?? '');
        return isOverview(data) ? data : null;
    } catch {
        return null;
    }
}

const platform = usePlatformUi();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const overview = shallowRef(takeInitialHome(language.current));
const loading = ref(overview.value === null);
const error = ref('');
const revision = ref(0);

watch([() => language.current, revision], async ([locale, attempt], [previousLocale]) => {
    const request = new AbortController();
    onWatcherCleanup(() => request.abort());
    if (locale !== previousLocale) overview.value = null;
    loading.value = true;
    error.value = '';
    try {
        const response = await loadPublicHome({ signal: request.signal, fresh: attempt > 0 });
        if (!request.signal.aborted) overview.value = response.data.data;
    } catch (reason) {
        if (!request.signal.aborted) {
            overview.value = null;
            error.value = errorMessage(reason, t('home.dataError'));
        }
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
}, { immediate: loading.value });

const sections = { candidate: 'home-candidate', employer: 'home-employer' };

function focusSection(section: unknown) {
    if (typeof section !== 'string' || !Object.hasOwn(sections, section)) return;
    const target = document.getElementById(sections[section as keyof typeof sections]);
    target?.focus({ preventScroll: true });
    target?.scrollIntoView?.({ block: 'start' });
}

onMounted(() => {
    if (!loading.value) focusSection(route.query.section);
});
watch([() => route.query.section, loading], ([section, pending]) => {
    if (!pending) focusSection(section);
}, { flush: 'post' });
</script>

<template>
    <UiRegion>
        <HomeHero :overview="overview" :loading="loading"><HomeJobSearch /></HomeHero>

        <UiContainer size="page" class="space-y-8 py-6">
            <HomeDirectories v-if="overview" :categories="platform.settings.ui_home_categories ? overview.categories : []" :cities="overview.cities" :professions="overview.popular_professions" />
            <HomeLatestJobs :overview="overview" :loading="loading" :error="error" @retry="revision++" />
            <HiringCompanies v-if="overview && platform.settings.ui_home_companies" :companies="overview.companies" home />

            <HomeWorkspaceLinks />
            <HomeGuides />
        </UiContainer>
    </UiRegion>
</template>
