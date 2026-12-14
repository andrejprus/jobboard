<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { InterviewFormat } from '@/generated/enums';
import { interviewStatusKey, interviewTypeKey } from '@/modules/interviews/labels';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import { link, moment } from '../../../composables/candidateWorkspace';
import { browserZone } from '../clock';

defineProps({ entry: Object });
const language = useLanguageStore();
const { text: uiText } = language;
const viewerZone = browserZone();

const video = (entry) => entry.format === InterviewFormat.Remote && /^https?:\/\//i.test(entry.location || '');
</script>

<template>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 space-y-1">
            <UiHeading as="h2" class="font-semibold text-strong">{{ entry.title ?? entry.job?.title }}</UiHeading>
            <p v-if="entry.company?.name" class="text-sm text-secondary">{{ entry.company.name }}</p>
            <p v-if="entry.job?.title && entry.job.title !== entry.title" class="text-sm text-secondary">{{ entry.job.title }}</p>
        </div>
        <span class="rounded-sm bg-info-surface px-3 py-1 text-sm font-medium text-info">{{ uiText(interviewStatusKey(entry.status)) }}</span>
    </div>
    <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
        <UiDescriptionItem icon="calendar" :label="language.text('interviews.start')" term-class="font-medium">
            <time :datetime="entry.starts_at">{{ moment(entry.starts_at) }}</time>
        </UiDescriptionItem>
        <UiDescriptionItem icon="calendar" :label="language.text('interviews.end')" term-class="font-medium">
            <time :datetime="entry.ends_at">{{ moment(entry.ends_at) }}</time>
        </UiDescriptionItem>
        <UiDescriptionItem v-if="entry.timezone" icon="time" :label="uiText('interviews.form.timezone')" term-class="font-medium" value-class="wrap-anywhere">
            {{ entry.timezone }}
            <span v-if="entry.timezone !== viewerZone"> · {{ uiText('interviews.calendar.displayZone', undefined, { zone: viewerZone }) }}</span>
        </UiDescriptionItem>
        <UiDescriptionItem icon="category" :label="uiText('common.ui.format')" term-class="font-medium">
            {{ uiText(interviewTypeKey(entry.interview_type, entry.format)) }}
        </UiDescriptionItem>
        <UiDescriptionItem v-if="entry.contact" icon="messages" :label="uiText('interviews.ui.contact')" term-class="font-medium">
            {{ entry.contact }}
        </UiDescriptionItem>
        <UiDescriptionItem v-if="entry.location" icon="remote" :label="video(entry) ? uiText('interviews.ui.video-conference') : uiText('common.ui.location')" term-class="font-medium">
            <UiLink v-if="video(entry)" :href="entry.location" purpose="reference" :class="link" target="_blank" rel="noopener noreferrer">{{ uiText('interviews.ui.open-meeting-link') }}</UiLink><template v-else>{{ entry.location }}</template>
        </UiDescriptionItem>
        <UiDescriptionItem v-if="entry.instructions" class="sm:col-span-2" icon="document" :label="uiText('interviews.ui.preparation')" term-class="font-medium">
            <RichTextContent :value="entry.instructions_document ?? entry.instructions" />
        </UiDescriptionItem>
        <UiDescriptionItem v-if="entry.description" class="sm:col-span-2" icon="document" :label="uiText('candidate.profile.description')" term-class="font-medium" value-class="whitespace-pre-line wrap-anywhere">
            {{ entry.description }}
        </UiDescriptionItem>
        <UiDescriptionItem v-if="entry.candidate_message" class="sm:col-span-2" icon="messages" :label="uiText('interviews.form.candidateMessage')" term-class="font-medium" value-class="whitespace-pre-line wrap-anywhere">
            {{ entry.candidate_message }}
        </UiDescriptionItem>
        <UiDescriptionItem v-if="entry.proposed_at" icon="time" :label="language.text('interviews.proposedTime')" term-class="font-medium">
            <time :datetime="entry.proposed_at">{{ moment(entry.proposed_at) }}</time>
        </UiDescriptionItem>
    </dl>
</template>
