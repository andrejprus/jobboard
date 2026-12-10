<script setup>
import { computed, ref, useId, watch } from 'vue';
import { autoUpdate, computePosition, flip, offset, shift } from '@floating-ui/dom';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({
    text: { type: String, default: '' },
    label: String,
    placement: { type: String, default: 'top' },
    disabled: Boolean,
});
const id = useId();
const language = useLanguageStore();
const anchor = ref(null);
const panel = ref(null);
const hovered = ref(false);
const focused = ref(false);
const escaped = ref(false);
const visible = computed(() => !props.disabled && !escaped.value && (hovered.value || focused.value));

function reveal() {
    escaped.value = false;
}

function dismiss(event) {
    if (event.key !== 'Escape' || !visible.value) return;
    event.preventDefault();
    event.stopPropagation();
    escaped.value = true;
}

watch(visible, (shown, _, onCleanup) => {
    if (!shown) return;
    document.addEventListener('keydown', dismiss, true);
    onCleanup(() => document.removeEventListener('keydown', dismiss, true));
}, { flush: 'sync' });

watch([visible, () => props.placement], ([shown, placement], _, onCleanup) => {
    const root = anchor.value;
    const tooltip = panel.value;
    if (!shown || !root || !tooltip) return;

    // Keep an eight-pixel gap at the default font size, matching the pointer bridge in CSS.
    const gap = Number.parseFloat(getComputedStyle(document.documentElement).fontSize) / 2;
    let active = true;
    const stop = autoUpdate(root, tooltip, async () => {
        const position = await computePosition(root, tooltip, {
            placement,
            strategy: 'fixed',
            middleware: [offset(gap), flip({ padding: gap }), shift({ padding: gap })],
        });
        if (!active) return;
        tooltip.style.setProperty('--ui-tooltip-x', `${position.x}px`);
        tooltip.style.setProperty('--ui-tooltip-y', `${position.y}px`);
        tooltip.dataset.position = position.placement.split('-')[0];
    });

    onCleanup(() => {
        active = false;
        stop();
        delete tooltip.dataset.position;
    });
}, { flush: 'post' });
</script>

<template>
  <span ref="anchor" class="ui-float-root" @mouseenter="reveal(); hovered = true" @mouseleave="hovered = false"
    @focusin="reveal(); focused = true" @focusout="focused = false">
    <slot :described-by="id" :attrs="{ 'aria-describedby': disabled ? undefined : id }">
      <button type="button" class="ui-tooltip-anchor" :aria-label="label ?? language.text('common.ui.details')" :aria-describedby="disabled ? undefined : id" :disabled="disabled">
        <UiIcon name="info" size="button" />
      </button>
    </slot>
    <span v-show="visible" :id="id" ref="panel" class="ui-tooltip" role="tooltip">
      <slot name="content">{{ text }}</slot>
    </span>
  </span>
</template>
