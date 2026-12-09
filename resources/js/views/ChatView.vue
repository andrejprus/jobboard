<script setup>
import { computed, inject, nextTick, onUnmounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiModal from '@/components/ui/UiModal.vue';
import ReportContent from '@/components/ui/ReportContent.vue';
import ChatInbox from '@/modules/chat/ChatInbox.vue';
import ChatComposer from '@/modules/chat/ChatComposer.vue';
import ChatContext from '@/modules/chat/ChatContext.vue';
import ChatThreadPane from '@/modules/chat/ChatThreadPane.vue';
import { useChatWorkspace } from '@/modules/chat/useChatWorkspace';
import { useChatDrafts } from '@/modules/chat/useChatDrafts';

const auth = useAuthStore();
const route = useRoute();
const workspace = useChatWorkspace({ route, auth, selectedCompany: inject('selectedEmployerCompany', null) });
const {
    desktop, mobileDetail, role, company, routeTo, selected, currentKey, threads, thread, partner, context, client,
    history, older, search, listBusy, threadBusy, earlierBusy, blockBusy, listError, threadError, earlierError, blockError,
    canSend, outboundRevision, threadRevision, loadList, loadThread, loadEarlier, block,
} = workspace;
const drafts = useChatDrafts(currentKey, client, selected, canSend, workspace.onConfirmed);
const { draft } = drafts;
workspace.observeMessages(drafts.acknowledge);

const contextOpen = ref(false);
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
    document.getElementById(detail ? 'chat-thread-heading' : 'chat-inbox-heading')?.focus({ preventScroll: true });
}, { flush: 'post' });

watch(desktop, (wide) => { if (wide) contextOpen.value = false; });
onUnmounted(() => drafts.cancel());
</script>

<template>
    <div class="chat-workspace mx-auto grid min-w-0 overflow-hidden rounded-xl border border-subtle bg-surface"
        :class="desktop ? 'chat-workspace--wide divide-x divide-subtle' : ''">
        <ChatInbox v-if="desktop || !mobileDetail" v-model:search="search" :threads="threads" :selected="selected" :user-id="auth.user?.id"
            :loading="listBusy" :error="listError" :destination="routeTo" @retry="loadList()" />

        <ChatThreadPane v-if="(desktop || mobileDetail) && (selected || mobileDetail)" :desktop="desktop" :partner="partner" :messages="history"
            :user-id="auth.user?.id" :inbox="routeTo(null)" :job-title="jobTitle" :selected="selected" :older="older" :loading="threadBusy"
            :earlier-loading="earlierBusy" :error="threadError" :earlier-error="earlierError" :context-available="Boolean(context)"
            :reports-available="Boolean(role)" :thread-revision="threadRevision" :outbound-revision="outboundRevision"
            :load-earlier="loadEarlier" @retry="loadThread()" @context="contextOpen = true" @report="reported = $event">
            <ChatComposer v-if="context && selected" :draft="draft" :enabled="canSend" :unavailable="!context.sending_allowed"
                :legacy="client.legacy" :blocked-by-me="context.blocked_by_me"
                @body="drafts.body" @files="drafts.choose" @remove="drafts.remove" @send="drafts.send" @cancel="drafts.cancel()" />
        </ChatThreadPane>
        <div v-else-if="desktop" class="grid min-h-0 place-items-center bg-canvas p-4">
            <StateBlock :state="threadError ? 'error' : 'empty'" :title="threadError || 'Select a conversation to start chatting'" />
        </div>

        <aside v-if="desktop" class="min-h-0 min-w-0 overflow-y-auto" aria-labelledby="chat-context-heading">
            <h2 id="chat-context-heading" class="border-b border-subtle px-4 py-4 text-sm font-semibold text-strong">Conversation details</h2>
            <ChatContext v-if="selected && (context || thread)" v-bind="contextProps" @block="block" />
        </aside>

        <UiModal v-if="!desktop" v-model:open="contextOpen" title="Conversation details" size="sm">
            <ChatContext v-bind="contextProps" @block="block" />
        </UiModal>
        <UiModal v-model:open="reportOpen" title="Report message" size="sm">
            <ReportContent v-if="reported != null" :key="reported" open target-type="message" :target-id="reported"
                :conversation-id="selected" :company-id="company" />
        </UiModal>
    </div>
</template>

<style scoped>
.chat-workspace {
    block-size: calc(100dvh - 9rem);
    min-block-size: 24rem;
    grid-template-rows: minmax(0, 1fr);
}
.chat-workspace--wide {
    block-size: calc(100dvh - 8rem);
    min-block-size: 32rem;
    grid-template-columns: minmax(13rem, 0.9fr) minmax(0, 1.8fr) minmax(12rem, 0.8fr);
}
</style>
