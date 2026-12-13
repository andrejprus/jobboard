<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import type { Place } from '@/modules/geography/searchPlaces';
import type { SemanticIconName } from '@/components/icons/registry';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { useLanguageStore } from '@/stores/language';
import { fieldLabels, withLocation, type FilterLabels, type FlagFilter, type SearchSelection } from '../utils/searchFilters';
import JobSearchBar from './JobSearchBar.vue';

const props = defineProps<{
    labels: FilterLabels;
    validationRoute: string;
    filters: SearchSelection;
    errors?: string[];
    pending: boolean;
    savedTitle?: string;
    canSave: boolean;
    changed: boolean;
    findingSearch: boolean;
    lookupFailed: boolean;
    savingChanges: boolean;
    saveError: string;
    notice: boolean;
    saved: boolean;
}>();
const emit = defineEmits<{
    place: [value: SearchSelection];
    save: [];
    retry: [];
    draft: [keyword: string];
    search: [keyword: string];
    toggle: [flag: FlagFilter];
}>();

function changePlace(value: Place | string | null) {
    const place = typeof value === 'string' ? null : value;
    const selection = withLocation(props.filters, {
        country: (place?.kind === 'country' ? place.code : place?.country?.code) ?? null,
        region: place?.kind === 'region' ? place.id : place?.region?.id ?? null,
        city: place?.kind === 'city' ? place.id : null,
    });
    if (typeof value === 'string') selection.location = value;
    emit('place', selection);
}

const route = useRoute();
const { text: t } = useLanguageStore();
const platform = usePlatformUi();
const shortcuts = [
    { field: 'only_new', icon: 'time' },
    { field: 'has_salary', icon: 'salary' },
    { field: 'no_experience', icon: 'register' },
    { field: 'internship', icon: 'education' },
    { field: 'verified_company', icon: 'verification' },
] as const satisfies readonly { field: FlagFilter; icon: SemanticIconName }[];
const visibleShortcuts = computed(() => shortcuts.filter(({ field }) => field !== 'has_salary' || platform.settings.ui_search_salary));
</script>

<template>
    <header class="job-search-hero">
        <div class="job-search-heading flex flex-wrap items-center gap-x-4 gap-y-1">
            <div class="min-w-0 space-y-1">
                <UiHeading as="h1" size="lg">{{ t('jobs.search.title') }}</UiHeading>
                <p v-if="savedTitle" class="text-sm text-secondary wrap-anywhere">
                    <UiLink purpose="text" :to="{ name: 'candidate.saved-searches' }">{{ t('navigation.candidate.saved-searches') }}</UiLink> · {{ savedTitle }}
                </p>
            </div>
            <UiButton variant="ghost" size="sm" icon="website" :to="{ name: 'jobs-in-europe', query: { lang: route.query.lang } }">
                {{ t('jobs.europe.title') }}
            </UiButton>
        </div>
        <UiButton v-if="lookupFailed" class="job-search-save" variant="secondary" icon="refresh" :aria-label="t('jobs.search.retry')" @click="$emit('retry')">
            <span class="job-search-save-label">{{ t('jobs.search.retry') }}</span>
        </UiButton>
        <UiButton v-else-if="canSave && (changed || !saved)" class="job-search-save" :variant="changed ? 'primary' : 'secondary'"
            :disabled="findingSearch" :loading="savingChanges" :icon="changed ? 'save' : 'favorites'" :aria-label="t(changed ? 'jobs.ui.save-changes' : 'candidate.ui.save-search')" @click="$emit('save')">
            <span class="job-search-save-label">{{ t(changed ? 'jobs.ui.save-changes' : 'candidate.ui.save-search') }}</span>
        </UiButton>
        <JobSearchBar :filters="filters" :labels="labels" @location="changePlace" :validation-route="validationRoute" :keyword="filters.q ?? ''" :errors="errors" :pending="pending"
            @draft="$emit('draft', $event)" @search="$emit('search', $event)" />
        <div role="group" :aria-label="t('home.search.filters')" class="job-search-quick">
            <UiButton v-for="{ field, icon } in visibleShortcuts" :key="field" :icon="icon" size="sm" variant="secondary"
                :aria-pressed="Boolean(filters[field])" @click="$emit('toggle', field)">
                {{ t(fieldLabels[field]) }}
            </UiButton>
        </div>
        <div v-if="lookupFailed || saveError || (notice && !changed)" class="job-search-feedback space-y-2">
            <p v-if="lookupFailed" role="alert" class="text-sm text-danger">{{ t('errors.sectionLoadFailed') }}</p>
            <p v-if="saveError" role="alert" class="text-sm text-danger">{{ saveError }}</p>
            <p v-if="notice && !changed" role="status" class="flex flex-wrap items-center gap-2 text-sm text-success">
                <UiIcon name="success" />{{ t('jobs.search.saved') }}
                <UiButton icon="favorites" variant="secondary" size="sm" :to="{ name: 'candidate.saved-searches' }">{{ t('navigation.candidate.saved-searches') }}</UiButton>
            </p>
        </div>
    </header>
</template>
