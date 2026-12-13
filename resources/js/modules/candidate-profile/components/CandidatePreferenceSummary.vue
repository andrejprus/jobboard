<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { formatCurrency, formatDate, formatNumber } from '@/localization/format';
import { salaryPeriodKeys, searchStatusKeys } from '@/modules/candidate-preferences/schemas/workPreferences';
import { workFormatKey } from '@/modules/jobs/utils/jobPresentation';

const props = defineProps({ candidate: Object });
const language = useLanguageStore();
const { text: t } = language;

const preferences = computed(() => props.candidate?.preferences ?? {});
const workFormats = computed(() => (preferences.value.work_formats ?? []).map((value) => {
    const key = workFormatKey(value);
    return key ? t(key) : value;
}).join(', '));
const salaryPeriod = computed(() => {
    const key = salaryPeriodKeys[preferences.value.salary_period];
    return key ? t(key) : '';
});
const searchStatus = computed(() => {
    const status = props.candidate?.job_search_status;
    return Object.hasOwn(searchStatusKeys, status) ? searchStatusKeys[status] : undefined;
});
const salaryRange = computed(() => {
    const { minimum_salary, desired_salary, currency } = preferences.value;
    return [minimum_salary, desired_salary].filter((value) => value != null)
        .map((value) => currency
            ? formatCurrency(value, currency, undefined, language.current)
            : formatNumber(value, undefined, language.current))
        .join(' – ');
});
</script>

<template>
    <UiCard variant="surface" v-if="Object.keys(preferences).length || searchStatus" class="ui-section-flow p-5">
      <UiHeading as="h2" class="font-semibold text-strong">{{ t('navigation.candidate.preferences') }}</UiHeading>
      <dl class="grid gap-3 text-sm sm:grid-cols-2">
        <UiDescriptionItem v-if="searchStatus" class="only:col-span-full" icon="search" :label="t('candidate.ui.job-search-status')" term-class="text-muted">
            {{ t(searchStatus) }}
        </UiDescriptionItem>
        <UiDescriptionItem v-if="workFormats" class="only:col-span-full" icon="category" :label="t('common.ui.format')" term-class="text-muted">
            {{ workFormats }}
        </UiDescriptionItem>
        <UiDescriptionItem v-if="preferences.available_from" class="only:col-span-full" icon="verification" :label="t('candidate.ui.available-from')" term-class="text-muted">
            {{ formatDate(preferences.available_from, { dateStyle: 'medium' }, language.current) }}
        </UiDescriptionItem>
        <UiDescriptionItem v-if="preferences.minimum_salary != null || preferences.desired_salary != null" class="only:col-span-full" icon="salary" :label="t('candidate.ui.salary-expectations')" term-class="text-muted">
            {{ salaryPeriod ? `${salaryRange} / ${salaryPeriod}` : salaryRange }}
        </UiDescriptionItem>
        <UiDescriptionItem v-if="preferences.desired_positions?.length" class="only:col-span-full" icon="jobs" :label="t('candidate.ui.desired-positions')" term-class="text-muted">
            {{ preferences.desired_positions.join(', ') }}
        </UiDescriptionItem>
      </dl>
    </UiCard>
</template>
