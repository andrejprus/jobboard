<script setup lang="ts">
import { computed } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { fieldLabels, flagFilters, listFilters, scalarFilters, type FilterKey, type FilterLabels, type SearchSelection } from '../utils/searchFilters';

const props = defineProps<{ filters: SearchSelection; labels: FilterLabels }>();
const emit = defineEmits<{ remove: [filter: FilterKey, value?: string]; reset: [] }>();
const { text: t } = useLanguageStore();
const chips = computed(() => [
    ...scalarFilters.filter((key) => props.filters[key]).map((key) => {
        const raw = props.filters[key] ?? '';
        const value = props.labels[`${key}:${raw}`] || (key === 'published_within' || key === 'salary_period'
            ? t('jobs.search.' + key + '.' + raw, raw) : raw);
        return { key, label: key === 'q' ? value : t(fieldLabels[key]) + ' · ' + value, value: undefined };
    }),
    ...listFilters.flatMap((key) => (props.filters[key] ?? []).map((value) => ({
        key, value, label: t(fieldLabels[key]) + ' · ' + (props.labels[`${key}:${value}`] || value),
    }))),
    ...flagFilters.filter((key) => props.filters[key]).map((key) => ({ key, label: t(fieldLabels[key]), value: undefined })),
]);
</script>

<template>
    <div v-if="chips.length" class="flex flex-wrap items-center gap-2">
        <ul class="flex min-w-0 flex-wrap gap-2" :aria-label="t('home.search.filters')">
            <li v-for="chip in chips" :key="chip.key + (chip.value ?? '')" class="min-w-0 max-w-full">
                <UiButton variant="secondary" size="sm" :aria-label="t('common.actions.removeNamed', undefined, { name: chip.label })" @click="emit('remove', chip.key, chip.value)">
                    <span class="wrap-anywhere">{{ chip.label }}</span><UiIcon name="close" size="inline" />
                </UiButton>
            </li>
        </ul>
        <UiButton variant="ghost" size="sm" @click="emit('reset')">{{ t('jobs.search.reset') }}</UiButton>
    </div>
</template>
