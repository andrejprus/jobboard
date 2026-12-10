<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import JobSearchCatalog from '@/components/jobs/JobSearchCatalog.vue';
import { fetchGeography, geographyDetail } from '@/modules/geography/api';
import { useLanguageStore } from '@/stores/language';

type Place = {
    id: number;
    kind: 'country' | 'region' | 'city';
    name: string;
    code?: string;
    country?: { code: string; name: string };
    region?: { id: number; name: string } | null;
};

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
const options = computed(() => places.value.map((item) => ({
    value: `${item.kind}:${item.id}`, label: placeLabel(item), place: item,
})));

function placeLabel(place: Place) {
    return [...new Set([place.name, place.region?.name, place.country?.name].filter(Boolean))].join(', ');
}

const countryCode = (place: Place | null) => place?.kind === 'country' ? place.code : place?.country?.code;

watch([term, () => language.current], ([input, locale], _, onCleanup) => {
    const query = input.trim();
    places.value = [];
    failed.value = false;
    loading.value = query.length >= 2;
    if (!loading.value) return;
    const controller = new AbortController();
    const timer = setTimeout(async () => {
        try {
            const result = await fetchGeography('public', '/locations/search', { params: { q: query, locale, per_page: 8 }, signal: controller.signal }) as { data: Place[] };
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
    const kinds = { country: 'countries', region: 'regions', city: 'cities' };
    const path = geographyDetail(kinds[selected.kind], selected.kind === 'country' ? selected.code : selected.id);
    if (!path) return;

    const request = new AbortController();
    onCleanup(() => request.abort());
    try {
        const response = await fetchGeography('public', path, { params: { locale }, signal: request.signal });
        if (!response || typeof response !== 'object' || !('data' in response)) return;
        const data = response.data;
        if (!data || typeof data !== 'object' || !('name' in data) || typeof data.name !== 'string') return;
        if (!request.signal.aborted && place.value === selected) place.value = { ...selected, ...data, name: data.name };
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
    term.value = input;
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
    <form class="ui-surface p-4 sm:p-5" :aria-label="t('home.search.form')" @submit.prevent="search">
        <div class="grid gap-3 md:layout-home-search">
            <FormField name="q" :label="t('home.search.keyword')">
                <FormInput v-model="q" type="search" maxlength="150" :placeholder="t('home.search.keywordPrompt')" />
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
                        {{ loading ? t('jobs.search.loading') : !failed && term.trim().length >= 2 ? t('home.search.noLocations') : t('home.search.locationPrompt') }}
                    </template>
                </FormCombobox>
            </FormField>
            <UiButton type="submit" class="self-end">
                <template #leading><UiIcon name="search" size="button" /></template>
                {{ t('navigation.browseJobs') }}
            </UiButton>
        </div>
        <div id="home-job-filters" class="mt-4 gap-3 border-t border-subtle pt-4 sm:grid-cols-3" :class="filtersOpen ? 'grid' : 'hidden sm:grid'">
            <JobSearchCatalog v-model:category="category" v-model:employment="employment" v-model:mode="mode" />
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 sm:justify-end">
            <div class="sm:hidden">
                <UiButton type="button" variant="ghost" size="sm" :aria-expanded="filtersOpen" aria-controls="home-job-filters" @click="filtersOpen = !filtersOpen">
                    <template #leading><UiIcon name="filters" size="button" /></template>
                    {{ t('home.search.filters') }}
                </UiButton>
            </div>
            <UiButton :to="{ name: 'jobs', query: { ...query, advanced: '1' } }" variant="ghost" size="sm">
                <template #leading><UiIcon name="advanced-search" size="button" /></template>
                {{ t('home.search.advanced') }}
            </UiButton>
        </div>
    </form>
</template>
