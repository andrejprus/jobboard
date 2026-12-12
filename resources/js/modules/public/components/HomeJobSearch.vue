<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import { computed, defineAsyncComponent, ref, shallowRef } from 'vue';
import { useRouter } from 'vue-router';
import LocationSearchField from '@/components/geography/LocationSearchField.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { PublicReferenceEntry } from '@/types/openapi.generated';
import type { Place } from '@/modules/geography/searchPlaces';

const JobFilterLookup = defineAsyncComponent(() => import('@/modules/jobs/components/JobFilterLookup.vue'));
const JobSearchCatalog = defineAsyncComponent(() => import('@/components/jobs/JobSearchCatalog.vue'));

const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const q = ref('');
const category = ref<string | number>('');
const parent = ref<number | null>(null);
const profession = ref('');
const branch = ref('');
function selectCategory(id: string | number) {
    if (String(id) !== String(category.value)) {
        branch.value = '';
        profession.value = '';
    }
    category.value = id;
}
function selectBranch(entry?: PublicReferenceEntry) {
    if (entry?.category_id) category.value = entry.category_id;
    if (String(entry?.id ?? '') !== branch.value) profession.value = '';
    branch.value = String(entry?.id ?? '');
}
function selectProfession(entry?: PublicReferenceEntry) {
    if (entry?.category_id) {
        category.value = entry.category_id;
        branch.value = String(entry.subcategory_id ?? '');
    }
    profession.value = String(entry?.id ?? '');
}
const employment = ref<string | number>('');
const mode = ref('');
const place = shallowRef<Place | null>(null);
const filtersOpen = ref(false);
const selectedFilters = computed(() => [category.value, branch.value, profession.value, employment.value, mode.value].filter(Boolean).length);

const query = computed(() => {
    const selected = place.value;
    return {
        q: q.value.trim() || undefined,
        category_id: category.value || undefined,
        subcategory_id: branch.value || undefined,
        profession_id: profession.value || undefined,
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
    <UiForm validation-route="legacy.jobs.index" :validation-values="query" class="rounded-lg border border-subtle bg-surface p-4 sm:p-6" :aria-label="t('home.search.form')" @submit="search">
        <FormSearchActions class="home-search-actions">
            <div class="home-search-fields">
                <FormField icon="search" name="q" :label="t('home.search.keyword')">
                    <FormSearchInput v-model="q" maxlength="150" :placeholder="t('home.search.keywordPrompt')" />
                </FormField>
                <LocationSearchField v-model="place" />
            </div>
            <template #actions>
                <UiButton type="submit" icon="search" data-test="home-submit-search">
                    {{ t('navigation.browseJobs') }}
                </UiButton>
            </template>
        </FormSearchActions>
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
            <JobSearchCatalog v-if="filtersOpen" :category="category" v-model:employment="employment" v-model:mode="mode"
                @update:category="selectCategory" @selection="parent = $event.parentId">
                <template #after-category>
                    <JobFilterLookup id="home-subcategory" name="subcategory_id" kind="subcategories" :model-value="branch"
                        :label="t('common.ui.subcategory')" :parent-id="parent" @selection="selectBranch" />
                    <JobFilterLookup id="home-profession" name="profession_id" kind="professions" :model-value="profession"
                        :label="t('candidate.search.profession')" :parent-id="Number(branch) || parent" @selection="selectProfession" />
                </template>
            </JobSearchCatalog>
        </div>
    </UiForm>
</template>
