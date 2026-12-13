<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate, humanize, panel } from '@/composables/employerWorkspace';

const props = defineProps({ activity: Array, scoped: Function });
const language = useLanguageStore();
const { text: t } = language;

const activityLinks = {
    application: (id) => [pagePath('employer.applications.show', { id }), 'navigation.employer.candidates'],
    interview: () => [pagePath('employer.interviews'), 'navigation.employer.interviews'],
    job: (id) => [pagePath('employer.jobs.show', { id }), 'navigation.employer.jobs'],
    task: () => [pagePath('employer.tasks'), 'navigation.employer.tasks'],
    offer: () => [pagePath('employer.offers'), 'navigation.employer.offers'],
    company: () => [pagePath('employer.company'), 'navigation.employer.company'],
    company_member: () => [pagePath('employer.team'), 'navigation.employer.team'],
};
const jobEvents = {
    'job.publish': 'common.ui.published',
    'job.pause': 'jobs.lifecycle.paused',
    'job.close': 'common.ui.closed',
    'job.archive': 'jobs.lifecycle.archived',
    'job.extend': 'employer.dashboard.activity.extended',
    'job.updated': 'employer.ui.vacancy-updated',
    'job.recruitment_updated': 'employer.ui.vacancy-updated',
};

function activityLink(event) {
    const [path] = activityLinks[event.subject_type](event.subject_id);
    return props.scoped(event.action === 'pipeline.stages_updated' ? pagePath('employer.pipeline') : path);
}

function activityTitle(event) {
    if (event.job) return event.job;
    const [, label] = activityLinks[event.subject_type](event.subject_id);
    return event.subject_type === 'offer' ? t('offers.activity.' + event.action, t(label)) : t(label);
}
</script>

<template>
    <section :class="panel" aria-labelledby="recent-team-activity">
      <UiHeading as="h2" id="recent-team-activity" class="font-semibold text-strong">{{ t('employer.dashboard.teamActivity') }}</UiHeading>
      <ol v-if="activity.length" class="mt-2 divide-y divide-subtle">
        <li v-for="event in activity" :key="`${event.kind}-${event.id}`" class="py-3 text-sm">
          <UiLink :to="activityLink(event)" purpose="record" class="wrap-anywhere font-semibold">{{ activityTitle(event) }}</UiLink>
          <p v-if="event.kind === 'stage'" class="wrap-anywhere text-secondary">{{ t('employer.dashboard.stageChange', undefined, { actor: event.actor, stage: humanize(event.status ?? event.stage) }) }}</p>
          <p v-else-if="jobEvents[event.action]" class="wrap-anywhere text-secondary">{{ t(jobEvents[event.action]) }} · {{ event.actor }}</p>
          <p v-else class="wrap-anywhere text-secondary">{{ event.actor }}</p>
          <time v-if="event.created_at" :datetime="event.created_at" class="text-xs text-muted">{{ formatDate(event.created_at) }}</time>
        </li>
      </ol>
      <p v-else class="mt-3 text-sm text-secondary">{{ t('employer.dashboard.activityEmpty') }}</p>
    </section>
</template>
