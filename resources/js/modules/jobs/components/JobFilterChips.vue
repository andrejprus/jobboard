<script setup lang="ts">
import { computed } from 'vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { useReferenceName } from '@/components/forms/referenceNames';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { professionLabel } from '@/components/forms/professionCategories';
import { professionFilters } from '../utils/professionGroups';
import { payModelLabels, fieldLabels, flagFilters, listFilters, scalarFilters, type FilterKey, type FilterLabels, type ListFilter, type ScalarFilter, type SearchSelection } from '../utils/searchFilters';

const props = defineProps<{ filters: SearchSelection; labels: FilterLabels }>();
const emit = defineEmits<{ remove: [filter: FilterKey, value?: string]; reset: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const languageName = useReferenceName('language');
const countryName = useReferenceName('region');
const chips = computed(() => [
    ...scalarFilters.filter((key) => props.filters[key]).map((key) => {
        const raw = props.filters[key] ?? '';
        const value = filterLabel(key, raw);
        return { key, label: key === 'q' ? value : t(fieldLabels[key]) + ' · ' + value, value: undefined };
    }),
    ...listFilters.flatMap((key) => (key === 'profession_ids'
        ? professionFilters(props.filters[key], props.labels).map(group => group.value)
        : props.filters[key] ?? []).map((value) => ({
        key, value, label: t(fieldLabels[key]) + ' · ' + filterLabel(key, value),
    }))),
    ...flagFilters.filter((key) => props.filters[key]).map((key) => ({ key, label: t(fieldLabels[key]), value: undefined })),
]);

function filterLabel(key: ScalarFilter | ListFilter, raw: string) {
    const label = props.labels[`${key}:${raw}`];
    if (label && label !== raw) return key === 'profession_ids' || key === 'profession_id'
        ? professionLabel(label, language.current) : label;
    if (key === 'languages') return languageName(raw);
    if (key === 'country_code') return countryName(raw);
    if (['min_openings', 'max_weekly_hours', 'workload_percent', 'q', 'country', 'city', 'location', 'salary_min', 'salary_max', 'salary_currency', 'radius_km'].includes(key)) return raw;
    const fallback = t('common.reference.unavailable');
    if (key === 'salary_type') return Object.hasOwn(payModelLabels, raw) ? t(payModelLabels[raw]) : fallback;
    if (key === 'schedule_type') return t('enums.job_schedule_type.' + raw + '.label', fallback);
    if (key === 'published_within' || key === 'salary_period') return t('jobs.search.' + key + '.' + raw, fallback);
    return fallback;
}
</script>

<template>
    <div v-if="chips.length" class="job-filter-chips flex min-w-0 flex-wrap items-center justify-between gap-2">
        <ul class="flex min-w-0 flex-1 flex-wrap gap-2" :aria-label="t('home.search.filters')">
            <li v-for="chip in chips" :key="chip.key + (chip.value ?? '')" class="min-w-0 max-w-full">
                <UiButton variant="secondary" size="sm" :aria-label="t('common.actions.removeNamed', undefined, { name: chip.label })" @click="emit('remove', chip.key, chip.value)">
                    <UiFlagLabel v-if="chip.key === 'languages'" :locale="chip.value" :label="chip.label" />
                    <UiFlagLabel v-else-if="chip.key === 'country' || chip.key === 'country_code'" :code="filters[chip.key]" :label="chip.label" />
                    <span v-else class="wrap-anywhere">{{ chip.label }}</span>
                    <UiIcon name="close" size="inline" class="shrink-0" />
                </UiButton>
            </li>
        </ul>
        <UiButton icon="restore" variant="ghost" size="sm" @click="emit('reset')">{{ t('jobs.search.reset') }}</UiButton>
    </div>
</template>
