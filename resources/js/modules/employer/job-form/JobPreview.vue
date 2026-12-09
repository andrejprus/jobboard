<script setup>
import { computed, ref, watch } from 'vue';
import { UiBadge, UiCard, UiHeading } from '@/components/ui';
import RichTextContent from '@/components/ui/RichTextContent.vue';
import { fetchGeography, geographyDetail } from '@/modules/geography/api';
import { useGeographyLabels } from '@/modules/geography/labels';
import { documentText, enumRows, taskLists } from './jobFormFields';

const props = defineProps({ form: Object, options: Object, skills: Array });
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
    if (!value.visible || (value.min == null && value.max == null)) return '';
    const range = value.min != null && value.max != null ? `${value.min}–${value.max}` : value.min != null ? `From ${value.min}` : `Up to ${value.max}`;
    return [range, value.currency, value.period].filter(Boolean).join(' ');
});
const selectedSkills = computed(() => new Set([...props.form.required_skill_ids, ...props.form.preferred_skill_ids]));
</script>

<template>
  <UiCard variant="muted" padding="lg" as="article">
    <div class="grid gap-4">
      <header class="grid gap-1">
        <UiHeading as="h2" size="lg">{{ form.title || 'Untitled vacancy' }}</UiHeading>
        <p class="text-sm text-secondary">{{ options.company.name }}</p>
        <div class="flex flex-wrap gap-2">
          <UiBadge v-if="form.work_format">{{ enumRows([form.work_format])[0].label }}</UiBadge>
          <UiBadge v-if="location">{{ location }}</UiBadge>
          <UiBadge v-if="salary" variant="success">{{ salary }}</UiBadge>
        </div>
      </header>
      <p v-if="form.summary" class="text-secondary">{{ form.summary }}</p>
      <RichTextContent v-if="documentText(form.description)" :value="form.description" />
      <section v-for="(label, name) in taskLists" :key="name">
        <template v-if="form[name].length">
          <UiHeading as="h3" size="sm">{{ label }}</UiHeading>
          <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-secondary"><li v-for="(item, index) in form[name]" :key="index">{{ item }}</li></ul>
        </template>
      </section>
      <div v-if="selectedSkills.size" class="flex flex-wrap gap-2">
        <UiBadge v-for="skill in skills.filter((item) => selectedSkills.has(item.id))" :key="skill.id">{{ skill.name }}</UiBadge>
      </div>
      <RichTextContent v-if="form.hiring_process_document || form.hiring_process"
        :value="form.hiring_process_document ?? form.hiring_process" class="text-sm text-secondary" />
      <section v-if="form.application.method === 'internal'" class="grid gap-2">
        <UiHeading as="h3" size="sm">Application</UiHeading>
        <p class="text-sm text-secondary">{{ form.application.resume_required ? 'Résumé required' : 'Résumé optional' }} · {{ form.application.cover_letter_required ? 'Cover letter required' : 'Cover letter optional' }}</p>
        <ol v-if="form.screening_questions.length" class="list-decimal space-y-1 pl-5 text-sm">
          <li v-for="(question, index) in form.screening_questions" :key="question.id ?? index">{{ question.label }}<span v-if="question.required"> (required)</span></li>
        </ol>
      </section>
      <p v-else-if="form.application.external_url" class="break-all text-sm text-secondary">Apply on {{ form.application.external_url }}</p>
      <p v-if="form.contact.visibility === 'public' && (form.contact.name || form.contact.email || form.contact.phone)" class="text-sm text-secondary">
        {{ [form.contact.name, form.contact.email, form.contact.phone].filter(Boolean).join(' · ') }}
      </p>
    </div>
  </UiCard>
</template>
