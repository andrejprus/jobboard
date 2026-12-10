<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { computed } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import FormError from '@/components/forms/FormError.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { attachmentAccept, fileSize } from '@/modules/messaging/schemas/chatData.js';

const props = defineProps({
    draft: { type: Object, required: true },
    enabled: Boolean,
    unavailable: Boolean,
    legacy: Boolean,
    blockedByMe: Boolean,
});
const emit = defineEmits(['body', 'files', 'remove', 'send', 'cancel']);
const validation = useFieldValidation(() => props.draft.errors);
const bodyField = computed(() => props.legacy ? 'content' : 'body');
const uploading = computed(() => props.draft.state === 'uploading');
const retry = computed(() => ['failed', 'cancelled'].includes(props.draft.state));
const progressText = computed(() => props.draft.progress == null ? 'Sending message…'
    : (props.draft.progress === 100 ? 'Waiting for server confirmation…' : `Uploading attachments: ${props.draft.progress}%`));

function addFiles(event) {
    emit('files', Array.from(event.target.files ?? []));
    event.target.value = '';
}

function enter(event) {
    if ((event.ctrlKey || event.metaKey) && event.key === 'Enter' && !event.isComposing && props.enabled && !uploading.value) {
        event.preventDefault();
        emit('send');
    }
}

const { text: uiText } = useLanguageStore();
</script>

<template>
    <div class="shrink-0 border-t border-subtle bg-surface p-3 sm:p-4">
        <p v-if="unavailable && !uploading" role="status" class="mb-2 text-sm text-secondary">
            {{ blockedByMe ? uiText('messages.ui.you-blocked-this-contact') : uiText('messages.thread.composerUnavailable') }}
        </p>
        <p v-if="draft.error" class="mb-2 text-sm text-danger" role="alert">{{ draft.error }}</p>
        <form class="space-y-2" data-test="chat-composer" @submit.prevent="emit('send')">
            <FormTextarea id="chat-message-body" name="message" :aria-label="uiText('editor.notificationMessage')" :model-value="draft.body" :rows="2"
                v-bind="validation.attrs(bodyField)"
                :placeholder="uiText('messages.ui.write-a-message')" maxlength="10000" :disabled="!enabled || uploading"
                @update:model-value="emit('body', $event)" @keydown="enter" />
            <FormError :id="validation.id(bodyField)" :messages="validation.messages(bodyField)" />
            <p v-if="draft.fileError" role="alert" class="text-sm break-words text-danger">{{ draft.fileError }}</p>
            <ul v-if="draft.files.length" :aria-label="uiText('messages.ui.pending-attachments')" class="flex max-h-32 flex-wrap gap-2 overflow-auto">
                <li v-for="(file, index) in draft.files" :key="index" class="flex max-w-full items-center gap-2 rounded-md border border-subtle bg-canvas px-2 py-1 text-sm">
                    <UiIcon name="attachment" class="shrink-0" />
                    <span class="min-w-0 wrap-anywhere">{{ file.name }} <small class="text-secondary">{{ fileSize(file.size) }}</small></span>
                    <button type="button" class="inline-flex min-h-9 min-w-9 shrink-0 items-center justify-center rounded px-2 text-secondary hover:bg-surface-muted"
                        :aria-label="uiText('common.actions.removeNamed', undefined, { name: file.name })" :disabled="uploading || !enabled" @click="emit('remove', index)">
                        <UiIcon name="close" size="button" />
                    </button>
                </li>
            </ul>
            <div v-if="uploading" class="space-y-1">
                <p id="chat-upload-status" class="text-sm text-secondary" role="status">{{ progressText }}</p>
                <progress v-if="draft.files.length" aria-labelledby="chat-upload-status" class="h-2 w-full" :value="draft.progress ?? undefined" max="100" />
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div v-if="!legacy" class="relative">
                    <input id="chat-attachment-input" type="file" :accept="attachmentAccept" multiple
                        class="peer sr-only" :disabled="!enabled || uploading" :aria-invalid="validation.attrs('attachments')['aria-invalid']"
                        :aria-describedby="['chat-attachment-rule', validation.attrs('attachments')['aria-describedby']].filter(Boolean).join(' ')"
                        @change="addFiles">
                    <label for="chat-attachment-input" class="inline-flex min-h-11 items-center gap-2 rounded-md px-2 text-sm font-medium text-secondary peer-disabled:opacity-70 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary"
                        :class="{ 'cursor-pointer hover:bg-canvas': enabled && !uploading }">
                        <UiIcon name="attachment" size="button" /> {{ uiText('messages.ui.attach-files') }}
                    </label>
                    <p id="chat-attachment-rule" class="text-xs text-muted">{{ uiText('messages.attachments.requirements') }}</p>
                    <FormError :id="validation.id('attachments')" :messages="validation.messages('attachments')" />
                </div>
                <UiButton v-if="uploading" type="button" variant="secondary"
                    data-test="cancel-upload" @click="emit('cancel')">{{ uiText('messages.ui.cancel-sending') }}</UiButton>
                <UiButton v-else type="submit"
                    class="ml-auto"
                    :disabled="!enabled || (!draft.body.trim() && !draft.files.length)" :data-test="retry ? 'retry-message' : 'send-message'">
                    <UiIcon :name="retry ? 'refresh' : 'send'" size="button" />
                    {{ retry ? uiText('common.retry') : uiText('messages.ui.send') }}
                </UiButton>
            </div>
        </form>
    </div>
</template>
