<script setup>
import { ApplicationMethod, JobContactVisibility } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { computed, ref, watch } from 'vue';
import { UiBadge, UiCard, UiHeading } from '@/components/ui';
import { fetchGeography, geographyDetail } from '@/modules/geography/api';
import { useGeographyLabels } from '@/modules/geography/labels';
import { formatDate } from '@/localization/format';
import JobDetailContent from '@/components/jobs/JobDetailContent.vue';
import { formatJobSalary } from '../../utils/jobPresentation';

const props = defineProps({ form: Object, options: Object, skills: Array });
const { text: uiText } = useLanguageStore();
const { locale } = useGeographyLabels();
const cityName = ref('');
watch(() => [props.form.location.city_id, locale.value], async ([id, language], _, onCleanup) => {
    cityName.value = '';
    if (!id) return;
    const controller = new AbortController();
    const { signal } = controller;
    onCleanup(() => controller.abort());
    try {
        const { data } = await fetchGeography('public', geographyDetail('cities', id), { signal, params: { locale: language } });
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
        refs.countries.find((item) => item.code?.toUpperCase() === place.country?.toUpperCase())?.name ?? place.country,
    ].filter(Boolean).join(', ');
});
const salary = computed(() => {
    const value = props.form.salary;
    if (!value.visible) return '';
    return [formatJobSalary(value, '', null, locale.value, uiText), value.negotiable ? uiText('jobForm.ui.negotiable-salary') : '']
        .filter(Boolean).join(' · ');
});
const selectedSkills = computed(() => new Set([...props.form.required_skill_ids, ...props.form.preferred_skill_ids]));
const catalogLabel = (kind, code) => props.options.references[kind]?.find((entry) => entry.code === code)?.name ?? code;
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
  <UiCard variant="muted" padding="lg" as="article">
    <div class="grid gap-4">
      <header class="grid gap-1">
        <UiHeading as="h2" size="lg">{{ form.title || uiText('jobForm.draft.untitled') }}</UiHeading>
        <p class="text-sm text-secondary">{{ options.company.name }}</p>
        <div class="flex flex-wrap gap-2">
          <UiBadge v-if="form.work_format">{{ catalogLabel('work_formats', form.work_format) }}</UiBadge>
          <UiBadge v-if="location">{{ location }}</UiBadge>
          <UiBadge v-if="salary" variant="success">{{ salary }}</UiBadge>
        </div>
      </header>
      <JobDetailContent :job="preview" :salary="salary" :references="options.references" />
      <dl v-if="expiry" class="job-detail-facts">
        <div><dt>{{ uiText('jobForm.fields.expiresOn') }}</dt><dd><time :datetime="form.expires_on">{{ expiry }}</time></dd></div>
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
</template>
