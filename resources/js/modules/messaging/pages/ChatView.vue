<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import '../../../../scss/layouts/_chat.scss';
import { useLanguageStore } from '@/stores/language';
import { computed, inject, nextTick, onUnmounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { useDraftGuard } from '@/composables/useDraftGuard';
import ReportContent from '@/components/feedback/ReportContent.vue';
import ChatInbox from '@/components/messages/ChatInbox.vue';
import ChatComposer from '@/components/messages/ChatComposer.vue';
import ChatContext from '@/components/messages/ChatContext.vue';
import ChatThreadPane from '@/components/messages/ChatThreadPane.vue';
import { useChatWorkspace } from '@/modules/messaging/composables/useChatWorkspace';
import { useChatDrafts } from '@/modules/messaging/composables/useChatDrafts';

const auth = useAuthStore();
const route = useRoute();
const workspace = useChatWorkspace({ route, auth, selectedCompany: inject('selectedEmployerCompany', null) });
const {
    desktop, mobileDetail, role, company, routeTo, selected, currentKey, threads, thread, partner, context, client,
    history, firstUnread, older, search, listBusy, threadBusy, earlierBusy, blockBusy, listError, threadError, earlierError, blockError,
    canSend, outboundRevision, threadRevision, loadList, loadThread, loadEarlier, block, listNext, listPrevious, nextList, previousList,
} = workspace;
const drafts = useChatDrafts(currentKey, client, selected, canSend, workspace.onConfirmed);
const { draft } = drafts;
const { confirmation } = useDraftGuard(drafts.hasUnsent, () => draft.value.state === 'uploading');
workspace.observeMessages(drafts.acknowledge);

const contextOpen = ref(false);
const lastMobileThread = ref(null);
const reported = ref(null);
const reportOpen = computed({ get: () => reported.value != null, set: (value) => { if (!value) reported.value = null; } });
const jobTitle = computed(() => (context.value?.job ?? thread.value?.job ?? thread.value?.job_listing)?.title);
const contextProps = computed(() => ({
    context: context.value || (client.value.legacy && thread.value ? { job: thread.value.job_listing } : null),
    partner: partner.value,
    companyId: company.value,
    role: role.value,
    legacy: client.value.legacy,
    blockBusy: blockBusy.value,
    blockError: blockError.value,
}));

watch(currentKey, () => {
    drafts.cancel();
    reported.value = null;
    contextOpen.value = false;
});

watch(mobileDetail, async (detail) => {
    if (desktop.value) return;
    await nextTick();
    if (detail) lastMobileThread.value = selected.value;
    if (!detail && lastMobileThread.value != null) {
        const row = document.querySelector(`[data-conversation-id="${lastMobileThread.value}"]`);
        lastMobileThread.value = null;
        if (row) {
            row.focus();
            return;
        }
    }
    document.getElementById(detail ? 'chat-thread-heading' : 'chat-inbox-heading')?.focus({ preventScroll: true });
}, { flush: 'post', immediate: true });

watch(desktop, (wide) => { if (wide) contextOpen.value = false; });
onUnmounted(() => drafts.cancel());

const { text: uiText } = useLanguageStore();
</script>

<template>
    <UiCard variant="surface" as="div" class="chat-workspace mx-auto grid min-w-0 overflow-hidden"
        :class="desktop ? 'chat-workspace--wide' : ''">
        <ChatInbox v-if="desktop || !mobileDetail" v-model:search="search" :threads="threads" :selected="selected" :user-id="auth.user?.id"
            :loading="listBusy" :error="listError" :destination="routeTo" :has-next="Boolean(listNext)" :has-previous="listPrevious"
            @retry="loadList()" @next="nextList" @previous="previousList" />

        <ChatThreadPane v-if="(desktop || mobileDetail) && (selected || mobileDetail)" :desktop="desktop" :partner="partner" :messages="history"
            :user-id="auth.user?.id" :inbox="routeTo(null)" :job-title="jobTitle" :selected="selected" :older="older" :loading="threadBusy" :first-unread="firstUnread"
            :earlier-loading="earlierBusy" :error="threadError" :earlier-error="earlierError" :context-available="Boolean(context)"
            :reports-available="Boolean(role)" :thread-revision="threadRevision" :outbound-revision="outboundRevision"
            :load-earlier="loadEarlier" @retry="loadThread()" @context="contextOpen = true" @report="reported = $event">
            <ChatComposer v-if="context && selected" :draft="draft" :enabled="canSend" :unavailable="!context.sending_allowed"
                :validation-route="client.legacy ? 'legacy.conversations.messages.store' : role === 'employer' ? 'audience.employer.messages.send' : 'audience.candidate.messages.send'"
                :legacy="client.legacy" :blocked-by-me="context.blocked_by_me"
                @body="drafts.body" @files="drafts.choose" @replace-image="drafts.replaceImage" @remove="drafts.remove" @send="drafts.send" @cancel="drafts.cancel()" />
        </ChatThreadPane>
        <UiRegion v-else-if="desktop" class="grid min-h-0 place-items-center bg-canvas p-4">
            <StateBlock :state="threadError ? 'error' : 'empty'" :title="threadError || uiText('messages.selectConversation')" />
        </UiRegion>

        <UiRegion as="aside" v-if="desktop" class="min-h-0 min-w-0 overflow-y-auto" aria-labelledby="chat-context-heading" data-test="chat-context">
            <UiHeading as="h2" id="chat-context-heading" class="border-b border-subtle px-4 py-4 text-section-heading text-strong">{{ uiText('messages.ui.conversation-details') }}</UiHeading>
            <ChatContext v-if="selected && (context || thread)" v-bind="contextProps" @block="block" />
        </UiRegion>

        <UiModal v-if="!desktop" v-model:open="contextOpen" :title="uiText('messages.ui.conversation-details')" size="sm">
            <ChatContext v-bind="contextProps" @block="block" />
        </UiModal>
        <UiModal v-model:open="reportOpen" :title="uiText('messages.ui.report-message')" size="sm">
            <ReportContent v-if="reported != null" :key="reported" open target-type="message" :target-id="reported"
                :conversation-id="selected" :company-id="company" />
        </UiModal>
        <UiConfirmDialog v-bind="confirmation" />
    </UiCard>
</template>
