<script setup>
import UiLink from '@/components/ui/UiLink.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { pagePath } from '../../router/pagePath.ts';
import { computed } from 'vue';
import { loadCandidateApplication } from '@/modules/applications/api';
import { formatScreeningAnswer } from '@/modules/applications/schemas/screening';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiTimeline from '@/components/data-display/UiTimeline.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { link, moment, statusLabel, useCandidateResource } from '@/composables/candidateWorkspace';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({ application: { type: Object, required: true } });
const { text: t } = useLanguageStore();
const { data: detail, busy, error, refresh } = useCandidateResource(() => loadCandidateApplication(props.application.id));
const timeline = computed(() => (props.application.public_timeline ?? props.application.history ?? []).map(event => ({
    title: statusLabel(event.status),
    date: event.created_at ?? undefined,
    dateLabel: event.created_at ? moment(event.created_at) : undefined,
    variant: event.kind === 'event' ? 'neutral' : 'info',
})));
</script>

<template>
    <div class="mt-4 grid min-w-0 gap-4 text-sm">
        <p v-if="application.resume" class="wrap-anywhere">
            <UiButton :href="application.resume.download_url" :disabled="!application.resume.download_url" icon="download" variant="secondary">
                {{ t('applications.ui.download-value1', undefined, { value1: application.resume.name || t('applications.history.submittedResume') }) }}
                <template v-if="application.resume.version">{{ t('applications.ui.version-value1-2', undefined, { value1: application.resume.version }) }}</template>
            </UiButton>
        </p>
        <section v-if="application.cover_letter_document || application.cover_letter" class="min-w-0 wrap-anywhere">
            <h3 class="font-semibold">{{ t('editor.coverLetter') }}</h3>
            <RichTextContent :value="application.cover_letter_document ?? application.cover_letter" />
        </section>
        <section v-if="application.answers?.length" class="min-w-0 wrap-anywhere">
            <h3 class="font-semibold">{{ t('common.ui.screening-questions') }}</h3>
            <dl class="mt-1 grid gap-2">
                <UiDescriptionItem v-for="answer in application.answers" :key="answer.id" icon="document" :label="answer.question" term-class="font-medium" value-class="whitespace-pre-wrap text-secondary">
                    {{ formatScreeningAnswer(answer.answer, t) }}
                </UiDescriptionItem>
            </dl>
        </section>
        <section>
            <h3 class="mb-2 font-semibold">{{ t('applications.ui.status-history') }}</h3>
            <UiTimeline :items="timeline" :label="t('applications.ui.status-history')" size="sm" />
        </section>

        <section>
            <h3 class="mb-2 font-semibold">{{ t('navigation.candidate.interviews') }}</h3>
            <StateBlock v-if="busy" state="loading" />
            <StateBlock v-else-if="error" state="error" :message="error" :action-label="t('common.retry')" @action="refresh()" />
            <ul v-else-if="detail?.interviews?.length" class="space-y-2">
                <li v-for="interview in detail.interviews" :key="interview.id" class="flex flex-wrap items-center gap-2">
                    <UiLink purpose="record" :to="{ path: pagePath('candidate.interviews'), query: { interview_id: interview.id } }" :class="link">
                        <time :datetime="interview.starts_at">{{ moment(interview.starts_at) }}</time>
                    </UiLink>
                    <UiStatusBadge :status="interview.status" :label="statusLabel(interview.status)" />
                </li>
            </ul>
            <p v-else class="text-secondary">{{ t('applications.history.noInterviews') }}</p>
            <UiButton :to="{ path: pagePath('candidate.interviews'), query: { application_id: application.id } }" icon="calendar" variant="secondary" class="mt-2">
                {{ t('applications.ui.interviews-for-this-application') }}
            </UiButton>
        </section>

        <section>
            <h3 class="mb-2 font-semibold">{{ t('navigation.candidate.messages') }}</h3>
            <ul v-if="application.conversations?.length" class="space-y-2">
                <li v-for="conversation in application.conversations" :key="conversation.id" class="wrap-anywhere">
                    <UiLink purpose="record" :to="{ path: pagePath('candidate.messages'), query: { id: conversation.id } }" :class="link">
                        {{ conversation.contact ? t('applications.messages.withContact', undefined, { name: conversation.contact }) : t('navigation.candidate.messages') }}
                    </UiLink>
                </li>
            </ul>
            <p v-else class="text-secondary">{{ t('applications.history.noMessages') }}</p>
        </section>
    </div>
</template>
