<script setup>
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { computed } from 'vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { InterviewFormat, InterviewType } from '@/generated/enums';
import { statusLabel } from '@/composables/candidateWorkspace';
import { interviewTypeKey, interviewStatusKey } from '@/modules/interviews/labels';
import { displayDate, safeAvatar } from '@/modules/messaging/schemas/chatData.js';

const { confirmation, ask } = useConfirmation();
const props = defineProps({
    context: Object,
    partner: { type: Object, default: () => ({}) },
    companyId: Number,
    role: String,
    legacy: Boolean,
    blockBusy: Boolean,
    blockError: String,
});
const emit = defineEmits(['block']);
function toggleBlock() {
    if (props.blockBusy || !props.context || props.legacy) return;
    if (props.context.blocked_by_me) {
        emit('block');
        return;
    }
    const contact = props.partner.id;
    const name = props.partner.name;
    ask(() => ({
        title: uiText('messages.ui.block-contact'),
        description: [name, uiText('confirmation.account.block')].filter(Boolean).join(' · '),
        confirmLabel: uiText('messages.ui.block-contact'), confirmIcon: 'security',
    })).then((accepted) => {
        if (accepted && !props.blockBusy && props.context && !props.context.blocked_by_me && props.partner.id === contact && props.partner.name === name) emit('block');
    });
}
const job = computed(() => props.context?.job);
const candidate = computed(() => props.context?.candidate);
const application = computed(() => props.context?.application);
const company = computed(() => props.context?.company);
const query = computed(() => {
    const companyId = company.value?.id ?? props.companyId;
    return companyId ? { company_id: companyId } : {};
});

const language = useLanguageStore();
const { text: uiText } = language;
const dateTime = (value) => displayDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
const typeByFormat = {
    [InterviewFormat.Remote]: InterviewType.Online,
    [InterviewFormat.Phone]: InterviewType.Phone,
    [InterviewFormat.Onsite]: InterviewType.Onsite,
};
</script>

<template>
    <div class="min-w-0 space-y-4 p-4">
        <div class="ui-row gap-3">
            <UiAvatar :name="partner.name ?? uiText('messages.contact')" :src="safeAvatar(partner.avatar_url ?? partner.avatar)" size="md" decorative />
            <div class="min-w-0">
                <h3 class="wrap-anywhere font-semibold text-strong">{{ partner.name || uiText('messages.contact') }}</h3>
                <p v-if="company?.name" class="wrap-anywhere text-sm text-secondary">{{ company.name }}</p>
                <UiButton v-if="role === 'employer' && candidate?.id" icon="profile" variant="secondary" size="sm" data-test="chat-candidate-profile"
                    :to="{ name: 'employer.candidate-detail', params: { id: candidate.id }, query }"
                    class="mt-2">
                    {{ uiText('candidate.search.openProfile') }}
                </UiButton>
            </div>
        </div>
        <section v-if="job" class="space-y-2 border-t border-subtle pt-3">
            <h3 class="text-card-title text-strong">{{ uiText('common.ui.vacancy') }}</h3>
            <UiLink v-if="role === 'employer' && job.id" purpose="record" :to="{ name: 'employer.jobs.show', params: { id: job.id }, query }" class="block wrap-anywhere text-sm font-medium text-info underline">{{ job.title }}</UiLink>
            <UiLink purpose="record" v-else-if="job.slug && job.is_public !== false" :to="{ name: 'job-details', params: { slug: job.slug } }" class="block wrap-anywhere text-sm font-medium text-info underline">{{ job.title }}</UiLink>
            <p v-else class="wrap-anywhere text-sm text-secondary">{{ job.title }}</p>
        </section>
        <section v-if="application" class="space-y-2 border-t border-subtle pt-3">
            <h3 class="text-card-title text-strong">{{ uiText('common.ui.application') }}</h3>
            <UiButton v-if="role === 'employer' && application.id" icon="resume" variant="secondary" size="sm" :to="{ name: 'employer.applications.show', params: { id: application.id }, query }">{{ uiText('messages.ui.open-application') }}</UiButton>
            <UiButton v-else-if="role === 'candidate' && application.id" icon="resume" variant="secondary" size="sm" :to="{ name: 'candidate.applications', query: { application_id: application.id } }">{{ uiText('navigation.candidate.applications') }}</UiButton>
            <p class="wrap-anywhere text-sm text-secondary">{{ [statusLabel(application.status), dateTime(application.created_at)].filter(Boolean).join(' · ') }}</p>
            <UiDisclosure v-if="application.history?.length" class="text-sm text-secondary" summary-class="cursor-pointer font-medium text-strong" :summary="uiText('messages.ui.application-history')">
                <ol class="mt-2 space-y-2">
                    <li v-for="(change, index) in application.history" :key="index">
                        <span class="wrap-anywhere font-medium text-strong">{{ statusLabel(change.status) }}</span>
                        <time class="block" :datetime="change.created_at">{{ dateTime(change.created_at) }}</time>
                    </li>
                </ol>
            </UiDisclosure>
        </section>
        <section v-if="application?.interviews?.length" class="space-y-2 border-t border-subtle pt-3">
            <h3 class="text-card-title text-strong">{{ uiText('navigation.candidate.interviews') }}</h3>
            <ul class="space-y-2 text-sm text-secondary">
                <li v-for="meeting in application.interviews" :key="meeting.id">
                    <time :datetime="meeting.starts_at">{{ dateTime(meeting.starts_at) }}</time>
                    <span class="block wrap-anywhere">{{ [uiText(interviewTypeKey(typeByFormat[meeting.format])), uiText(interviewStatusKey(meeting.status))].filter(Boolean).join(' · ') }}</span>
                </li>
            </ul>
            <UiButton v-if="role === 'candidate'" icon="calendar" variant="secondary" size="sm" :to="{ name: 'candidate.interviews', query: { application_id: application.id } }">{{ uiText('common.ui.interview-calendar') }}</UiButton>
        </section>
        <div v-if="context && !legacy" class="space-y-2 border-t border-subtle pt-3">
            <p v-if="blockError" role="alert" class="text-sm wrap-anywhere text-danger">{{ blockError }}</p>
            <UiButton type="button" :disabled="blockBusy"
                variant="secondary"
                :aria-haspopup="context.blocked_by_me ? undefined : 'dialog'" data-test="block-contact" @click="toggleBlock">
                <UiIcon name="security" size="button" />
                {{ blockBusy ? uiText('common.saving') : (context.blocked_by_me ? uiText('messages.ui.unblock-contact') : uiText('messages.ui.block-contact')) }}
            </UiButton>
        </div>
    </div>
    <UiConfirmDialog v-bind="confirmation" />
</template>
