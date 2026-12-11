<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useLanguageStore } from '@/stores/language';
import { isSalarySort, sortOptions, type SearchSort } from '../utils/searchFilters';

const props = defineProps<{ salaryComparable: boolean; salaryControls?: boolean }>();
const sort = defineModel<SearchSort>({ required: true });
const { text: t } = useLanguageStore();
const options = computed(() => sortOptions.filter((value) => props.salaryControls !== false || !isSalarySort(value) || sort.value === value).map((value) => ({
    value,
    label: t('jobs.search.sort.' + value),
    disabled: isSalarySort(value) && !props.salaryComparable,
})));
</script>

<template>
    <FormField icon="sort" id="job-search-sort" :label="t('jobs.search.sort')" :description="salaryComparable || salaryControls === false ? undefined : t('jobs.search.salarySortHint')">
        <FormSelect v-model="sort" :options="options" />
    </FormField>
</template>
