<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, defineAsyncComponent, shallowRef, watch } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { FormErrorSummary, FormField, FormFileUpload, FormTextarea, InputActionButton } from '@/components/forms';
import FormError from '@/components/forms/FormError.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { formatNumber } from '@/localization/format';
import { attachmentAccept, fileSize, messageBodyLength, messageBodyLimit, uploadLimits } from '@/modules/messaging/schemas/chatData.js';

const props = defineProps({
    draft: { type: Object, required: true },
    validationRoute: String,
    enabled: Boolean,
    unavailable: Boolean,
    legacy: Boolean,
    blockedByMe: Boolean,
});
const emit = defineEmits(['body', 'files', 'replace-image', 'remove', 'send', 'cancel']);
const ImageEditor = defineAsyncComponent(() => import('@/components/forms/FormImageEditor.vue'));
const editing = shallowRef(null);
function canEditImage(file) {
    return ['image/jpeg', 'image/png', 'image/webp'].includes(file.type)
        || (!file.type && /\.(?:jpe?g|png|webp)$/iu.test(file.name));
}

function applyImage(file) {
    if (editing.value && props.enabled) emit('replace-image', editing.value.index, editing.value.file, file);
    editing.value = null;
}

watch(() => [props.draft.files, props.enabled], () => {
    if (editing.value && (!props.enabled || props.draft.files[editing.value.index] !== editing.value.file)) editing.value = null;
});
const language = useLanguageStore();
const { text: uiText } = language;
const validation = useFieldValidation(() => props.draft.errors);
const bodyField = computed(() => props.legacy ? 'content' : 'body');
const uploading = computed(() => props.draft.state === 'uploading');
const retry = computed(() => ['failed', 'cancelled'].includes(props.draft.state));
const bodyLength = computed(() => messageBodyLength(props.draft.body));
const bodyTooLong = computed(() => bodyLength.value > messageBodyLimit);
const bodyErrors = computed(() => [
    ...(bodyTooLong.value ? [uiText('messages.send.bodyLimit', undefined, { limit: formatNumber(messageBodyLimit) })] : []),
    ...validation.messages(bodyField.value),
]);
const actionable = computed(() => props.enabled && !uploading.value && !bodyTooLong.value
    && props.draft.state !== 'invalid' && (bodyLength.value > 0 || props.draft.files.length > 0));
const progressText = computed(() => {
    if (!props.draft.files.length || props.draft.progress == null) return uiText('messages.send.sending');
    if (props.draft.progress === 100) return uiText('messages.send.confirming');
    return uiText('messages.send.uploading', undefined, { progress: formatNumber(props.draft.progress / 100, { style: 'percent' }, language.current) });
});
const attachmentDescriptions = computed(() => [
    'chat-attachment-rule',
    props.draft.fileError && 'chat-attachment-selection-error',
    props.draft.errors.attachments?.length && validation.id('attachments'),
    ...props.draft.files.map((_, index) => {
        const field = `attachments.${index}`;
        return validation.messages(field).length && validation.id(field);
    }),
].filter(Boolean).join(' '));

function enter(event) {
    if ((event.ctrlKey || event.metaKey) && event.key === 'Enter' && !event.isComposing && actionable.value) {
        event.preventDefault();
        emit('send');
    }
}

function removeFile(index) {
    emit('remove', index);
    document.getElementById('chat-message-body')?.focus();
}

function revealComposer(event) {
    if (event.target instanceof HTMLTextAreaElement) {
        event.currentTarget.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
    }
}
</script>

<template>
    <div class="chat-composer shrink-0 overflow-y-auto border-t border-subtle bg-surface p-3 sm:p-4" @focusin="revealComposer">
        <p v-if="unavailable && !uploading" role="status" class="mb-2 text-sm text-secondary">
            {{ blockedByMe ? uiText('messages.ui.you-blocked-this-contact') : uiText('messages.thread.composerUnavailable') }}
        </p>
        <p v-if="draft.error" class="mb-2 text-sm text-danger" role="alert">{{ draft.error }}</p>
        <UiForm :validation-route="validationRoute" :validation-values="{ [bodyField]: draft.body, attachments: draft.files }" class="space-y-2" data-test="chat-composer" @submit="actionable && emit('send')">
            <FormErrorSummary :errors="draft.errors" focus-on-error />
            <FormField icon="messages" id="chat-message-body" :name="bodyField" :label="uiText('editor.notificationMessage')"
                :loading="uploading" :disabled="!enabled" :error="bodyErrors">
                <FormTextarea :model-value="draft.body" :rows="2" :placeholder="uiText('messages.ui.write-a-message')"
                    @update:model-value="emit('body', $event)" @keydown="enter" />
            </FormField>
            <p v-if="draft.fileError" id="chat-attachment-selection-error" role="alert" class="text-sm wrap-anywhere text-danger">{{ draft.fileError }}</p>
            <ul v-if="draft.files.length" :aria-label="uiText('messages.ui.pending-attachments')" class="flex max-h-32 flex-wrap gap-2 overflow-auto">
                <li v-for="(file, index) in draft.files" :key="index" class="min-w-0 max-w-full rounded-md border border-subtle bg-canvas px-2 text-sm"
                    v-bind="validation.attrs(`attachments.${index}`)">
                    <div class="ui-row min-w-0">
                        <UiIcon name="attachment" class="shrink-0" />
                        <span class="min-w-0 wrap-anywhere">{{ file.name }} <small class="text-secondary">{{ fileSize(file.size) }}</small></span>
                        <InputActionButton v-if="canEditImage(file)" action="edit_image"
                            :label="uiText('components.inputActions.editImage') + ' ' + file.name"
                            :disabled="uploading || !enabled" @click="editing = { file, index }" />
                        <InputActionButton action="remove" :label="uiText('common.actions.removeNamed', undefined, { name: file.name })"
                            :disabled="uploading || !enabled" @click="removeFile(index)" />
                    </div>
                    <FormError :id="validation.id(`attachments.${index}`)" :messages="validation.messages(`attachments.${index}`)" />
                </li>
            </ul>
            <div v-if="uploading" class="space-y-1">
                <p id="chat-upload-status" class="text-sm text-secondary" role="status">{{ progressText }}</p>
                <UiProgress v-if="draft.files.length" :label="progressText" :value="draft.progress ?? undefined" size="sm" />
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div v-if="!legacy" class="relative min-w-0 flex-1 wrap-anywhere">
                    <FormFileUpload icon="file" id="chat-attachment-input" name="attachments" :accept="attachmentAccept" multiple picker
                        :disabled="!enabled" :loading="uploading"
                        :aria-invalid="draft.fileError || validation.messages('attachments').length ? 'true' : undefined"
                        :aria-describedby="attachmentDescriptions"
                        @pick="emit('files', $event)">
                        <template #trigger="{ id }">
                            <label :for="id" class="inline-flex min-h-11 items-center gap-2 rounded-md px-2 text-sm font-medium text-secondary peer-disabled:opacity-70 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary"
                                :class="{ 'cursor-pointer hover:bg-canvas': enabled && !uploading }">
                                <UiIcon name="attachment" size="button" /> {{ uiText('messages.ui.attach-files') }}
                            </label>
                        </template>
                    </FormFileUpload>
                    <p id="chat-attachment-rule" class="text-xs text-muted">{{ uiText('messages.attachments.requirements') }}</p>
                    <FormError :id="validation.id('attachments')" :messages="draft.errors.attachments" />
                </div>
                <UiButton icon="close" v-if="uploading" type="button" variant="secondary"
                    data-test="cancel-upload" @click="emit('cancel')">{{ uiText('messages.ui.cancel-sending') }}</UiButton>
                <UiButton v-else type="submit"
                    class="ml-auto"
                    :disabled="!actionable" :data-test="retry ? 'retry-message' : 'send-message'">
                    <UiIcon :name="retry ? 'refresh' : 'send'" size="button" />
                    {{ retry ? uiText('common.retry') : uiText('messages.ui.send') }}
                </UiButton>
            </div>
        </UiForm>
        <ImageEditor v-if="editing" :file="editing.file" :max-size="uploadLimits.each" @close="editing = null" @apply="applyImage" />
    </div>
</template>
