<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed } from 'vue';
import { FormCheckbox, FormNumberInput, FormSelect, FormSkillsSelect } from '@/components/forms';
import { UiButton, UiHeading } from '@/components/ui';
import JobField from '@/components/jobs/JobField.vue';
import FormTextList from '@/components/forms/FormTextList.vue';
import { optionRows } from '../../schemas/jobFormFields';

const props = defineProps({ form: Object, options: Object, errors: Object, selectedSkills: Array });
const emit = defineEmits(['update:selectedSkills']);
const label = (id) => props.selectedSkills.find((item) => item.id === id) ?? { id, name: String(id) };
const requiredSkills = group('required_skill_ids');
const preferredSkills = group('preferred_skill_ids');
const languageLevels = computed(() => props.options.references.language_levels.map((row) => ({
    value: row.code === 'native' ? 'native' : row.code.toUpperCase(), label: row.name,
})));
const remaining = computed(() => 50 - props.form.required_skill_ids.length - props.form.preferred_skill_ids.length);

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

const { text: uiText } = useLanguageStore();
</script>

<template>
  <section class="grid gap-4">
    <UiHeading as="h2" size="md">{{ uiText('jobForm.ui.qualifications') }}</UiHeading>
    <JobField v-model="form.required_skill_ids" name="required_skill_ids" :label="uiText('jobForm.ui.required-skills')" :errors="errors">
      <FormSkillsSelect v-model="requiredSkills" :max-skills="50 - form.preferred_skill_ids.length" />
    </JobField>
    <JobField v-model="form.preferred_skill_ids" name="preferred_skill_ids" :label="uiText('jobForm.ui.preferred-skills')"
      :description="uiText('jobForm.skills.remaining', undefined, { count: Math.max(0, remaining) })" :errors="errors">
      <FormSkillsSelect v-model="preferredSkills" :max-skills="50 - form.required_skill_ids.length" />
    </JobField>
    <JobField v-if="options.references.education_levels.length || form.education_level" v-model="form.education_level" name="education_level"
      :label="uiText('jobForm.ui.education-level')" :errors="errors" :control="FormSelect" :options="optionRows(options.references.education_levels, 'code')" />
    <div class="grid gap-4 sm:grid-cols-2">
      <JobField v-model="form.experience_min" name="experience_min" :label="uiText('jobForm.ui.minimum-experience-in-years')" :errors="errors" :control="FormNumberInput" :min="0" :max="60" :step="1" />
      <JobField v-model="form.experience_max" name="experience_max" :label="uiText('jobForm.ui.maximum-experience-in-years')" :errors="errors" :control="FormNumberInput" :min="0" :max="60" :step="1" />
    </div>
    <JobField name="certificates" :label="uiText('jobForm.ui.certificates')" :description="uiText('jobForm.qualifications.certificatesHint')" :errors="errors"><FormTextList v-model="form.certificates" /></JobField>

    <fieldset class="grid gap-3">
      <legend class="mb-2 font-semibold">{{ uiText('jobForm.ui.language-proficiency') }}</legend>
      <div v-for="(entry, index) in form.languages" :key="index" class="grid items-end gap-3 rounded-md border border-subtle p-3 sm:grid-cols-2">
        <JobField v-model="entry.language" :name="`languages.${index}.language`" :label="uiText('jobForm.languages.label', undefined, { number: index + 1 })"
          :errors="errors" :control="FormSelect" :options="optionRows(options.references.languages, 'code')" />
        <JobField v-model="entry.level" :name="`languages.${index}.level`" :label="uiText('jobForm.ui.cefr-proficiency')"
          :errors="errors" :control="FormSelect" :options="languageLevels" />
        <FormCheckbox v-model="entry.required" :label="uiText('jobForm.ui.required-language')" />
        <UiButton variant="ghost" size="sm" @click="form.languages.splice(index, 1)">{{ uiText('jobForm.ui.remove-language') }}</UiButton>
      </div>
      <UiButton class="justify-self-start" variant="secondary" :disabled="form.languages.length >= 20"
        @click="form.languages.push({ language: null, level: null, required: true })">{{ uiText('common.ui.add-language') }}</UiButton>
    </fieldset>
  </section>
</template>
