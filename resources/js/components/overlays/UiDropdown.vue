<script setup>
import { DropdownMenuContent, DropdownMenuRoot, DropdownMenuTrigger } from 'reka-ui';
import { useLanguageStore } from '@/stores/language';
import UiButton from '../ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiDropdownItem from './UiDropdownItem.vue';
import { useFloatingPanel } from './useFloatingPanel';

const props = defineProps({
    open: { type: Boolean, default: undefined },
    label: String,
    items: { type: Array, default: () => [] },
    placement: { type: String, default: 'bottom-end' },
    fitViewport: Boolean,
    focusChecked: Boolean,
    disabled: Boolean,
    readonly: Boolean,
});
const emit = defineEmits(['update:open', 'select']);
const language = useLanguageStore();
const { id, open, locked, triggerAttrs, position, setOpen, close, escape } = useFloatingPanel(props, emit, 'menu');
let entry;

// ArrowUp enters at the end. Clicking the language selector reveals the
// current locale, even when it is below the visible portion of the menu.
function onTriggerKeydown(event) {
    if (locked.value) return;
    if (event.key === 'ArrowUp') {
        event.preventDefault();
        entry = 'last';
        setOpen(true);
    } else if (event.key === 'ArrowDown') entry = 'first';
}

function focusOnOpen(event) {
    // Reka's focus scope surrounds the positioning wrapper. Only the inner
    // menu has overflow and can reveal a selection below the viewport.
    const panel = event.target.querySelector('[role="menu"]') ?? event.target;
    const items = [...panel.querySelectorAll('[role="menuitem"], [role="menuitemradio"]')]
        .filter((item) => !item.matches(':disabled, [aria-disabled="true"]'));
    const preferred = entry === 'last' ? items.at(-1)
        : !entry && props.focusChecked ? items.find((item) => item.getAttribute('aria-checked') === 'true') : undefined;
    entry = undefined;
    if (!items.length) return;
    event.preventDefault();
    (preferred ?? items[0]).focus({ preventScroll: props.fitViewport });
    if (props.fitViewport) requestAnimationFrame(() => revealFocusedItem(panel));
}

function revealFocusedItem(panel) {
    const item = document.activeElement;
    if (!item || !panel.contains(item)) return;
    const bounds = item.getBoundingClientRect();
    const top = panel.getBoundingClientRect().top + panel.clientTop;
    const bottom = top + panel.clientHeight;
    if (bounds.top < top) panel.scrollTop += bounds.top - top;
    else if (bounds.bottom > bottom) panel.scrollTop += bounds.bottom - bottom;
}

function select(item) {
    if (locked.value || item?.disabled) return;
    emit('select', item);
    close();
}
</script>

<template>
  <div class="ui-float-root">
    <DropdownMenuRoot :open="open" :modal="false" @update:open="setOpen">
      <DropdownMenuTrigger as-child :disabled="locked" @keydown="onTriggerKeydown">
        <slot name="trigger" :attrs="triggerAttrs" :open="open">
          <UiButton icon="more" v-bind="triggerAttrs" variant="secondary" :disabled="locked">{{ label ?? language.text('common.ui.actions') }}</UiButton>
        </slot>
      </DropdownMenuTrigger>
      <DropdownMenuContent :id="id" class="ui-float-panel ui-dropdown" :data-placement="placement"
        :data-fit-viewport="fitViewport || undefined" v-bind="position" loop @open-auto-focus="focusOnOpen" @escape-key-down="escape">
        <slot :select="select" :close="close" :disabled="locked">
          <UiDropdownItem v-for="item in items" :key="item.id ?? item.label" :label="item.label"
            :disabled="locked || item.disabled" :danger="item.danger" :checked="item.checked" @select="select(item)">
            <template #leading><UiIcon :name="item.icon ?? 'forward'" /></template>
          </UiDropdownItem>
        </slot>
      </DropdownMenuContent>
    </DropdownMenuRoot>
  </div>
</template>
