<script setup>
import { DialogContent, DialogDescription, DialogRoot, DialogTitle } from 'reka-ui';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '../ui/UiIconButton.vue';
import { focusableIn } from '@/composables/useDisclosure';

const props = defineProps({
    open: Boolean,
    editorIcon: String,
    title: { type: String, default: '' },
    description: { type: String, default: '' },
    label: String,
    closeLabel: String,
    size: { type: String, default: 'md' },
    placement: { type: String, default: 'center' },
    role: { type: String, default: 'dialog' },
    closeOnEscape: { type: Boolean, default: true },
    closeOnBackdrop: { type: Boolean, default: true },
    showClose: { type: Boolean, default: true },
    scrollable: Boolean,
    busy: Boolean,
});
const emit = defineEmits(['update:open', 'close']);
const { text: t } = useLanguageStore();

// Retain the browser's top layer and ::backdrop. Reka manages the focus scope,
// nested layers and return target even when the opener lives outside this component.
function show(event) {
    event.preventDefault();
    const dialog = event.target;
    if (!props.open || !dialog.isConnected) return;
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');

    const preferred = dialog.querySelector('[data-autofocus]:not(:disabled), [autofocus]:not(:disabled)');
    (preferred ?? focusableIn(dialog)[0] ?? dialog.querySelector('.ui-dialog-panel')).focus();
}

function requestClose(reason) {
    if (props.busy) return;
    emit('update:open', false);
    emit('close', reason);
}

function escape(event) {
    if (event.defaultPrevented) return;
    event.preventDefault();
    if (props.closeOnEscape && !event.isComposing) requestClose('escape');
}
</script>

<template>
  <DialogRoot v-if="open" :open="open">
    <Teleport to="body">
      <DialogContent as-child @open-auto-focus="show" @close-auto-focus="$event.target.close?.()"
        @escape-key-down="escape" @pointer-down-outside.prevent>
        <dialog class="ui-dialog" :role="role" :data-editor="editorIcon || undefined" :data-size="size"
          :data-placement="placement" :data-scrollable="scrollable || undefined" :tabindex="undefined"
          aria-modal="true" :aria-busy="busy || undefined" v-bind="description ? {} : { 'aria-describedby': undefined }"
          @click.self="closeOnBackdrop && requestClose('backdrop')" @cancel="escape">
          <div class="ui-dialog-panel" tabindex="-1">
            <DialogTitle v-if="!title || $slots.header" as="span" class="sr-only">{{ title || label || t('components.dialog.label') }}</DialogTitle>
            <header v-if="title || description || showClose || $slots.header" class="ui-dialog-header">
              <div>
                <slot name="header">
                  <DialogTitle v-if="title">
                    <UiIcon v-if="editorIcon" :name="editorIcon" size="navigation" decorative />
                    <span>{{ title }}</span>
                  </DialogTitle>
                </slot>
                <DialogDescription v-if="description">{{ description }}</DialogDescription>
              </div>
              <UiIconButton v-if="showClose" :label="closeLabel ?? t('components.dialog.close')" variant="ghost" size="sm" :disabled="busy" @click="requestClose('button')">
                <UiIcon name="close" size="button" />
              </UiIconButton>
            </header>
            <div class="ui-dialog-body"><slot :close="requestClose" /></div>
            <footer v-if="$slots.footer" class="ui-dialog-footer"><slot name="footer" :close="requestClose" /></footer>
          </div>
        </dialog>
      </DialogContent>
    </Teleport>
  </DialogRoot>
</template>
