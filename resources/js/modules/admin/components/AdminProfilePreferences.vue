<script setup>
import { computed } from 'vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import EditorFields from '@/components/candidates/EditorFields.vue';
import FormField from '@/components/forms/FormField.vue';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({ errors: Object, types: Array });
const model = defineModel({ type: Object, required: true });
const { text: t } = useLanguageStore();
const issues = computed(() => Object.fromEntries(Object.entries(props.errors ?? {})
    .filter(([key]) => key.startsWith('preferences.')).map(([key, error]) => [key.slice(12), error])));
const types = computed(() => props.types.map(type => ({ value: type.id, label: type.name, icon: 'jobs' })));
const period = [
    { value: 'hour', labelKey: 'jobs.search.salary_period.hourly' },
    { value: 'month', labelKey: 'jobs.search.salary_period.monthly' },
    { value: 'year', labelKey: 'jobs.search.salary_period.yearly' },
];
const fields = [
    { key: 'desired_positions', type: 'tags', labelKey: 'candidate.ui.desired-job-title' },
    { key: 'industries', type: 'tags', labelKey: 'candidate.ui.industries' },
    { key: 'work_formats', type: 'tags', labelKey: 'jobs.ui.work-format' },
    { key: 'countries', type: 'tags', labelKey: 'geography.countries' },
    { key: 'cities', type: 'tags', labelKey: 'geography.cities' },
    { key: 'radius_km', type: 'number', labelKey: 'candidate.ui.search-radius-km', min: 0, max: 1000 },
    { key: 'schedule', type: 'text', labelKey: 'candidate.ui.preferred-schedule', maxlength: 200 },
    { key: 'minimum_salary', type: 'number', labelKey: 'jobForm.ui.minimum-salary', min: 0 },
    { key: 'desired_salary', type: 'number', labelKey: 'candidate.ui.expected-salary', min: 0 },
    { key: 'currency', type: 'reference', labelKey: 'candidate.search.currency', catalog: 'currencies', valueKey: 'code', allowLegacy: true },
    { key: 'salary_period', type: 'choices', labelKey: 'company.directory.field.salary_period', options: period },
    { key: 'available_from', type: 'date', labelKey: 'candidate.ui.available-from' },
    { key: 'travel', type: 'checkbox', labelKey: 'candidate.ui.open-to-business-travel' },
    { key: 'relocate', type: 'checkbox', labelKey: 'candidate.ui.open-to-relocation' },
];
</script>

<template>
    <UiDisclosure :summary="t('candidate.search.workPreferences')" icon="lucide:sliders-horizontal" class="space-y-4"
        :open="Object.keys(issues).length > 0 || undefined">
        <FormField icon="category" name="profile.preferences.category_ids" :label="t('candidate.ui.job-categories')" :error="issues.category_ids">
            <OccupationPicker category-only multiple :category="model.category_ids ?? []"
                @apply="model.category_ids = $event.categories.map(Number)" />
        </FormField>
        <FormField icon="jobs" name="profile.preferences.job_type_ids" :label="t('candidate.ui.employment-types')" :error="issues.job_type_ids">
            <FormMultiSelect :options="types" :model-value="model.job_type_ids ?? []" @update:model-value="model.job_type_ids = $event" />
        </FormField>
        <EditorFields v-model="model" name-prefix="profile.preferences." :fields="fields" :errors="issues" />
    </UiDisclosure>
</template>
