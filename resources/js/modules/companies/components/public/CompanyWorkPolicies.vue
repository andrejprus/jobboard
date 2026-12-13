<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import { computed } from 'vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({ sections: { type: Object, required: true } });
const { text: t } = useLanguageStore();
const workplace = computed(() => props.sections.workplace ?? {});
const compensation = computed(() => props.sections.compensation ?? {});
const career = computed(() => Object.keys(props.sections.career ?? {}).filter((field) => props.sections.career[field] === true));
const label = (field) => t('company.manager.field.' + field);
const rows = computed(() => [
    ['schedule_types', workplace.value.schedule_types?.map((value) => t('enums.job_schedule_type.' + value + '.label')).join(' · ')],
    ...['standard_working_hours_per_week', 'minimum_office_days', 'maximum_remote_days', 'flexible_working_hours',
        'work_from_abroad_policy', 'home_office_policy', 'overtime_policy', 'paid_breaks_policy'].map((field) => [field, workplace.value[field]]),
    ...['salary_transparency_policy', 'salary_review_frequency', 'salary_payment_frequency'].map((field) => {
        const value = compensation.value[field];
        return [field, value && t('enums.' + field.replace('_policy', '') + '.' + value + '.label')];
    }),
    ['overtime_compensation_policy', compensation.value.overtime_compensation_policy],
].filter(([, value]) => value != null && value !== ''));
</script>

<template>
    <UiCard variant="surface" v-if="rows.length || career.length" class="ui-section-flow p-4 sm:p-5">
        <UiHeading as="h2" size="md">{{ t('company.public.workEnvironment') }}</UiHeading>
        <dl v-if="rows.length" class="grid gap-3 sm:grid-cols-2 sm:[&>:last-child:nth-child(odd)]:col-span-full">
            <div v-for="[field, value] in rows" :key="field" class="grid min-w-0 gap-1">
                <dt class="text-sm text-secondary"><UiIcon :name="fieldIcon(field)" class="me-1" decorative /> {{ label(field) }}</dt>
                <dd class="whitespace-pre-line font-semibold wrap-anywhere">{{ value }}</dd>
            </div>
        </dl>
        <ul v-if="career.length" class="grid gap-3 sm:grid-cols-2">
            <li v-for="field in career" :key="field" class="flex items-center gap-2">
                <UiIcon name="confirm" class="text-success" />{{ label(field) }}
            </li>
        </ul>
    </UiCard>
</template>
