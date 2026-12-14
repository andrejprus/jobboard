<script setup>
import { computed, nextTick, watch } from 'vue';
import {
    AlertDialogContent, AlertDialogDescription, AlertDialogRoot, AlertDialogTitle,
    DialogContent, DialogDescription, DialogRoot, DialogTitle,
} from 'reka-ui';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '../ui/UiIconButton.vue';
import { focusableIn } from '@/composables/useDisclosure';

const props = defineProps({
    open: Boolean,
    editorIcon: String,
    titleIcon: String,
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

const parts = computed(() => props.role === 'alertdialog' ? {
    Root: AlertDialogRoot, Content: AlertDialogContent,
    Title: AlertDialogTitle, Description: AlertDialogDescription,
} : {
    Root: DialogRoot, Content: DialogContent,
    Title: DialogTitle, Description: DialogDescription,
});

// Retain the browser's top layer and ::backdrop. Reka manages the focus scope,
// nested layers and return target even when the opener lives outside this component.
let surface;
let origin;
let adjacent;

function show(event) {
    event.preventDefault();
    const dialog = event.target;
    if (!props.open || !dialog.isConnected) return;
    if (props.role === 'alertdialog') {
        surface = dialog;
        origin = document.activeElement;
        const row = origin?.closest('tr, [role="row"], li, article');
        adjacent = row?.nextElementSibling ?? row?.previousElementSibling;
    }
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');

    const preferred = dialog.querySelector('[data-autofocus]:not(:disabled), [autofocus]:not(:disabled)');
    (preferred ?? focusableIn(dialog)[0] ?? dialog.querySelector('.ui-dialog-panel')).focus();
}

// Disabling both buttons while saving can move focus to the document body.
// On failure return to the safe choice, without moving focus out of a field.
watch(() => props.busy, (busy) => {
    if (busy || !surface?.open) return;
    if (document.activeElement === document.body || document.activeElement === surface) {
        surface.querySelector('[data-autofocus]')?.focus({ preventScroll: true });
    }
}, { flush: 'post' });

function close(event) {
    event.target.close?.();
    if (event.target !== surface) return;
    const trigger = origin;
    const row = adjacent;
    surface = origin = adjacent = undefined;
    // Reka handles the usual return. Deleting a record may remove its opener.
    nextTick(() => {
        if (document.activeElement !== document.body) return;
        const parent = Array.from(document.querySelectorAll('dialog[open]')).at(-1);
        const replacement = row?.isConnected && focusableIn(row)[0];
        const target = trigger?.isConnected && trigger !== document.body && !trigger.matches(':disabled') && trigger;
        (target || replacement || parent?.querySelector('.ui-dialog-panel') || document.getElementById('main'))?.focus({ preventScroll: true });
    });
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
  <parts.Root v-if="open" :open="open">
    <Teleport to="body">
      <parts.Content as-child @open-auto-focus="show" @close-auto-focus="close"
        @escape-key-down="escape" @pointer-down-outside.prevent>
        <dialog class="ui-dialog" :role="role" :data-editor="editorIcon || undefined" :data-size="size"
          :data-placement="placement" :data-scrollable="scrollable || undefined" :tabindex="undefined"
          aria-modal="true" :aria-busy="busy || undefined" v-bind="description ? {} : { 'aria-describedby': undefined }"
          @click.self="closeOnBackdrop && requestClose('backdrop')" @cancel="escape">
          <div class="ui-dialog-panel" tabindex="-1">
            <parts.Title v-if="!title || $slots.header" as="span" class="sr-only">{{ title || label || t('components.dialog.label') }}</parts.Title>
            <header v-if="title || description || showClose || $slots.header" class="ui-dialog-header">
              <div>
                <slot name="header">
                  <parts.Title v-if="title">
                    <UiIcon v-if="titleIcon || editorIcon" :name="titleIcon || editorIcon" size="navigation" decorative />
                    <span>{{ title }}</span>
                  </parts.Title>
                </slot>
                <parts.Description v-if="description">{{ description }}</parts.Description>
              </div>
              <UiIconButton v-if="showClose" :label="closeLabel ?? t('components.dialog.close')" variant="ghost" size="sm" :disabled="busy" @click="requestClose('button')">
                <UiIcon name="close" size="button" />
              </UiIconButton>
            </header>
            <div class="ui-dialog-body"><slot :close="requestClose" /></div>
            <footer v-if="$slots.footer" class="ui-dialog-footer"><slot name="footer" :close="requestClose" /></footer>
          </div>
        </dialog>
      </parts.Content>
    </Teleport>
  </parts.Root>
</template>
