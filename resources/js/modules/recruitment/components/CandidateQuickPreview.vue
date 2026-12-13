<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { pagePath } from '../../../router/pagePath.ts';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, onScopeDispose, ref, useId, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRouter } from 'vue-router';
import { FormField, FormTextarea } from '@/components/forms';
import { validationErrors } from '@/components/forms/validationErrors';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { readFailure } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { loadEmployerCandidate } from '@/modules/candidate-profile/api';
import CandidateInvitationForm from '@/modules/candidate-profile/components/CandidateInvitationForm.vue';
import { startCandidateConversation } from '@/modules/messaging/api/chatApi';
import { createMessageNonce } from '@/modules/messaging/schemas/chatData';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AccountResponse, EmployerCandidateSearchCard } from '@/types/openapi.generated';

const props = defineProps<{ candidate: EmployerCandidateSearchCard; companyId: string | null; inline: boolean }>();
const emit = defineEmits<{ addToList: []; close: [] }>();
const router = useRouter();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const tab = ref<'profile' | 'message' | 'invite'>('profile');
const message = ref('');
const messageError = ref('');
const sending = ref(false);
let attempt: { body: string; nonce: string } | null = null;
let active = true;
const params = computed(() => props.companyId ? { company_id: props.companyId } : {});
const scope = computed(() => ['candidate-quick-preview', (auth.user as AccountResponse['data'] | null)?.id, props.companyId, props.candidate.id]);
const { data: detail, isFetching, isPlaceholderData, isError, error, refetch } = useQuery({
    queryKey: () => [...scope.value, language.current],
    queryFn: async ({ signal }) => (await loadEmployerCandidate(props.candidate.id, { params: params.value, signal, fresh: true })).data.data,
    placeholderData: (previous, query) => scope.value.every((part, index) => query?.queryKey[index] === part) ? previous : undefined,
    retry: false,
    gcTime: 0,
});
const authorized = computed(() => (!isFetching.value || isPlaceholderData.value) && !isError.value ? detail.value : undefined);
const title = computed(() => authorized.value?.name ?? t('jobs.search.preview'));
const headingId = useId();
const heading = ref<HTMLElement>();
const surface = computed(() => props.inline ? 'aside' : UiModal);
const surfaceAttributes = computed(() => props.inline
    ? { class: 'candidate-search-preview workspace-panel min-w-0 space-y-4', 'aria-labelledby': headingId, onKeydown: handleInlineKey }
    : { open: true, scrollable: true, size: 'lg', label: title.value, closeLabel: t('common.ui.close'), busy: sending.value });
const previewError = computed(() => isError.value ? errorMessage(error.value, t('candidate.profile.loadError')) : '');
const profile = computed(() => {
    const value = authorized.value?.profile;
    return value && !Array.isArray(value) ? value : {};
});
function text(field: string) {
    const value = profile.value[field];
    return typeof value === 'string' ? value : '';
}
const about = computed(() => profile.value.about_document ?? text('about'));
const occupation = computed(() => text('specialization_label') || text('profession_label') || text('profession') || text('subcategory_label') || text('category_label'));
const place = computed(() => [text('city'), text('country')].filter(Boolean).join(', '));

watch(heading, (element) => { if (props.inline) element?.focus({ preventScroll: true }); }, { flush: 'post' });
onScopeDispose(() => { active = false; });

function close() {
    if (!sending.value) emit('close');
}

function changeOpen(open: boolean) {
    if (!open) close();
}

function handleInlineKey(event: KeyboardEvent) {
    if (event.key !== 'Escape') return;
    event.preventDefault();
    event.stopPropagation();
    close();
}

async function send() {
    const body = message.value.trim();
    if (sending.value || !body) return;
    const company = props.companyId;
    if (attempt?.body !== body) attempt = { body, nonce: createMessageNonce() };
    sending.value = true;
    messageError.value = '';
    try {
        const { conversation } = await startCandidateConversation({
            seeker_id: props.candidate.id, company_id: company == null ? null : Number(company), message: body, client_nonce: attempt.nonce,
        });
        if (active && props.companyId === company) {
            await router.push({ path: pagePath('employer.messages'), query: { ...params.value, id: String(conversation.id) } });
        }
    } catch (reason) {
        if (active) messageError.value = validationErrors(reason).message?.[0] ?? errorMessage(reason, t('messages.send.failed'));
    } finally {
        sending.value = false;
    }
}
</script>

<template>
  <component :is="surface" v-bind="surfaceAttributes" @update:open="changeOpen">
    <template v-if="!inline" #header>
      <UiHeading as="h2" tabindex="-1" data-autofocus class="wrap-anywhere">{{ title }}</UiHeading>
    </template>
    <header v-if="inline" class="flex items-start justify-between gap-2 border-b border-subtle pb-3">
      <UiHeading as="h2" :id="headingId" :ref="el => { heading = el && '$el' in el ? el.$el : null }" tabindex="-1" class="text-section-heading wrap-anywhere">{{ title }}</UiHeading>
      <UiIconButton variant="ghost" size="sm" :label="t('common.ui.close')" :disabled="sending" @click="close">
        <UiIcon name="close" size="button" />
      </UiIconButton>
    </header>
    <p class="sr-only" aria-live="polite">{{ authorized?.name }}</p>
    <WorkspaceStatus :loading="isFetching" :refreshing="isFetching && isPlaceholderData" :error="previewError" :error-state="readFailure(error).state" @retry="refetch()">
      <div v-if="authorized" class="min-w-0 space-y-5 wrap-anywhere">
        <div class="flex items-center gap-3">
          <UiAvatar :src="text('avatar_url') || text('avatar')" :name="authorized.name" size="lg" decorative />
          <div class="min-w-0">
            <p v-if="text('headline') || occupation" class="text-card-title font-semibold text-strong">{{ text('headline') || occupation }}</p>
            <p v-if="text('headline') && occupation && occupation !== text('headline')" class="text-sm text-secondary">{{ occupation }}</p>
            <p v-if="place" class="text-sm text-secondary"><UiFlagLabel :code="authorized?.country_code ?? text('country')" :label="place" /></p>
          </div>
        </div>

        <UiRegion layout="actions">
          <UiButton icon="messages" v-if="candidate.search_actions.can_message" variant="secondary" :aria-pressed="tab === 'message'" :disabled="sending" @click="tab = 'message'">
            {{ t('common.ui.send-message') }}
          </UiButton>
          <UiButton icon="send" v-if="candidate.search_actions.can_invite" variant="secondary" :aria-pressed="tab === 'invite'" :disabled="sending" @click="tab = 'invite'">
            {{ t('candidate.ui.invite-to-apply') }}
          </UiButton>
          <UiButton icon="add" variant="ghost" :disabled="sending" @click="$emit('addToList')">{{ t('candidate.search.addToList') }}</UiButton>
        </UiRegion>

        <UiForm validation-route="audience.employer.messages.start" v-if="tab === 'message'" class="space-y-3 rounded-lg border border-subtle p-4" @submit="send">
          <FormField name="message" icon="messages" :label="t('messages.ui.write-a-message')" :error="messageError" required>
            <FormTextarea v-model="message" :maxlength="10000" :disabled="sending" :rows="4" />
          </FormField>
          <UiButton icon="send" type="submit" :disabled="!message.trim()" :loading="sending" :loading-label="t('common.ui.loading')">{{ t('messages.ui.send') }}</UiButton>
        </UiForm>
        <div v-else-if="tab === 'invite'" class="rounded-lg border border-subtle p-4">
          <CandidateInvitationForm :candidate-id="candidate.id" :company-id="companyId" />
        </div>

        <RichTextContent v-if="about" :value="about" class="text-sm text-secondary" />
        <ul v-if="authorized.skills.length" class="flex flex-wrap gap-2 text-sm" :aria-label="t('common.ui.skills')">
          <li v-for="skill in authorized.skills" :key="skill.id" class="rounded-md bg-surface-muted px-2 py-1 text-secondary">{{ skill.name }}</li>
        </ul>
        <UiButton icon="candidate" :to="{ path: pagePath('employer.candidate-detail', { id: candidate.id }), query: params }" variant="secondary" :disabled="sending">{{ t('candidate.search.openProfile') }}</UiButton>
      </div>
    </WorkspaceStatus>
  </component>
</template>
