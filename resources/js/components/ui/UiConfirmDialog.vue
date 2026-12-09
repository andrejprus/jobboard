<script setup>
import UiModal from './UiModal.vue';
import UiButton from './UiButton.vue';

const props = defineProps({
    open: Boolean,
    title: { type: String, required: true },
    description: { type: String, default: '' },
    confirmLabel: { type: String, default: 'Confirm' },
    cancelLabel: { type: String, default: 'Cancel' },
    variant: { type: String, default: 'danger' },
    loading: Boolean,
    disabled: Boolean,
    closeOnConfirm: { type: Boolean, default: true },
});
const emit = defineEmits(['update:open', 'confirm', 'cancel']);

function cancel(reason) {
    emit('update:open', false);
    emit('cancel', reason);
}

function confirm() {
    if (props.loading || props.disabled) return;
    emit('confirm');
    if (props.closeOnConfirm) emit('update:open', false);
}
</script>

<template>
  <UiModal :open="open" :title="title" :description="description" :busy="loading" size="sm" role="alertdialog"
    :close-on-backdrop="false" :show-close="false" @close="cancel">
    <slot />
    <template #footer>
      <UiButton variant="secondary" :disabled="loading" data-autofocus @click="cancel('button')">{{ cancelLabel }}</UiButton>
      <UiButton :variant="variant" :loading="loading" :disabled="disabled" @click="confirm">{{ confirmLabel }}</UiButton>
    </template>
  </UiModal>
</template>
