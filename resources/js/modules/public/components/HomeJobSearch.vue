<script setup lang="ts">
import { computed, defineAsyncComponent, ref, shallowRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { Place } from './homeJobLocations';

const JobSearchCatalog = defineAsyncComponent(() => import('@/components/jobs/JobSearchCatalog.vue'));

const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const q = ref('');
const category = ref<string | number>('');
const employment = ref<string | number>('');
const mode = ref('');
const term = ref('');
const place = shallowRef<Place | null>(null);
const activePlace = computed(() => place.value ? `${place.value.kind}:${place.value.id}` : undefined);
const label = computed(() => place.value ? placeLabel(place.value) : '');
const places = shallowRef<Place[]>([]);
const loading = ref(false);
const failed = ref(false);
const filtersOpen = ref(false);
const selectedFilters = computed(() => [category.value, employment.value, mode.value].filter(Boolean).length);
const options = computed(() => places.value.map((item) => ({
    value: `${item.kind}:${item.id}`, label: placeLabel(item), place: item,
})));

function placeLabel(place: Place) {
    return [...new Set([place.name, place.region?.name, place.country?.name].filter(Boolean))].join(', ');
}

const countryCode = (place: Place | null) => place?.kind === 'country' ? place.code : place?.country?.code;

watch([term, () => language.current], ([query, locale], _, onCleanup) => {
    places.value = [];
    failed.value = false;
    loading.value = query.length >= 2;
    if (!loading.value) return;
    const controller = new AbortController();
    const timer = setTimeout(async () => {
        try {
            const { searchHomePlaces } = await import('./homeJobLocations');
            if (controller.signal.aborted) return;
            const result = await searchHomePlaces(query, locale, controller.signal);
            if (!controller.signal.aborted) places.value = result.data;
        } catch {
            if (!controller.signal.aborted) failed.value = true;
        } finally {
            if (!controller.signal.aborted) loading.value = false;
        }
    }, 250);
    onCleanup(() => { clearTimeout(timer); controller.abort(); });
});

watch(() => language.current, async (locale, _, onCleanup) => {
    const selected = place.value;
    if (!selected) return;
    const request = new AbortController();
    onCleanup(() => request.abort());
    try {
        const { localizedHomePlace } = await import('./homeJobLocations');
        if (request.signal.aborted) return;
        const translated = await localizedHomePlace(selected, locale, request.signal);
        if (translated && !request.signal.aborted && place.value === selected) place.value = translated;
    } catch {
        // The current selection and its canonical name remain usable during a failed lookup.
    }
});

function choose(option: { place: Place }) {
    place.value = option.place;
    term.value = '';
}

function clear() {
    place.value = null;
    term.value = '';
}

function updateLocation(input: string) {
    if (place.value && input !== label.value) place.value = null;
    term.value = input.trim();
}

const query = computed(() => {
    const selected = place.value;
    return {
        q: q.value.trim() || undefined,
        category_id: category.value || undefined,
        employment_type: employment.value || undefined,
        work_mode: mode.value || undefined,
        country_code: countryCode(selected),
        region_id: selected?.kind === 'region' ? selected.id : selected?.region?.id,
        city_id: selected?.kind === 'city' ? selected.id : undefined,
    };
});

function search() {
    void router.push({ name: 'jobs', query: query.value });
}

</script>

<template>
    <form class="rounded-xl border border-subtle bg-canvas p-4 shadow-sm sm:p-5" :aria-label="t('home.search.form')" @submit.prevent="search">
        <div class="grid gap-3 md:layout-home-search">
            <FormField name="q" :label="t('home.search.keyword')">
                <FormSearchInput v-model="q" maxlength="150" :placeholder="t('home.search.keywordPrompt')" />
            </FormField>
            <FormField name="location" :label="t('geography.location')" :error="failed ? t('common.reference.unavailable') : undefined">
                <FormCombobox :model-value="activePlace" :selected-label="label" :options="options" :filter="false" aria-autocomplete="list"
                    :placeholder="t('home.search.locationPrompt')" :aria-busy="loading || undefined" maxlength="120" clearable
                    @search="updateLocation" @select="choose" @clear="clear">
                    <template #prefix><UiCountryFlag :code="countryCode(place)" /></template>
                    <template #option="{ option }">
                        <span class="flex items-center gap-2"><UiCountryFlag :code="countryCode(option.place)" />{{ option.label }}</span>
                    </template>
                    <template #empty>
                        {{ loading ? t('jobs.search.loading') : !failed && term.length >= 2 ? t('home.search.noLocations') : t('home.search.locationPrompt') }}
                    </template>
                </FormCombobox>
            </FormField>
            <UiButton type="submit" class="self-end" data-test="home-submit-search">
                <template #leading><UiIcon name="search" size="button" /></template>
                {{ t('navigation.browseJobs') }}
            </UiButton>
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
    </form>
</template>
