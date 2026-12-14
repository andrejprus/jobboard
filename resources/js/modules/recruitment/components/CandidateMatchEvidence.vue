<script setup>
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({ matching: Object });
const language = useLanguageStore();
const { text: uiText } = language;

const criteriaLabels = {
    skills: 'common.ui.skills',
    occupation: 'candidate.search.profession',
    specialization: 'jobForm.taxonomy.specialization',
    required_certifications: 'jobForm.taxonomy.requiredCertifications',
    preferred_certifications: 'jobForm.taxonomy.preferredCertifications',
    experience: 'candidate.matching.criteria.experience',
    salary: 'candidate.matching.criteria.salary',
    work_format: 'jobs.ui.work-format',
    location: 'common.ui.location',
    education: 'candidate.records.section.education',
    language: 'candidate.settings.language',
};
</script>

<template>
    <UiDisclosure class="mx-5 mb-4 rounded-md border border-subtle px-3 py-2 text-sm text-secondary" summary-class="cursor-pointer font-semibold" :summary="uiText('candidate.ui.value1-value2-value3-measured', undefined, { value1: (matching.percent === null ? uiText('candidate.matching.insufficientEvidence') : uiText('candidate.matching.percentMeasured', undefined, { percent: matching.percent })), value2: (matching.measured_criteria), value3: (matching.configured_criteria) })">
        <dl class="mt-3 grid gap-2 sm:grid-cols-2">
            <div v-for="(evidence, key) in matching.criteria" :key="key" class="min-w-0 wrap-anywhere">
                <dt class="font-medium"><UiIcon name="filters" class="me-1" decorative /> {{ criteriaLabels[key] ? uiText(criteriaLabels[key]) : key }}</dt>
                <dd>{{ evidence.score === null ? uiText('candidate.ui.needs-review') : `${Math.round(evidence.score * 100)}%` }}</dd>
                <dd v-if="evidence.matched?.length" class="text-muted">{{ evidence.matched.join(', ') }}</dd>
                <dd v-if="key === 'skills' && Array.isArray(evidence.required) && evidence.required.length" class="text-muted">
                    {{ uiText('jobForm.ui.required-skills') }} · {{ evidence.required.join(', ') }}
                </dd>
                <dd v-if="key === 'skills' && evidence.preferred?.length" class="text-muted">
                    {{ uiText('jobForm.ui.preferred-skills') }} · {{ evidence.preferred.join(', ') }}
                </dd>
                <dd v-if="evidence.related?.length" class="text-muted">
                    {{ uiText('candidate.matching.criteria.relatedOccupation') }} · {{ evidence.related.join(', ') }}
                </dd>
            </div>
        </dl>
    </UiDisclosure>
</template>
