<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { computed, defineAsyncComponent, ref, shallowRef } from 'vue';
import { useRouter } from 'vue-router';
import LocationSearchField from '@/components/geography/LocationSearchField.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { Place } from '@/modules/geography/searchPlaces';

const JobSearchCatalog = defineAsyncComponent(() => import('@/components/jobs/JobSearchCatalog.vue'));

const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const q = ref('');
const category = ref<string | number>('');
const employment = ref<string | number>('');
const mode = ref('');
const place = shallowRef<Place | null>(null);
const filtersOpen = ref(false);
const selectedFilters = computed(() => [category.value, employment.value, mode.value].filter(Boolean).length);

const query = computed(() => {
    const selected = place.value;
    return {
        q: q.value.trim() || undefined,
        category_id: category.value || undefined,
        employment_type: employment.value || undefined,
        work_mode: mode.value || undefined,
        country_code: selected?.kind === 'country' ? selected.code : selected?.country?.code,
        region_id: selected?.kind === 'region' ? selected.id : selected?.region?.id,
        city_id: selected?.kind === 'city' ? selected.id : undefined,
    };
});

function search() {
    void router.push({ name: 'jobs', query: query.value });
}

</script>

<template>
    <UiForm validation-route="legacy.jobs.index" :validation-values="query" class="rounded-xl border border-subtle bg-canvas p-4 shadow-sm sm:p-5" :aria-label="t('home.search.form')" @submit="search">
        <div class="grid items-start gap-3 md:grid-cols-2">
            <FormField icon="search" name="q" :label="t('home.search.keyword')">
                <FormSearchActions>
                    <FormSearchInput v-model="q" maxlength="150" :placeholder="t('home.search.keywordPrompt')" />
                    <template #actions>
                        <UiButton type="submit" data-test="home-submit-search">
                            <template #leading><UiIcon name="search" size="button" /></template>
                            {{ t('navigation.browseJobs') }}
                        </UiButton>
                    </template>
                </FormSearchActions>
            </FormField>
            <LocationSearchField v-model="place" />
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
            <UiButton type="button" variant="ghost" size="sm" :aria-expanded="filtersOpen" aria-controls="home-job-filters" @click="filtersOpen = !filtersOpen">
                <template #leading><UiIcon name="filters" size="button" /></template>
                {{ t('home.search.filters') }}<template v-if="selectedFilters"> ({{ formatNumber(selectedFilters, undefined, language.current) }})</template>
            </UiButton>
            <UiButton :to="{ name: 'jobs', query: { ...query, advanced: '1' } }" variant="ghost" size="sm">
                <template #leading><UiIcon name="advanced-search" size="button" /></template>
                {{ t('home.search.advanced') }}
            </UiButton>
        </div>
        <div v-show="filtersOpen" id="home-job-filters" class="mt-3 grid gap-3 border-t border-subtle pt-4 sm:grid-cols-3">
            <JobSearchCatalog v-if="filtersOpen" v-model:category="category" v-model:employment="employment" v-model:mode="mode" />
        </div>
    </UiForm>
</template>
