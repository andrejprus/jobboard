<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { onMounted, onWatcherCleanup, ref, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import UiContainer from '@/components/ui/UiContainer.vue';
import { errorMessage } from '@/localization/apiErrors';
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

const platform = usePlatformUi();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const overview = shallowRef<PublicHomeResponse['data'] | null>(null);
const loading = ref(true);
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
}, { immediate: true });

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
