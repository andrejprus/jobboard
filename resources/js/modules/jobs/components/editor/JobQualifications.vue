<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, shallowRef, watch } from 'vue';
import { FormCheckbox, FormNumberInput, FormSelect, FormSkillsSelect } from '@/components/forms';
import { UiButton, UiHeading } from '@/components/ui';
import JobField from '@/components/jobs/JobField.vue';
import FormTextList from '@/components/forms/FormTextList.vue';
import { optionRows } from '../../schemas/jobFormFields';
import { loadOccupationRecommendations, loadReferencePage } from '@/api/references';
import JobCertificationSelect from './JobCertificationSelect.vue';

const props = defineProps({ form: Object, options: Object, errors: Object, selectedSkills: Array, reviewSkills: Boolean });
const emit = defineEmits(['update:selectedSkills']);
const language = useLanguageStore();
const { text: uiText } = language;
const label = (id) => props.selectedSkills.find((item) => item.id === id) ?? { id, name: uiText('common.reference.unavailable') };
const requiredSkills = group('required_skill_ids');
const preferredSkills = group('preferred_skill_ids');
const languageLevels = computed(() => props.options.references.language_levels.map((row) => ({
    value: row.code === 'native' ? 'native' : row.code.toUpperCase(), label: row.name,
})));
const remaining = computed(() => 50 - props.form.required_skill_ids.length - props.form.preferred_skill_ids.length);
const recommended = shallowRef(null);
const savedCertifications = shallowRef([]);

watch([() => props.form.profession_id, () => props.form.specialization_id, () => language.current], async ([profession, specialization, locale], _, onCleanup) => {
    recommended.value = null;
    if (!profession) return;
    const request = new AbortController();
    onCleanup(() => request.abort());
    try {
        const { data } = await loadOccupationRecommendations(profession, { signal: request.signal, params: { locale, specialization_id: specialization } });
        if (!request.signal.aborted) recommended.value = data.data;
    } catch {
        if (!request.signal.aborted) recommended.value = false;
    }
}, { immediate: true });

watch([() => props.form.required_certification_ids, () => props.form.preferred_certification_ids, () => language.current],
    async ([required, preferred, locale], _, onCleanup) => {
        const request = new AbortController();
        onCleanup(() => request.abort());
        if (!required.length && !preferred.length) {
            savedCertifications.value = [];
            return;
        }
        try {
            const groups = await Promise.all([required, preferred].filter((ids) => ids.length)
                .map((ids) => loadReferencePage('certifications', { signal: request.signal, params: { ids, locale, per_page: ids.length } })));
            if (!request.signal.aborted) savedCertifications.value = groups.flatMap(({ data }) => data.data);
        } catch { /* The selected IDs stay in the draft during a lookup failure. */ }
    }, { immediate: true });

const suggestedSkills = computed(() => {
    const chosen = new Set([...props.form.required_skill_ids, ...props.form.preferred_skill_ids]);
    return [
        { title: uiText('jobs.discovery.essentialSkills'), items: recommended.value?.essential_skills ?? [] },
        { title: uiText('jobs.discovery.optionalSkills'), items: recommended.value?.optional_skills ?? [] },
    ].map(({ title, items }) => ({ title, items: items.filter(({ id }) => !chosen.has(id)) }))
        .filter(({ items }) => items.length);
});

function chooseCertificate(field, other, values) {
    props.form[field] = values;
    props.form[other] = props.form[other].filter((id) => !values.includes(id));
}

function group(field) {
    return computed({
        get: () => props.form[field].map(label),
        set: (skills) => {
            const union = new Map([...props.selectedSkills, ...skills].map((skill) => [skill.id, skill]));
            const otherField = field === 'required_skill_ids' ? 'preferred_skill_ids' : 'required_skill_ids';
            const ids = skills.map((skill) => skill.id);
            props.form[field] = ids;
            props.form[otherField] = props.form[otherField].filter((id) => !ids.includes(id));
            emit('update:selectedSkills', [...union.values()]);
        },
    });
}

</script>

<template>
  <section class="grid gap-4">
    <UiHeading as="h2" size="md">{{ uiText('jobForm.ui.qualifications') }}</UiHeading>
    <p v-if="reviewSkills" class="text-sm text-secondary" role="status">{{ uiText('jobForm.taxonomy.reviewSkills') }}</p>
    <p v-if="recommended?.qualification_review" class="rounded-md border border-subtle p-3 text-sm text-secondary" role="status">
      {{ uiText('jobForm.taxonomy.qualificationReview') }}
      <UiLink purpose="reference" class="underline underline-offset-2"
        href="https://single-market-economy.ec.europa.eu/single-market/services/free-movement-professionals/database-regulated-professions_en">
        {{ uiText('jobForm.taxonomy.regulatedProfessionsDirectory') }}
      </UiLink>
    </p>
    <JobField v-model="form.required_skill_ids" name="required_skill_ids" :label="uiText('jobForm.ui.required-skills')" :errors="errors">
      <FormSkillsSelect v-model="requiredSkills" :max-skills="50 - form.preferred_skill_ids.length" />
    </JobField>
    <JobField v-model="form.preferred_skill_ids" name="preferred_skill_ids" :label="uiText('jobForm.ui.preferred-skills')"
      :description="uiText('jobForm.skills.remaining', undefined, { count: Math.max(0, remaining) })" :errors="errors">
      <FormSkillsSelect v-model="preferredSkills" :max-skills="50 - form.required_skill_ids.length" />
    </JobField>
    <details v-if="suggestedSkills.length" class="rounded-md border border-subtle p-3">
      <summary class="cursor-pointer text-sm font-medium">
          <UiIcon name="skills" class="me-1" decorative /> {{ uiText('jobForm.taxonomy.suggestedSkills') }}
      </summary>
      <section v-for="{ title, items } in suggestedSkills" :key="title" class="mt-3 space-y-2">
          <UiHeading as="h3" size="sm">{{ title }}</UiHeading>
          <ul class="divide-y divide-subtle" role="list">
              <li v-for="skill in items" :key="skill.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                  <span class="min-w-0 flex-1 wrap-anywhere">{{ skill.name }}</span>
                  <div class="flex min-w-0 flex-wrap gap-1" role="group" :aria-label="skill.name">
                      <UiButton size="sm" variant="outline" icon="add" :disabled="remaining <= 0"
                          @click="requiredSkills = [...requiredSkills, skill]">{{ uiText('jobForm.ui.required-skills') }}</UiButton>
                      <UiButton size="sm" variant="outline" icon="add" :disabled="remaining <= 0"
                          @click="preferredSkills = [...preferredSkills, skill]">{{ uiText('jobForm.ui.preferred-skills') }}</UiButton>
                  </div>
              </li>
          </ul>
      </section>
    </details>
    <p v-else-if="recommended === false" role="status" class="text-sm text-muted">{{ uiText('common.reference.unavailable') }}</p>
    <JobField v-if="options.references.education_levels.length || form.education_level" v-model="form.education_level" name="education_level"
      :label="uiText('jobForm.ui.education-level')" :errors="errors" :control="FormSelect" :options="optionRows(options.references.education_levels, 'code')" />
    <UiRegion layout="columns">
      <JobField v-model="form.experience_min" name="experience_min" :label="uiText('jobForm.ui.minimum-experience-in-years')" :errors="errors" :control="FormNumberInput" :min="0" :max="60" :step="1" />
      <JobField v-model="form.experience_max" name="experience_max" :label="uiText('jobForm.ui.maximum-experience-in-years')" :errors="errors" :control="FormNumberInput" :min="0" :max="60" :step="1" />
    </UiRegion>
    <JobField name="certificates" :label="uiText('jobForm.ui.certificates')" :description="uiText('jobForm.qualifications.certificatesHint')" :errors="errors"><FormTextList v-model="form.certificates" /></JobField>
    <UiRegion layout="columns">
      <JobField name="required_certification_ids" :label="uiText('jobForm.taxonomy.requiredCertifications')" :errors="errors">
        <JobCertificationSelect :model-value="form.required_certification_ids" :suggestions="recommended?.certifications ?? []" :selected="savedCertifications"
          @update:model-value="chooseCertificate('required_certification_ids', 'preferred_certification_ids', $event)" />
      </JobField>
      <JobField name="preferred_certification_ids" :label="uiText('jobForm.taxonomy.preferredCertifications')" :errors="errors">
        <JobCertificationSelect :model-value="form.preferred_certification_ids" :suggestions="recommended?.certifications ?? []" :selected="savedCertifications"
          @update:model-value="chooseCertificate('preferred_certification_ids', 'required_certification_ids', $event)" />
      </JobField>
    </UiRegion>

    <fieldset class="grid gap-3">
      <legend class="mb-2 font-semibold"><UiIcon name="languages" class="me-1" decorative /> {{ uiText('jobForm.ui.language-proficiency') }}</legend>
      <div v-for="(entry, index) in form.languages" :key="index" class="grid items-end gap-3 rounded-md border border-subtle p-3 sm:grid-cols-2">
        <JobField v-model="entry.language" :name="`languages.${index}.language`" :label="uiText('jobForm.languages.label', undefined, { number: index + 1 })"
          :errors="errors" :control="FormSelect" flag-kind="language" :options="optionRows(options.references.languages, 'code')" />
        <JobField v-model="entry.level" :name="`languages.${index}.level`" :label="uiText('jobForm.ui.cefr-proficiency')"
          :errors="errors" :control="FormSelect" :options="languageLevels" />
        <FormCheckbox icon="languages" v-model="entry.required" :label="uiText('jobForm.ui.required-language')" />
        <UiButton icon="remove" variant="ghost" size="sm" @click="form.languages.splice(index, 1)">{{ uiText('jobForm.ui.remove-language') }}</UiButton>
      </div>
      <UiButton icon="add" class="justify-self-start" variant="secondary" :disabled="form.languages.length >= 20"
        @click="form.languages.push({ language: null, level: null, required: true })">{{ uiText('common.ui.add-language') }}</UiButton>
    </fieldset>
  </section>
</template>
