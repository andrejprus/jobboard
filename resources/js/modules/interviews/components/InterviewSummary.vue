<script setup>
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { InterviewType } from '@/generated/enums';
import UiBadge from '@/components/data-display/UiBadge.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate } from '@/composables/employerWorkspace';
import { browserZone } from '../clock';
import { interviewStatusKey, interviewTypeKey } from '../labels';

defineProps({ row: Object });
const language = useLanguageStore();
const { text: t } = language;
const viewerZone = browserZone();
</script>

<template>
    <div class="flex flex-wrap items-start justify-between gap-2">
      <div class="min-w-0 space-y-1">
        <UiHeading as="h3" class="font-semibold">{{ row.title ?? row.job?.title }}</UiHeading>
        <p v-if="row.job?.title && row.job.title !== row.title" class="text-secondary">{{ row.job.title }}</p>
        <p v-if="row.candidate?.name" class="ui-row text-secondary">
          <UiAvatar :name="row.candidate.name" :src="row.candidate.avatar_url" :size="32" decorative />
          <span class="min-w-0 wrap-anywhere">{{ row.candidate.name }}</span>
        </p>
      </div>
      <UiBadge variant="info">{{ t(interviewStatusKey(row.status)) }}</UiBadge>
    </div>
    <p class="text-secondary">
      <time :datetime="row.starts_at">{{ formatDate(row.starts_at) }}</time> – <time :datetime="row.ends_at">{{ formatDate(row.ends_at) }}</time>
    </p>
    <p v-if="row.timezone" class="text-secondary wrap-anywhere">
      {{ t('interviews.form.timezone') }} · {{ row.timezone }}
      <span v-if="row.timezone !== viewerZone"> · {{ t('interviews.calendar.displayZone', undefined, { zone: viewerZone }) }}</span>
    </p>
    <p v-if="row.proposed_at" class="font-medium text-info">{{ t('interviews.proposedTime') }} <time :datetime="row.proposed_at">{{ formatDate(row.proposed_at) }}</time></p>
    <p class="text-secondary">
      {{ t(interviewTypeKey(row.interview_type, row.format)) }}
      <span v-if="row.interview_type === InterviewType.Onsite && row.location"> · {{ row.location }}</span>
      <template v-if="row.meeting_url && /^https?:\/\//i.test(row.meeting_url)">
        <span> · </span><UiLink :href="row.meeting_url" purpose="text" target="_blank" rel="noopener noreferrer">{{ t('interviews.ui.open-meeting-link') }}</UiLink>
      </template>
    </p>
    <div v-if="row.interviewers.length" class="ui-cluster text-secondary">
      <span aria-hidden="true">{{ t('interviews.form.interviewers') }}</span>
      <ul class="flex min-w-0 flex-wrap gap-2" role="list" :aria-label="t('interviews.form.interviewers')">
        <li v-for="person in row.interviewers" :key="person.id" class="ui-row min-w-0 gap-1">
          <UiAvatar :name="person.name" :src="person.avatar_url" :size="24" decorative />
          <span class="min-w-0 wrap-anywhere">{{ person.name }}</span>
        </li>
      </ul>
    </div>
    <p v-if="row.description" class="whitespace-pre-line text-secondary">{{ row.description }}</p>
    <RichTextContent v-if="row.instructions" :value="row.instructions_document ?? row.instructions" class="text-secondary" />
</template>
