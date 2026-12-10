<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRouter } from 'vue-router';
import { FormField, FormTextarea } from '@/components/forms';
import { validationErrors } from '@/components/forms/validationErrors';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useCompanyContext } from '@/composables/employerWorkspace';
import { errorMessage } from '@/localization/apiErrors';
import { loadEmployerCandidate } from '@/modules/candidate-profile/api';
import CandidateInvitationForm from '@/modules/candidate-profile/components/CandidateInvitationForm.vue';
import { startCandidateConversation } from '@/modules/messaging/api/chatApi';
import { createMessageNonce } from '@/modules/messaging/schemas/chatData';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AccountResponse, EmployerCandidateSearchCard } from '@/types/openapi.generated';

const props = defineProps<{ candidate: EmployerCandidateSearchCard }>();
const open = defineModel<boolean>('open', { required: true });
defineEmits<{ addToList: [] }>();
const { companyId, params, scoped } = useCompanyContext();
const router = useRouter();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const tab = ref<'profile' | 'message' | 'invite'>('profile');
const message = ref('');
const messageError = ref('');
const sending = ref(false);
let attempt: { body: string; nonce: string } | null = null;
const { data: detail, isFetching, isError, error, refetch } = useQuery({
    queryKey: () => ['candidate-quick-preview', (auth.user as AccountResponse['data'] | null)?.id, companyId.value, props.candidate.id, language.current],
    queryFn: async ({ signal }) => (await loadEmployerCandidate(props.candidate.id, { params: params.value, signal })).data.data,
    enabled: () => open.value,
    retry: false,
    gcTime: 0,
});
const profile = computed(() => {
    const value = detail.value?.profile;
    return value && !Array.isArray(value) ? value : {};
});
function text(field: string) {
    const value = profile.value[field];
    return typeof value === 'string' ? value : '';
}
const about = computed(() => profile.value.about_document ?? text('about'));
const place = computed(() => [text('city'), text('country')].filter(Boolean).join(', '));

watch(open, (value) => {
    if (value) return;
    tab.value = 'profile';
    message.value = '';
    messageError.value = '';
    attempt = null;
});

async function send() {
    const body = message.value.trim();
    if (sending.value || !body) return;
    const company = companyId.value;
    if (attempt?.body !== body) attempt = { body, nonce: createMessageNonce() };
    sending.value = true;
    messageError.value = '';
    try {
        const { conversation } = await startCandidateConversation({
            seeker_id: props.candidate.id, company_id: company == null ? null : Number(company), message: body, client_nonce: attempt.nonce,
        });
        if (companyId.value === company && open.value) {
            open.value = false;
            await router.push(scoped('/employer/messages', { id: String(conversation.id) }));
        }
    } catch (reason) {
        messageError.value = validationErrors(reason).message?.[0] ?? errorMessage(reason, t('messages.send.failed'));
    } finally {
        sending.value = false;
    }
}
</script>

<template>
  <UiDrawer v-model:open="open" :title="candidate.name" :busy="sending">
    <WorkspaceStatus :loading="isFetching" :error="isError ? errorMessage(error, t('candidate.profile.loadError')) : ''" @retry="refetch()">
      <div v-if="detail" class="min-w-0 space-y-5 wrap-anywhere">
        <div class="flex items-start gap-3">
          <UiAvatar :src="text('avatar')" :name="candidate.name" size="lg" decorative />
          <div class="min-w-0">
            <p v-if="text('headline') || text('profession')" class="text-card-title font-semibold text-strong">{{ text('headline') || text('profession') }}</p>
            <p v-if="place" class="text-sm text-secondary">{{ place }}</p>
          </div>
        </div>

        <div class="flex flex-wrap gap-2">
          <UiButton v-if="candidate.search_actions.can_message" variant="secondary" :aria-pressed="tab === 'message'" @click="tab = 'message'">
            {{ t('common.ui.send-message') }}
          </UiButton>
          <UiButton v-if="candidate.search_actions.can_invite" variant="secondary" :aria-pressed="tab === 'invite'" @click="tab = 'invite'">
            {{ t('candidate.ui.invite-to-apply') }}
          </UiButton>
          <UiButton variant="ghost" @click="$emit('addToList')">{{ t('candidate.search.addToList') }}</UiButton>
        </div>

        <form v-if="tab === 'message'" class="space-y-3 rounded-lg border border-subtle p-4" @submit.prevent="send">
          <FormField :label="t('messages.ui.write-a-message')" :error="messageError" required>
            <FormTextarea v-model="message" :maxlength="10000" :disabled="sending" :rows="4" />
          </FormField>
          <UiButton type="submit" :disabled="!message.trim()" :loading="sending" :loading-label="t('common.ui.loading')">{{ t('messages.ui.send') }}</UiButton>
        </form>
        <div v-else-if="tab === 'invite'" class="rounded-lg border border-subtle p-4">
          <CandidateInvitationForm :candidate-id="candidate.id" :company-id="companyId" />
        </div>

        <RichTextContent v-if="about" :value="about" class="text-sm text-secondary" />
        <ul v-if="detail.skills.length" class="flex flex-wrap gap-2 text-sm" :aria-label="t('common.ui.skills')">
          <li v-for="skill in detail.skills" :key="skill.id" class="rounded-md bg-surface-muted px-2 py-1 text-secondary">{{ skill.name }}</li>
        </ul>
        <UiButton :to="scoped('/employer/candidates/' + candidate.id)" variant="secondary">{{ t('candidate.search.openProfile') }}</UiButton>
      </div>
    </WorkspaceStatus>
  </UiDrawer>
</template>
