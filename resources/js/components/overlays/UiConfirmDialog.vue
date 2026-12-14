<script setup>
import { nextTick, watch } from 'vue';
import { AlertDialogAction, AlertDialogCancel } from 'reka-ui';
import UiAlert from '../feedback/UiAlert.vue';
import { useLanguageStore } from '@/stores/language';
import UiModal from './UiModal.vue';
import UiButton from '../ui/UiButton.vue';

const { text: t } = useLanguageStore();
const props = defineProps({
    open: Boolean,
    title: { type: String, required: true },
    description: { type: String, default: '' },
    confirmLabel: String,
    confirmIcon: { type: String, default: 'confirm' },
    error: String,
    cancelLabel: String,
    variant: { type: String, default: 'danger' },
    loading: Boolean,
    disabled: Boolean,
    closeOnConfirm: { type: Boolean, default: true },
});
const emit = defineEmits(['update:open', 'confirm', 'cancel']);

// The parent controls open. Reka's close request from Action must not dismiss
// a pending operation. Block a second activation even before props update.
let deciding = false;
watch(() => props.open, () => { deciding = false; });

function cancel(reason) {
    if (!props.open || deciding || props.loading) return;
    deciding = true;
    emit('update:open', false);
    emit('cancel', reason);
}

function confirm() {
    if (!props.open || deciding || props.loading || props.disabled) return;
    deciding = true;
    emit('confirm');
    if (props.closeOnConfirm) emit('update:open', false);
    else nextTick(() => { deciding = false; });
}
</script>

<template>
  <UiModal :open="open" :title="title" :description="description" :busy="loading" size="sm" role="alertdialog"
    :title-icon="variant === 'danger' ? 'warning' : 'info'" :close-on-backdrop="false" :show-close="false" @close="cancel">
    <slot />
    <UiAlert v-if="error" announce variant="danger" :message="error" />
    <template #footer>
      <AlertDialogCancel as-child>
        <UiButton icon="close" variant="secondary" :disabled="loading" data-autofocus @click="cancel('button')">{{ cancelLabel ?? t('editor.cancel') }}</UiButton>
      </AlertDialogCancel>
      <AlertDialogAction as-child>
        <UiButton :icon="confirmIcon" :variant="variant" :loading="loading" :disabled="disabled" @click="confirm">{{ confirmLabel ?? t('offers.confirm') }}</UiButton>
      </AlertDialogAction>
    </template>
  </UiModal>
</template>
