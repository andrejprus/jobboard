<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import LocationSearchField from '@/components/geography/LocationSearchField.vue';
import type { Place } from '@/modules/geography/searchPlaces';
import type { FilterLabels, SearchSelection } from '../utils/searchFilters';
import { computed, onScopeDispose, ref, watch } from 'vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

const props = withDefaults(defineProps<{ validationRoute?: string; keyword: string; filters: SearchSelection; labels: FilterLabels; errors?: string[]; debounce?: number; pending?: boolean }>(), { debounce: searchDebounceMs });
const emit = defineEmits<{
    search: [keyword: string];
    draft: [keyword: string];
    location: [place: Place | string | null];
}>();
const typedLocation = ref<string | null>(null);
const chosenPlace = ref<Place | null>(null);
const selectedLocation = computed(() => {
    const { filters, labels } = props;
    for (const key of ['city_id', 'region_id', 'country_code', 'location', 'city', 'country'] as const) {
        const value = filters[key];
        if (!value) continue;
        const label = labels[`${key}:${value}`] ?? (key.endsWith('_id') || key === 'country_code' ? '' : value);
        return { key: key + ':' + value, label, country: filters.country_code };
    }
    return undefined;
});
watch(() => selectedLocation.value?.key, () => {
    typedLocation.value = null;
    chosenPlace.value = null;
});
const keyword = ref(props.keyword);
const { text: t } = useLanguageStore();

let timer: ReturnType<typeof setTimeout> | undefined;

function selectLocation(place: Place | string | null) {
    clearTimeout(timer);
    typedLocation.value = null;
    emit('location', place);
}

// Keep the submit button in place until the click when the mobile suggestions collapse.
function focusSubmit(event: MouseEvent) {
    if (event.detail && event.currentTarget instanceof HTMLButtonElement) event.currentTarget.focus({ preventScroll: true });
}

function submit() {
    if (typedLocation.value !== null) return selectLocation(typedLocation.value || null);
    search();
}

function search() {
    clearTimeout(timer);
    const term = keyword.value.trim();
    if (term !== props.keyword) emit('search', term);
}

function input(value: string) {
    keyword.value = value;
    emit('draft', value.trim());
    clearTimeout(timer);
    timer = setTimeout(search, props.debounce);
}

watch(() => props.keyword, (value) => {
    clearTimeout(timer);
    keyword.value = value;
});
onScopeDispose(() => clearTimeout(timer));
</script>

<template>
    <UiForm :validation-route="validationRoute ?? 'legacy.jobs.index'" class="job-search-bar min-w-0" role="search" :aria-label="t('jobs.search.title')" @submit="submit">
        <FormSearchActions class="home-search-actions">
            <div class="home-search-fields">
                <FormField icon="search" id="search" name="q" :label="t('home.search.keyword')" :error="keyword === props.keyword ? errors : undefined">
                    <FormSearchInput :model-value="keyword" maxlength="150" :pending="pending" :placeholder="t('home.search.keywordPrompt')"
                        @update:model-value="input" @clear="search" />
                </FormField>
                <LocationSearchField allow-custom-value v-model="chosenPlace" :current="selectedLocation" @search="typedLocation = $event" @selected="selectLocation" />
            </div>
            <template #actions>
                <UiButton type="submit" icon="search" size="lg" class="job-search-submit" @mousedown.prevent @click="focusSubmit">{{ t('common.ui.search') }}</UiButton>
            </template>
        </FormSearchActions>
    </UiForm>
</template>
