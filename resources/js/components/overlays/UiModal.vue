<script setup>
import { useLanguageStore } from '@/stores/language';
import { nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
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
const dialog = ref(null);
const id = useId();
const { text: t } = useLanguageStore();
let restore = null;

async function show() {
    restore = document.activeElement;
    await nextTick();
    const element = dialog.value;
    if (!props.open || !element || element.open) return;
    if (typeof element.showModal === 'function') element.showModal();
    else element.setAttribute('open', '');

    const target = element.querySelector('[data-autofocus], [autofocus]') ?? focusableIn(element)[0] ?? element.firstElementChild;
    target.focus();
}

function restoreFocus() {
    if (restore instanceof HTMLElement && restore.isConnected) restore.focus({ preventScroll: true });
    restore = null;
}

function requestClose(reason) {
    if (props.busy) return;
    emit('update:open', false);
    emit('close', reason);
}

function keydown(event) {
    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        if (props.closeOnEscape) requestClose('escape');
        return;
    }
    if (event.key !== 'Tab') return;

    const first = focusableIn(event.currentTarget);
    const target = event.shiftKey && [first[0], event.currentTarget].includes(document.activeElement)
        ? first.at(-1)
        : !event.shiftKey && document.activeElement === first.at(-1) ? first[0] : null;
    if (target || first.length === 0) {
        event.preventDefault();
        (target ?? event.currentTarget.firstElementChild).focus();
    }
}

function dismissOnBackdrop(event) {
    if (props.closeOnBackdrop && event.target === event.currentTarget) requestClose('backdrop');
}

watch(() => props.open, async (open) => {
    if (open) await show();
    else {
        const element = dialog.value;
        if (element?.open && typeof element.close === 'function') element.close();
        await nextTick();
        if (!props.open) restoreFocus();
    }
});
onMounted(() => { if (props.open) show(); });
onBeforeUnmount(() => {
    if (dialog.value?.open && typeof dialog.value.close === 'function') dialog.value.close();
    restoreFocus();
});
</script>

<template>
  <Teleport to="body">
    <dialog v-if="open" ref="dialog" class="ui-dialog" :role="role" :data-editor="editorIcon || undefined" :data-size="size" :data-placement="placement" :data-scrollable="scrollable || undefined"
      aria-modal="true" :aria-labelledby="title ? id + '-title' : undefined" :aria-label="title ? undefined : label ?? t('components.dialog.label')"
      :aria-describedby="description ? id + '-description' : undefined" :aria-busy="busy || undefined"
      @click="dismissOnBackdrop" @keydown="keydown" @cancel.prevent="closeOnEscape && requestClose('escape')">
      <div class="ui-dialog-panel" tabindex="-1">
        <header v-if="title || description || showClose || $slots.header" class="ui-dialog-header">
          <div>
            <h2 v-if="$slots.header && title" :id="id + '-title'" class="sr-only">{{ title }}</h2>
            <slot name="header">
              <h2 v-if="title" :id="id + '-title'">
                <UiIcon v-if="editorIcon" :name="editorIcon" size="navigation" decorative />
                <span>{{ title }}</span>
              </h2>
            </slot>
            <p v-if="description" :id="id + '-description'">{{ description }}</p>
          </div>
          <UiIconButton v-if="showClose" :label="closeLabel ?? t('components.dialog.close')" variant="ghost" size="sm" :disabled="busy" @click="requestClose('button')">
            <UiIcon name="close" size="button" />
          </UiIconButton>
        </header>
        <div class="ui-dialog-body"><slot :close="requestClose" /></div>
        <footer v-if="$slots.footer" class="ui-dialog-footer"><slot name="footer" :close="requestClose" /></footer>
      </div>
    </dialog>
  </Teleport>
</template>
