<script setup>
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, useId } from 'vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { safeRichTextUrl } from '@/components/forms/richTextContent';
import { button, day, link, primary } from '@/composables/candidateWorkspace';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({
    record: { type: Object, required: true },
    category: { type: String, required: true },
    skills: { type: Array, default: () => [] },
    busy: Boolean,
    confirming: Boolean,
    canMoveUp: Boolean,
    canMoveDown: Boolean,
});
const emit = defineEmits(['edit', 'remove', 'confirm', 'cancel', 'move-up', 'move-down']);
const { text: t } = useLanguageStore();
const titleId = useId();
const details = computed(() => props.record.details);
const catalog = computed(() => props.record.catalog_labels ?? {});
const isWork = computed(() => props.record.type === 'work');

const title = computed(() => {
    const entry = details.value;
    if (props.record.type === 'skill') {
        return props.record.skills?.[0]?.name
            ?? props.skills.find((skill) => skill.id === entry.skill_id)?.name ?? t('components.ui.professional-skills');
    }

    return entry.job_title ?? entry.institution_name ?? entry.institution ?? entry.name ?? catalog.value.language_code ?? entry.language ?? entry.title;
});

const portfolioLabels = {
    private: 'candidate.records.visibility.private', employers: 'candidate.records.visibility.employers', public: 'candidate.records.visibility.public',
};
const subtitle = computed(() => {
    const entry = details.value;
    if (props.record.type === 'portfolio' && portfolioLabels[entry.visibility]) return t(portfolioLabels[entry.visibility]);
    if (props.record.type === 'education') return [entry.degree ?? catalog.value.education_level_code, entry.field_of_study, entry.qualification].filter(Boolean).join(' · ');
    if (props.record.type === 'skill' && skillLevels[entry.proficiency_level]) return t(skillLevels[entry.proficiency_level]);
    return entry.company_name ?? entry.issuer ?? catalog.value.proficiency_level ?? entry.proficiency_level ?? entry.overall_level ?? entry.level;
});
const skillLevels = {
    beginner: 'candidate.records.fields.beginner', intermediate: 'candidate.records.fields.intermediate',
    advanced: 'candidate.records.fields.advanced', expert: 'candidate.records.fields.expert',
};
const languageSkills = {
    speaking_level: 'candidate.profile.speakingLevel', writing_level: 'candidate.profile.writingLevel',
    reading_level: 'candidate.profile.readingLevel', listening_level: 'candidate.profile.listeningLevel',
};
const location = computed(() => [details.value.city, catalog.value.country_code ?? details.value.country].filter(Boolean).join(', '));
const narrativeFields = {
    work: ['description', 'responsibilities', 'achievements'],
    education: ['description'],
    portfolio: ['description'],
};
const narrativeLabels = {
    description: 'candidate.profile.description',
    responsibilities: 'candidate.profile.responsibilities',
    achievements: 'candidate.profile.achievements',
};
const narrative = (key) => details.value[`${key}_document`] ?? details.value[key];
const textSections = computed(() => (narrativeFields[props.record.type] ?? []).filter((key) => narrative(key)));
const urlLabels = {
    project_url: 'candidate.ui.project-website', repository_url: 'candidate.ui.repository',
    credential_url: 'candidate.records.verifyCredential', proof_url: 'candidate.records.supportingEvidence',
};
</script>

<template>
    <div class="min-w-0 space-y-3 rounded-lg border border-subtle bg-canvas p-4">
        <div class="flex flex-wrap justify-between gap-3">
            <div class="min-w-0 space-y-1 wrap-anywhere">
                <h3 :id="titleId" class="font-semibold text-strong"><UiFlagLabel v-if="record.type === 'language'" :locale="catalog.language_code ?? details.language" :label="title" /><template v-else>{{ title }}</template></h3>
                <p v-if="subtitle" class="text-sm text-secondary">{{ subtitle }}</p>
                <p v-if="(isWork || record.type === 'education') && (record.employment_type_label || location)" class="text-sm text-secondary">
                    <UiFlagLabel :code="catalog.country_code ?? details.country" :label="[record.employment_type_label, location].filter(Boolean).join(' · ')" />
                </p>
                <p v-if="details.start_date || details.end_date || details.currently_working || details.currently_studying" class="text-sm text-secondary">
                    <time v-if="details.start_date" :datetime="details.start_date">{{ day(details.start_date) }}</time>
                    <template v-if="details.currently_working || details.currently_studying">
                        {{ details.start_date ? ' – ' : '' }}{{ t('candidate.experience.present') }}
                    </template>
                    <template v-else-if="details.end_date">
                        {{ details.start_date ? ' – ' : '' }}<time :datetime="details.end_date">{{ day(details.end_date) }}</time>
                    </template>
                </p>
                <p v-if="details.issue_date" class="text-sm text-secondary">
                    {{ t('candidate.ui.issued-value1-value2', undefined, { value1: day(details.issue_date), value2: '' }) }}
                    <template v-if="details.does_not_expire"> · {{ t('candidate.records.doesNotExpire') }}</template>
                    <template v-else-if="details.expiration_date"> · {{ t('candidate.records.expires', undefined, { date: day(details.expiration_date) }) }}</template>
                </p>
                <p v-else-if="record.type === 'certificate' && details.does_not_expire" class="text-sm text-secondary">{{ t('candidate.records.doesNotExpire') }}</p>
                <p v-if="details.credential_id" class="text-sm text-secondary">{{ t('candidate.records.fields.credentialId') }} · {{ details.credential_id }}</p>
                <p v-if="details.years_of_experience != null" class="text-sm text-secondary">{{ t('candidate.ui.value1-years-of-experience', undefined, { value1: details.years_of_experience }) }}</p>
                <p v-if="details.last_used_at" class="text-sm text-secondary">{{ t('candidate.records.fields.lastUsed') }} · {{ day(details.last_used_at) }}</p>
                <p v-if="details.completed_at" class="text-sm text-secondary">{{ t('candidate.ui.completed-value1', undefined, { value1: day(details.completed_at) }) }}</p>
            </div>
            <div class="flex flex-wrap items-start gap-2">
                <button v-if="isWork" type="button" :class="button" :aria-describedby="titleId" :disabled="busy || !canMoveUp" @click="emit('move-up')">{{ t('candidate.ui.move-up') }}</button>
                <button v-if="isWork" type="button" :class="button" :aria-describedby="titleId" :disabled="busy || !canMoveDown" @click="emit('move-down')">{{ t('candidate.ui.move-down') }}</button>
                <button type="button" :class="button" :aria-describedby="titleId" :disabled="busy" @click="emit('edit')">{{ t('common.ui.edit') }}</button>
                <button type="button" :class="button" :aria-describedby="titleId" :aria-expanded="confirming" :disabled="busy" @click="emit('remove')">{{ t('common.ui.remove') }}</button>
            </div>
        </div>

        <div v-for="key in textSections" :key="key" class="wrap-anywhere text-sm text-secondary">
            <h4 v-if="isWork" class="mb-1 text-card-title text-strong">{{ t(narrativeLabels[key]) }}</h4>
            <RichTextContent :value="narrative(key)" />
        </div>
        <div v-if="(isWork || record.type === 'portfolio') && record.skills?.length">
            <h4 class="mb-1 text-card-title text-strong">{{ t('components.ui.professional-skills') }}</h4>
            <ul class="flex flex-wrap gap-2">
                <li v-for="skill in record.skills" :key="skill.id" class="wrap-anywhere rounded-md bg-info-surface px-2 py-1 text-sm text-info">{{ skill.name }}</li>
            </ul>
        </div>
        <dl v-if="record.type === 'language'" class="flex flex-wrap gap-3 text-sm text-secondary">
            <template v-for="(label, field) in languageSkills" :key="field">
                <div v-if="details[field]">
                    <dt>{{ t(label) }}</dt>
                    <dd class="font-medium">{{ catalog[field] ?? details[field] }}</dd>
                </div>
            </template>
        </dl>
        <div v-if="record.evidence?.length" class="text-sm text-secondary">
            <h4 class="mb-1 text-card-title text-strong">{{ t('candidate.records.supportingEvidence') }}</h4>
            <ul class="flex flex-wrap gap-2">
                <li v-for="item in record.evidence" :key="item.id" class="wrap-anywhere">{{ item.title }}</li>
            </ul>
        </div>
        <div v-if="isWork && details.technologies?.length">
            <h4 class="mb-1 text-card-title text-strong">{{ t('candidate.profile.technologies') }}</h4>
            <p class="wrap-anywhere text-sm text-secondary">{{ details.technologies.join(', ') }}</p>
        </div>
        <div v-if="record.assets?.length" class="space-y-2">
            <template v-for="asset in record.assets" :key="asset.id">
                <img v-if="asset.kind === 'image'" :src="asset.url" :alt="details.title" class="max-h-48 max-w-full rounded-lg object-contain">
                <a v-else :href="asset.url" :class="link" class="block break-words text-sm">{{ asset.name }}</a>
            </template>
        </div>
        <div class="flex flex-wrap gap-3 text-sm">
            <a v-if="record.document_url" :href="record.document_url" :class="link">{{ t('candidate.ui.download-certificate') }}</a>
            <a v-for="key in Object.keys(urlLabels).filter((key) => safeRichTextUrl(details[key]))" :key="key" :href="details[key]" :class="link" rel="noopener noreferrer" target="_blank">
                {{ t(urlLabels[key]) }}
            </a>
        </div>
        <div v-if="confirming" class="flex flex-wrap items-center gap-2 text-sm text-secondary">
            {{ t('candidate.ui.remove-this-value1', undefined, { value1: category }) }}
            <button type="button" :class="primary" :disabled="busy" @click="emit('confirm')">{{ t('common.ui.confirm-removal') }}</button>
            <button type="button" :class="button" @click="emit('cancel')">{{ t('editor.cancel') }}</button>
        </div>
    </div>
</template>
