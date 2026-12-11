<script setup lang="ts">
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import type { EmployerApplicationDetail } from '@/types/openapi.generated';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { panel } from '@/composables/employerWorkspace';
import { interviewFormatKey, interviewStatusKey } from '@/modules/interviews/labels';
import { formatScreeningAnswer } from '../schemas/screening';

const props = defineProps<{ application: EmployerApplicationDetail; resumeUrl: string; calendar: RouteLocationRaw }>();
const language = useLanguageStore();
const { text: t } = language;
const profile = computed(() => props.application.professional_profile);
const date = (value: string | null | undefined) => formatDate(value, { dateStyle: 'medium' }, language.current);
const eventDate = (value: string) => formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
const answers = computed(() => Array.isArray(props.application.answers)
    ? props.application.answers.flatMap((entry, index) => (
        typeof entry === 'object' && entry && 'question' in entry && typeof entry.question === 'string'
            ? [{ index, question: entry.question, value: 'answer' in entry ? entry.answer : null }]
            : []))
    : []);
</script>

<template>
  <div class="space-y-4">
    <section :class="panel" class="ui-section-flow wrap-anywhere">
      <h3 class="font-semibold text-strong">{{ t('common.ui.application') }}</h3>
      <p class="text-sm text-secondary">{{ t('employer.ui.received-value1', undefined, { value1: date(application.created_at) }) }}</p>
      <a v-if="application.has_resume" :href="resumeUrl" class="ui-button workspace-button workspace-button-secondary justify-self-start">
        <UiIcon name="download" size="button" />{{ t('employer.ui.download-submitted-cv') }}
      </a>
      <section v-if="application.cover_letter_document || application.cover_letter" class="ui-section-flow">
        <h4 class="font-medium text-strong">{{ t('employer.ui.cover-letter') }}</h4>
        <RichTextContent :value="application.cover_letter_document ?? application.cover_letter ?? undefined" class="text-sm text-strong" />
      </section>
      <section v-if="answers.length" class="ui-section-flow">
        <h4 class="font-medium text-strong">{{ t('common.ui.screening-questions') }}</h4>
        <dl class="space-y-3 text-sm">
          <div v-for="answer in answers" :key="answer.index">
            <dt class="font-semibold">{{ answer.question }}</dt>
            <dd class="whitespace-pre-line text-secondary">{{ formatScreeningAnswer(answer.value, t) }}</dd>
          </div>
        </dl>
      </section>
    </section>

    <section v-if="profile && (profile.work_history.length || profile.skills.length)" :class="panel" class="ui-section-flow wrap-anywhere">
      <h3 class="font-semibold text-strong">{{ t('employer.ui.professional-profile') }}</h3>
      <template v-if="profile.work_history.length">
        <h4 class="font-medium text-strong">{{ t('candidate.records.section.workHistory') }}</h4>
        <ol class="divide-y divide-subtle">
          <li v-for="entry in profile.work_history" :key="entry.id" class="py-2 text-sm">
            <p class="font-medium text-strong">{{ entry.position }}</p>
            <p v-if="entry.company" class="text-secondary">{{ entry.company }}</p>
            <p v-if="entry.starts_at || entry.ends_at || entry.current" class="text-secondary">
              {{ [date(entry.starts_at), entry.current ? t('candidate.experience.present') : date(entry.ends_at)].filter(Boolean).join(' – ') }}
            </p>
          </li>
        </ol>
      </template>
      <template v-if="profile.skills.length">
        <h4 class="font-medium text-strong">{{ t('common.ui.skills') }}</h4>
        <ul class="flex flex-wrap gap-2">
          <li v-for="skill in profile.skills" :key="skill.id"><UiBadge class="wrap-anywhere">{{ skill.name }}</UiBadge></li>
        </ul>
      </template>
    </section>

    <section :class="panel" class="ui-section-flow wrap-anywhere">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="font-semibold text-strong">{{ t('candidate.dashboard.upcomingInterviews') }}</h3>
        <UiButton :to="calendar" variant="ghost" size="sm">{{ t('navigation.employer.calendar') }}</UiButton>
      </div>
      <ul v-if="application.interviews.length" class="divide-y divide-subtle">
        <li v-for="interview in application.interviews" :key="interview.id" class="flex flex-wrap items-start justify-between gap-2 py-2 text-sm">
          <time :datetime="interview.starts_at" class="font-medium">{{ eventDate(interview.starts_at) }}</time>
          <span class="text-secondary">{{ t(interviewFormatKey(interview.format)) }}</span>
          <UiBadge>{{ t(interviewStatusKey(interview.status)) }}</UiBadge>
        </li>
      </ul>
      <p v-else class="text-sm text-secondary">{{ t('employer.pipeline.noScheduledInterviews') }}</p>
    </section>
  </div>
</template>
