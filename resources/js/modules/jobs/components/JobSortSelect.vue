<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useLanguageStore } from '@/stores/language';
import { isSalarySort, sortOptions, type SearchSort } from '../utils/searchFilters';

const props = defineProps<{ salaryComparable: boolean }>();
const sort = defineModel<SearchSort>({ required: true });
const { text: t } = useLanguageStore();
const options = computed(() => sortOptions.map((value) => ({
    value,
    label: t('jobs.search.sort.' + value),
    disabled: isSalarySort(value) && !props.salaryComparable,
})));
</script>

<template>
    <FormField id="job-search-sort" :label="t('jobs.search.sort')" :description="salaryComparable ? undefined : t('jobs.search.salarySortHint')">
        <FormSelect v-model="sort" :options="options" />
    </FormField>
</template>
