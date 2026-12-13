<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed } from 'vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate } from '@/localization/format';
import { safeWebUrl } from '@/components/forms/safeWebUrl';

const props = defineProps({ candidate: Object });
const language = useLanguageStore();
const { text: t } = language;

const groups = {
    work: 'candidate.records.section.workHistory',
    education: 'candidate.records.section.education',
    certificate: 'candidate.records.section.certificates',
    language: 'candidate.records.section.languages',
    skill: 'candidate.records.section.skillProficiency',
};
const sections = computed(() => Object.entries(groups).map(([type, labelKey]) => ({
    type, label: t(labelKey), rows: (props.candidate?.history ?? []).filter((entry) => entry.type === type),
})).filter(({ rows }) => rows.length));

function title(entry) {
    if (entry.type === 'skill') return props.candidate.skills.find((skill) => skill.id === entry.skill_id)?.name ?? t('candidate.records.fields.professionalSkill');
    return entry.position || entry.institution || entry.name || entry.language;
}

function workOccupation(entry) {
    const labels = entry.catalog_labels ?? {};
    return [labels.category_key, labels.subcategory_code, labels.profession_code, labels.specialization_id].filter(Boolean).join(' · ');
}

function period(entry) {
    const date = (value) => formatDate(value, { dateStyle: 'medium' }, language.current);
    return [date(entry.starts_at), entry.current || entry.ongoing ? t('candidate.experience.present') : date(entry.ends_at)]
        .filter(Boolean).join(' – ');
}
</script>

<template>
    <UiCard variant="surface" v-for="section in sections" :key="section.type" class="ui-section-flow p-5">
      <UiHeading as="h2" class="font-semibold text-strong">{{ section.label }}</UiHeading>
      <ol class="space-y-4 border-l border-subtle pl-4">
        <li v-for="entry in section.rows" :key="entry.id" class="wrap-anywhere text-sm text-secondary">
          <UiHeading as="h3" class="font-semibold text-strong"><UiFlagLabel v-if="section.type === 'language'" :locale="entry.language_code ?? entry.language" :label="title(entry)" /><template v-else>{{ title(entry) }}</template></UiHeading>
          <p><UiFlagLabel :code="entry.country_code ?? entry.country" :label="[entry.company, entry.issuer, entry.specialty, entry.proficiency, entry.city, entry.country].filter(Boolean).join(' · ')" /></p>
          <p v-if="entry.type === 'work' && entry.catalog_labels">{{ workOccupation(entry) }}</p>
          <p v-if="entry.type === 'certificate' && entry.catalog_labels?.certification_id && entry.catalog_labels.certification_id !== title(entry)">
            {{ t('candidate.profile.catalogCertification') }} · {{ entry.catalog_labels.certification_id }}
          </p>
          <p v-if="entry.starts_at || entry.ends_at || entry.current || entry.ongoing" class="mt-1 text-muted">{{ period(entry) }}</p>
          <div v-if="entry.description_document || entry.description" class="ui-section-flow mt-2">
            <UiHeading as="h4" v-if="entry.type === 'work'" class="font-medium text-strong">{{ t('candidate.profile.description') }}</UiHeading>
            <RichTextContent :value="entry.description_document ?? entry.description" />
          </div>
          <div v-if="entry.duties_document || entry.duties" class="ui-section-flow mt-2">
            <UiHeading as="h4" class="font-medium text-strong">{{ t('candidate.profile.responsibilities') }}</UiHeading>
            <RichTextContent :value="entry.duties_document ?? entry.duties" />
          </div>
          <div v-if="entry.achievements_document || entry.achievements" class="ui-section-flow mt-2">
            <UiHeading as="h4" class="font-medium text-strong">{{ t('candidate.profile.achievements') }}</UiHeading>
            <RichTextContent :value="entry.achievements_document ?? entry.achievements" />
          </div>
          <UiLink v-if="safeWebUrl(entry.verification_url || entry.proof_url)" :href="entry.verification_url || entry.proof_url" purpose="reference" rel="noopener noreferrer" target="_blank">{{ t('candidate.ui.view-supporting-link') }}</UiLink>
        </li>
      </ol>
    </UiCard>
</template>
