<script setup>
import { computed, nextTick, ref, useId } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiButton from '../ui/UiButton.vue';
import UiDropdownItem from './UiDropdownItem.vue';
import { useFloatingState } from '../../composables/useFloatingOverlay';

const props = defineProps({
    open: { type: Boolean, default: undefined },
    label: String,
    items: { type: Array, default: () => [] },
    placement: { type: String, default: 'bottom-end' },
    disabled: Boolean,
    readonly: Boolean,
});
const emit = defineEmits(['update:open', 'select']);
const id = useId();
const triggerId = useId();
const language = useLanguageStore();
const menu = ref(null);
const { open, root, trigger, set } = useFloatingState(props, emit);
const locked = computed(() => props.disabled || props.readonly);

const menuItems = () => [...(menu.value?.querySelectorAll('[role="menuitem"]:not([disabled])') ?? [])]
    .filter((item) => item.getAttribute('aria-disabled') !== 'true');

function reveal(last = false) {
    if (locked.value) return;
    set(true);
    nextTick(() => {
        const elements = menuItems();
        (last ? elements.at(-1) : elements[0])?.focus();
    });
}

const triggerAttrs = computed(() => ({
    id: triggerId,
    'aria-haspopup': 'menu',
    'aria-controls': id,
    'aria-expanded': open.value,
    'aria-disabled': locked.value || undefined,
    onClick: () => open.value ? set(false, true) : reveal(),
    onKeydown: (event) => {
        if (!locked.value && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            reveal(event.key === 'ArrowUp');
        }
    },
}));

function keydown(event) {
    const elements = menuItems();
    const index = elements.indexOf(document.activeElement);
    const first = elements[0];
    const last = elements.at(-1);
    const target = {
        ArrowDown: index < elements.length - 1 ? elements[index + 1] : first,
        ArrowUp: index > 0 ? elements[index - 1] : last,
        Home: first,
        End: last,
    }[event.key];
    if (target) {
        event.preventDefault();
        target.focus();
    } else if (event.key.length === 1 && /[\p{L}\p{N}]/u.test(event.key)) {
        const ordered = [...elements.slice(index + 1), ...elements.slice(0, index + 1)];
        const next = ordered.find((item) => item.textContent.trim().toLocaleLowerCase().startsWith(event.key.toLocaleLowerCase()));
        if (next) {
            event.preventDefault();
            next.focus();
        }
    }
}

function select(item) {
    if (locked.value || item?.disabled) return;
    emit('select', item);
    set(false, true);
}
</script>

<template>
  <div ref="root" class="ui-float-root">
    <span ref="trigger">
      <slot name="trigger" :attrs="triggerAttrs" :open="open"><UiButton v-bind="triggerAttrs" variant="secondary" :disabled="locked">{{ label ?? language.text('common.ui.actions') }}</UiButton></slot>
    </span>
    <div v-if="open" :id="id" ref="menu" class="ui-float-panel ui-dropdown" :data-placement="placement" role="menu" :aria-labelledby="triggerId" @keydown="keydown">
      <slot :select="select" :close="() => set(false, true)" :disabled="locked">
        <UiDropdownItem v-for="item in items" :key="item.id ?? item.label" :label="item.label" :disabled="locked || item.disabled" :danger="item.danger"
          @select="select(item)" />
      </slot>
    </div>
  </div>
</template>
