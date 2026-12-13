<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { loadJobDiscovery } from '../api/discovery';
import countries from '../content/europe.json';

const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const lang = computed(() => typeof route.query.lang === 'string' ? { lang: route.query.lang } : {});
const groups = [
    { title: 'jobs.europe.local', items: countries.filter(item => !item.sites.length) },
    { title: 'jobs.europe.external', items: countries.filter(item => item.sites.length) },
];

const counts = ref(new Map<string, number>());
const pending = ref(true);
const request = new AbortController();
onMounted(async () => {
    try {
        const { data } = await loadJobDiscovery('countries', null, 1, { signal: request.signal });
        for (const country of data.data.children) {
            if (country.country_code && country.jobs_count != null) counts.value.set(country.country_code, country.jobs_count);
        }
    } catch {
        // A missing count must not hide a destination or imply an empty market.
        counts.value.clear();
    } finally {
        pending.value = false;
    }
});
onUnmounted(() => request.abort());
</script>

<template>
    <UiRegion as="article" class="europe-page" aria-labelledby="europe-title">
        <UiRegion as="header" class="europe-heading">
            <UiIcon name="website" size="information" />
            <UiRegion layout="flow">
                <UiHeading as="h1" id="europe-title">{{ t('jobs.europe.title') }}</UiHeading>
                <p class="text-secondary">{{ t('jobs.europe.intro') }}</p>
            </UiRegion>
            <UiButton variant="secondary" icon="search" :to="{ name: 'jobs', query: lang }">{{ t('jobs.search.title') }}</UiButton>
        </UiRegion>
        <section v-for="group in groups" :key="group.title" class="europe-section">
            <UiHeading as="h2">{{ t(group.title) }}</UiHeading>
            <div class="europe-grid">
                <article v-for="item in group.items" :key="item.code" class="europe-country" :data-country="item.code">
                    <header class="europe-identity">
                        <UiCountryFlag :code="item.code"><UiIcon name="website" size="primary" /></UiCountryFlag>
                        <UiHeading as="h3">{{ t(item.label) }}</UiHeading>
                        <template v-if="!item.sites.length">
                            <UiSkeleton v-if="pending" width="25%" />
                            <span v-else-if="counts.has(item.code)" class="europe-count">
                                {{ t('jobs.search.total', undefined, { count: formatNumber(counts.get(item.code) ?? 0, undefined, language.current) }) }}
                            </span>
                        </template>
                    </header>
                    <p v-if="item.provider" class="text-sm text-secondary">{{ item.provider }}</p>
                    <p>{{ t(item.description) }}</p>
                    <div class="europe-actions">
                        <UiButton v-if="!item.sites.length" icon="jobs" :to="{ name: 'jobs', query: { country_code: item.code, ...lang } }"
                            :aria-label="t('jobs.europe.browse') + ' · ' + t(item.label)">{{ t('jobs.europe.browse') }}</UiButton>
                        <UiButton v-for="site in item.sites" :key="site.url" icon="external" :href="site.url" variant="secondary"
                            rel="noopener noreferrer">{{ site.name }}</UiButton>
                    </div>
                </article>
            </div>
        </section>
    </UiRegion>
</template>
