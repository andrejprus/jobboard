<script setup>
import { computed } from 'vue';
import UiAvatar from '@/components/ui/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { displayDate, safeAvatar } from './chatData';

const props = defineProps({
    context: Object,
    partner: { type: Object, default: () => ({}) },
    companyId: Number,
    role: String,
    legacy: Boolean,
    blockBusy: Boolean,
    blockError: String,
});
defineEmits(['block']);
const job = computed(() => props.context?.job);
const application = computed(() => props.context?.application);
const company = computed(() => props.context?.company);
const query = computed(() => props.companyId ? { company_id: props.companyId } : {});
const dateTime = (value) => displayDate(value, { dateStyle: 'medium', timeStyle: 'short' });
const statusName = (value) => value ? String(value).replaceAll('_', ' ').replace(/^./, (letter) => letter.toLocaleUpperCase()) : '';

function timeFor(interview) {
    try {
        return displayDate(interview.starts_at, { dateStyle: 'medium', timeStyle: 'short', ...(interview.timezone ? { timeZone: interview.timezone } : {}) });
    } catch {
        return dateTime(interview.starts_at);
    }
}
</script>

<template>
    <div class="min-w-0 space-y-4 p-4">
        <div class="flex items-start gap-3">
            <UiAvatar :name="partner.name ?? 'Contact'" :src="safeAvatar(partner.avatar_url ?? partner.avatar)" size="md" decorative />
            <div class="min-w-0">
                <h3 class="wrap-anywhere font-semibold text-strong">{{ partner.name || 'Contact' }}</h3>
                <p v-if="company?.name" class="wrap-anywhere text-sm text-secondary">{{ company.name }}</p>
            </div>
        </div>
        <section v-if="job" class="space-y-2 border-t border-subtle pt-3">
            <h3 class="text-sm font-semibold text-strong">Vacancy</h3>
            <RouterLink v-if="job.slug" :to="{ name: 'job-details', params: { slug: job.slug } }" class="block wrap-anywhere text-sm font-medium text-info underline">{{ job.title }}</RouterLink>
            <p v-else class="wrap-anywhere text-sm text-secondary">{{ job.title }}</p>
        </section>
        <section v-if="application" class="space-y-2 border-t border-subtle pt-3">
            <h3 class="text-sm font-semibold text-strong">Application</h3>
            <RouterLink v-if="role === 'employer' && application.id" :to="{ name: 'employer.applications.show', params: { id: application.id }, query }" class="text-sm font-medium text-info underline">Open application</RouterLink>
            <RouterLink v-else-if="role === 'candidate'" :to="{ name: 'candidate.applications', query: { id: application.id } }" class="text-sm font-medium text-info underline">My applications</RouterLink>
            <p class="wrap-anywhere text-sm text-secondary">{{ [statusName(application.status), dateTime(application.created_at)].filter(Boolean).join(' · ') }}</p>
            <details v-if="application.history?.length" class="text-sm text-secondary">
                <summary class="cursor-pointer font-medium text-strong">Application history</summary>
                <ol class="mt-2 space-y-2">
                    <li v-for="(change, index) in application.history" :key="index">
                        <span class="wrap-anywhere font-medium text-strong">{{ statusName(change.status) }}</span>
                        <time class="block" :datetime="change.created_at">{{ dateTime(change.created_at) }}</time>
                    </li>
                </ol>
            </details>
        </section>
        <section v-if="application?.interviews?.length" class="space-y-2 border-t border-subtle pt-3">
            <h3 class="text-sm font-semibold text-strong">Interviews</h3>
            <ul class="space-y-2 text-sm text-secondary">
                <li v-for="meeting in application.interviews" :key="meeting.id">
                    <time :datetime="meeting.starts_at">{{ timeFor(meeting) }}</time>
                    <span class="block wrap-anywhere">{{ [meeting.timezone, statusName(meeting.format), statusName(meeting.status)].filter(Boolean).join(' · ') }}</span>
                </li>
            </ul>
            <RouterLink v-if="role === 'candidate'" :to="{ name: 'candidate.interviews', query: { application_id: application.id } }" class="text-sm font-medium text-info underline">Interview calendar</RouterLink>
        </section>
        <div v-if="context && !legacy" class="space-y-2 border-t border-subtle pt-3">
            <p v-if="blockError" role="alert" class="text-sm wrap-anywhere text-danger">{{ blockError }}</p>
            <button type="button" :disabled="blockBusy"
                class="inline-flex min-h-11 flex-wrap items-center gap-2 rounded-md border border-control px-3 text-sm font-medium text-strong hover:bg-canvas disabled:opacity-70"
                data-test="block-contact" @click="$emit('block')">
                <UiIcon name="security" size="button" />
                {{ blockBusy ? 'Saving…' : (context.blocked_by_me ? 'Unblock contact' : 'Block contact') }}
            </button>
        </div>
    </div>
</template>
