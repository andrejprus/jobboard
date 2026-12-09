<script setup>
import { computed } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { attachmentAccept, fileSize } from './chatData';

const props = defineProps({
    draft: { type: Object, required: true },
    enabled: Boolean,
    unavailable: Boolean,
    legacy: Boolean,
    blockedByMe: Boolean,
});
const emit = defineEmits(['body', 'files', 'remove', 'send', 'cancel']);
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
</script>

<template>
    <div class="shrink-0 border-t border-subtle bg-surface p-3 sm:p-4">
        <p v-if="unavailable && !uploading" role="status" class="mb-2 text-sm text-secondary">
            {{ blockedByMe ? 'You blocked this contact.' : 'Messaging is currently unavailable for this conversation.' }}
        </p>
        <p v-if="draft.error" class="mb-2 text-sm text-danger" role="alert">{{ draft.error }}</p>
        <form class="space-y-2" data-test="chat-composer" @submit.prevent="emit('send')">
            <FormTextarea id="chat-message-body" name="message" aria-label="Message" :model-value="draft.body" :rows="2"
                placeholder="Write a message" maxlength="10000" :disabled="!enabled || uploading"
                @update:model-value="emit('body', $event)" @keydown="enter" />
            <p v-if="draft.fileError" role="alert" class="text-sm break-words text-danger">{{ draft.fileError }}</p>
            <ul v-if="draft.files.length" aria-label="Pending attachments" class="flex max-h-32 flex-wrap gap-2 overflow-auto">
                <li v-for="(file, index) in draft.files" :key="index" class="flex max-w-full items-center gap-2 rounded-md border border-subtle bg-canvas px-2 py-1 text-sm">
                    <UiIcon name="attachment" class="shrink-0" />
                    <span class="min-w-0 wrap-anywhere">{{ file.name }} <small class="text-secondary">{{ fileSize(file.size) }}</small></span>
                    <button type="button" class="inline-flex min-h-9 min-w-9 shrink-0 items-center justify-center rounded px-2 text-secondary hover:bg-surface-muted"
                        :aria-label="`Remove ${file.name}`" :disabled="uploading || !enabled" @click="emit('remove', index)">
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
                        class="peer sr-only" :disabled="!enabled || uploading" aria-describedby="chat-attachment-rule"
                        @change="addFiles">
                    <label for="chat-attachment-input" class="inline-flex min-h-11 items-center gap-2 rounded-md px-2 text-sm font-medium text-secondary peer-disabled:opacity-70 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary"
                        :class="{ 'cursor-pointer hover:bg-canvas': enabled && !uploading }">
                        <UiIcon name="attachment" size="button" /> Attach files
                    </label>
                    <p id="chat-attachment-rule" class="text-xs text-muted">PDF, DOCX, JPEG, PNG or WebP · up to five files · 10 MB per file</p>
                </div>
                <button v-if="uploading" type="button" class="inline-flex min-h-11 items-center rounded-md border border-control px-3 text-sm font-medium text-strong"
                    data-test="cancel-upload" @click="emit('cancel')">Cancel sending</button>
                <button v-else type="submit"
                    class="ml-auto inline-flex min-h-11 items-center gap-2 rounded-md bg-primary px-3 text-sm font-semibold text-on-primary hover:bg-action-hover disabled:opacity-70"
                    :disabled="!enabled || (!draft.body.trim() && !draft.files.length)" :data-test="retry ? 'retry-message' : 'send-message'">
                    <UiIcon :name="retry ? 'refresh' : 'send'" size="button" />
                    {{ retry ? 'Retry' : 'Send' }}
                </button>
            </div>
        </form>
    </div>
</template>
