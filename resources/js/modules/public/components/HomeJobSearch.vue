<script setup lang="ts">
import JobSearchFields from '@/modules/jobs/components/JobSearchFields.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, defineAsyncComponent, ref, shallowRef } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import type { OccupationSelection } from '@/components/forms/occupationSelection';
import FormField from '@/components/forms/FormField.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { Place } from '@/modules/geography/searchPlaces';
import { searchQuery, selectedIds, withOccupations, withProfessions, type SearchSelection } from '@/modules/jobs/utils/searchFilters';

const ProfessionPicker = defineAsyncComponent(() => import('@/modules/jobs/components/ProfessionPicker.vue'));
const JobSearchCatalog = defineAsyncComponent(() => import('@/components/jobs/JobSearchCatalog.vue'));

const router = useRouter();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const q = ref('');
const occupations = shallowRef<SearchSelection>({});
const categories = computed(() => selectedIds(occupations.value, 'category_id'));
const branches = computed(() => selectedIds(occupations.value, 'subcategory_id'));
const professions = computed(() => selectedIds(occupations.value, 'profession_id'));
function selectBranch(selection: OccupationSelection) {
    occupations.value = withOccupations(occupations.value, selection.categories, selection.subcategories);
}
function selectProfessions(ids: string[]) {
    occupations.value = withProfessions(occupations.value, ids);
}
const employment = ref<string | number>('');
const mode = ref('');
const place = shallowRef<Place | null>(null);
const filtersOpen = ref(false);
const selectedFilters = computed(() => [...categories.value, ...branches.value, ...professions.value, employment.value, mode.value].filter(Boolean).length);

const multiple = computed(() => categories.value.length + branches.value.length > 1);
const occupationField = computed(() => categories.value.length || !branches.value.length
    ? multiple.value ? 'category_ids' : 'category_id'
    : multiple.value ? 'subcategory_ids' : 'subcategory_id');
const selection = computed<SearchSelection>(() => {
    const selected = place.value;
    const region = selected?.kind === 'region' ? selected.id : selected?.region?.id;
    return {
        q: q.value.trim() || undefined,
        ...(multiple.value
            ? { category_ids: categories.value, subcategory_ids: branches.value }
            : { category_id: categories.value[0], subcategory_id: branches.value[0] }),
        profession_id: occupations.value.profession_id,
        profession_ids: occupations.value.profession_ids,
        employment_type: employment.value ? String(employment.value) : undefined,
        work_mode: mode.value || undefined,
        country_code: selected?.kind === 'country' ? selected.code : selected?.country?.code,
        region_id: region == null ? undefined : String(region),
        city_id: selected?.kind === 'city' ? String(selected.id) : undefined,
    };
});
const query = computed(() => ({ ...searchQuery(selection.value), lang: typeof route.query.lang === 'string' ? route.query.lang : undefined }));

function search() {
    void router.push({ name: 'jobs', query: query.value });
}
</script>

<template>
    <UiForm validation-route="legacy.jobs.index" :validation-values="selection" class="location-search-panel" :aria-label="t('home.search.form')" @submit="search">
        <JobSearchFields :filters="selection" v-model:keyword="q" v-model:place="place">
            <UiButton type="submit" icon="search" data-test="home-submit-search">
                {{ t('navigation.browseJobs') }}
            </UiButton>
        </JobSearchFields>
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
            <JobSearchCatalog v-if="filtersOpen" v-model:employment="employment" v-model:mode="mode">
                <FormField id="category" :name="occupationField" icon="category" :label="t('common.ui.category')">
                    <OccupationPicker multiple filter :category="categories" :subcategory="branches"
                        @apply="selectBranch" />
                </FormField>
                <FormField id="home-profession" :name="professions.length > 1 ? 'profession_ids' : 'profession_id'"
                    icon="briefcase" :label="t('candidate.search.profession')">
                    <ProfessionPicker :selected="professions" :category-ids="categories" :subcategory-ids="branches" @apply="selectProfessions" />
                </FormField>
            </JobSearchCatalog>
        </div>
    </UiForm>
</template>
