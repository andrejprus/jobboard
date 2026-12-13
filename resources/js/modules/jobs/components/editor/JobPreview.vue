<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { ApplicationMethod, JobContactVisibility } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { useReferenceName } from '@/components/forms/referenceNames';
import { computed, ref, watch } from 'vue';
import { UiButton, UiCard, UiHeading } from '@/components/ui';
import { fetchGeography, geographyDetail } from '@/modules/geography/api';
import { useGeographyLabels } from '@/modules/geography/labels';
import { formatDate } from '@/localization/format';
import JobDetailContent from '@/components/jobs/JobDetailContent.vue';
import JobHeader from '@/components/jobs/JobHeader.vue';
import JobSalary from '@/components/jobs/JobSalary.vue';
import { jobWorkLabels } from '../../utils/jobPresentation';

const props = defineProps({ form: Object, options: Object, skills: Array });
const { text: uiText } = useLanguageStore();
const { locale } = useGeographyLabels();
const countryName = useReferenceName('region', locale);
const previewSizes = [
    { value: 'desktop', key: 'jobs.editor.preview.desktop' },
    { value: 'tablet', key: 'jobs.editor.preview.tablet' },
    { value: 'phone', key: 'jobs.editor.preview.phone' },
];
const previewSize = ref(previewSizes[0].value);
const cityName = ref('');
watch(() => [props.form.location.city_id, locale.value], async ([id, language], _, onCleanup) => {
    cityName.value = '';
    if (!id) return;
    const controller = new AbortController();
    const { signal } = controller;
    onCleanup(() => controller.abort());
    try {
        const { data } = await fetchGeography(geographyDetail('cities', id), { signal, params: { locale: language } });
        if (!signal.aborted) cityName.value = data.label ?? data.name;
    } catch {
        // The saved display name stays available while a settlement is unavailable.
    }
}, { immediate: true });

const location = computed(() => {
    const place = props.form.location;
    const refs = props.options.references;
    return [
        cityName.value || place.city_name,
        refs.countries.find((item) => item.code?.toUpperCase() === place.country?.toUpperCase())?.name
            ?? (place.country ? countryName(place.country) : undefined),
    ].filter(Boolean).join(', ');
});
const selectedSkills = computed(() => new Set([...props.form.required_skill_ids, ...props.form.preferred_skill_ids]));
const labels = computed(() => jobWorkLabels(
    props.options.references.employment_types?.find((entry) => entry.id === props.form.job_type_id)?.name,
    props.form.work_format,
    uiText,
));
const preview = computed(() => ({
    form: {
        ...props.form,
        location: { ...props.form.location, city_name: cityName.value || props.form.location.city_name },
        contact: props.form.contact.visibility === JobContactVisibility.Public ? props.form.contact : null,
    },
    skills: props.skills.filter((skill) => selectedSkills.value.has(skill.id)),
}));
const expiry = computed(() => formatDate(props.form.expires_on, { dateStyle: 'medium' }, locale.value));
</script>

<template>
  <div class="space-y-4">
    <div role="group" :aria-label="uiText('jobs.editor.preview.width')" class="flex flex-wrap gap-2">
      <UiButton icon="document" v-for="size in previewSizes" :key="size.value"
          :variant="size.value === previewSize ? 'primary' : 'secondary'"
          :aria-pressed="size.value === previewSize" aria-controls="job-editor-preview"
          @click="previewSize = size.value">{{ uiText(size.key) }}</UiButton>
    </div>
    <UiCard id="job-editor-preview" variant="muted" padding="md" as="article" class="job-editor-preview"
        :data-preview-size="previewSize">
    <div class="grid gap-4">
      <JobHeader :title="form.title || uiText('jobForm.draft.untitled')" :company="options.company" :place="location"
        :country="form.location.country" :labels="labels" preview>
        <JobSalary :source="form.salary" compact />
      </JobHeader>
      <JobDetailContent :job="preview" :references="options.references" />
      <dl v-if="expiry" class="ui-description-list">
        <UiDescriptionItem icon="calendar" :label="uiText('jobForm.fields.expiresOn')">
            <time :datetime="form.expires_on">{{ expiry }}</time>
        </UiDescriptionItem>
      </dl>
      <section v-if="form.application.method === ApplicationMethod.Internal" class="grid gap-2">
        <UiHeading as="h3" size="sm">{{ uiText('common.ui.application') }}</UiHeading>
        <p class="text-sm text-secondary">{{ form.application.resume_required ? uiText('jobForm.ui.r-sum-required') : uiText('jobForm.ui.r-sum-optional') }} · {{ form.application.cover_letter_required ? uiText('jobForm.ui.cover-letter-required') : uiText('jobForm.ui.cover-letter-optional') }}</p>
        <ol v-if="form.screening_questions.length" class="list-decimal space-y-1 pl-5 text-sm">
          <li v-for="(question, index) in form.screening_questions" :key="question.id ?? index">{{ question.label }}<span v-if="question.required"> {{ uiText('jobForm.ui.required') }}</span></li>
        </ol>
      </section>
      <p v-else-if="form.application.external_url" class="break-all text-sm text-secondary">{{ uiText('jobForm.ui.apply-on-value1', undefined, { value1: (form.application.external_url) }) }}</p>
    </div>
    </UiCard>
  </div>
</template>
