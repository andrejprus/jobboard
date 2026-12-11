<script setup>
import { computed, nextTick, ref, useId, watchPostEffect } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiButton from '../ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiDropdownItem from './UiDropdownItem.vue';
import { useFloatingState } from '../../composables/useFloatingOverlay';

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
const id = useId();
const triggerId = useId();
const language = useLanguageStore();
const menu = ref(null);
const positioned = ref(false);
const { open, root, trigger, set } = useFloatingState(props, emit);
const locked = computed(() => props.disabled || props.readonly);

const menuItems = () => [...(menu.value?.querySelectorAll('[role="menuitem"], [role="menuitemradio"]') ?? [])]
    .filter((item) => !item.hasAttribute('disabled') && item.getAttribute('aria-disabled') !== 'true');

function showFocusedItem(panel) {
    const item = document.activeElement;
    if (!item || !panel.contains(item)) return;
    const bounds = item.getBoundingClientRect();
    const top = panel.getBoundingClientRect().top + panel.clientTop;
    const bottom = top + panel.clientHeight;
    if (bounds.top < top) panel.scrollTop += bounds.top - top;
    else if (bounds.bottom > bottom) panel.scrollTop += bounds.bottom - bottom;
}

watchPostEffect((onCleanup) => {
    const anchor = trigger.value?.firstElementChild;
    const panel = menu.value;
    const placement = props.placement;
    if (!props.fitViewport || !anchor || !panel) return;

    let active = true;
    let stop;
    onCleanup(() => {
        active = false;
        stop?.();
        positioned.value = false;
        panel.style.removeProperty('left');
        panel.style.removeProperty('top');
        panel.style.removeProperty('max-height');
    });

    import('@floating-ui/dom').then(({ autoUpdate, computePosition, flip, offset, shift, size }) => {
        if (!active) return;

        const padding = 8;
        stop = autoUpdate(anchor, panel, async () => {
            const { x, y } = await computePosition(anchor, panel, {
                placement,
                strategy: 'fixed',
                middleware: [
                    offset(padding),
                    flip({ padding }),
                    shift({ padding, crossAxis: true }),
                    size({ padding, apply({ availableHeight }) {
                        if (active) panel.style.maxHeight = `${Math.max(0, availableHeight)}px`;
                    } }),
                ],
            });
            if (!active) return;
            Object.assign(panel.style, { left: `${x}px`, top: `${y}px` });
            const revealFocusedItem = props.focusChecked && !positioned.value;
            positioned.value = true;
            if (revealFocusedItem) {
                await nextTick();
                if (active) showFocusedItem(panel);
            }
        });
    }, () => {
        // Keep the CSS anchor usable when the positioning chunk is unavailable.
    });
});

function reveal(position) {
    if (locked.value) return;
    set(true);
    nextTick(() => {
        const elements = menuItems();
        const preferred = position === 'last' ? elements.at(-1)
            : position === 'checked' ? elements.find((item) => item.getAttribute('aria-checked') === 'true') : undefined;
        (preferred ?? elements[0])?.focus({ preventScroll: props.fitViewport });
    });
}

const triggerAttrs = computed(() => ({
    id: triggerId,
    'aria-haspopup': 'menu',
    'aria-controls': id,
    'aria-expanded': open.value,
    'aria-disabled': locked.value || undefined,
    onClick: () => open.value ? set(false, true) : reveal(props.focusChecked ? 'checked' : 'first'),
    onKeydown: (event) => {
        if (!locked.value && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            reveal(event.key === 'ArrowUp' ? 'last' : 'first');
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
      <slot name="trigger" :attrs="triggerAttrs" :open="open"><UiButton icon="more" v-bind="triggerAttrs" variant="secondary" :disabled="locked">{{ label ?? language.text('common.ui.actions') }}</UiButton></slot>
    </span>
    <div v-if="open" :id="id" ref="menu" class="ui-float-panel ui-dropdown" :data-placement="placement"
      :data-fit-viewport="positioned || undefined"
      role="menu" :aria-labelledby="triggerId" @keydown="keydown">
      <slot :select="select" :close="() => set(false, true)" :disabled="locked">
        <UiDropdownItem v-for="item in items" :key="item.id ?? item.label" :label="item.label" :disabled="locked || item.disabled" :danger="item.danger" :checked="item.checked"
          @select="select(item)">
          <template #leading><UiIcon :name="item.icon ?? 'forward'" /></template>
        </UiDropdownItem>
      </slot>
    </div>
  </div>
</template>
