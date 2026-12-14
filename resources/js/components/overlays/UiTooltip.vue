<script setup>
import { autoUpdate, computePosition, flip, offset, shift } from '@floating-ui/dom';
import { injectTooltipProviderContext, Slot, TooltipProvider, TooltipRoot, TooltipTrigger } from 'reka-ui';
import UiButton from '@/components/ui/UiButton.vue';
import { computed, ref, useId, watch } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({
    text: { type: String, default: '' },
    label: String,
    placement: { type: String, default: 'top' },
    disabled: Boolean,
});
const id = useId();
// The component can be mounted on its own by the component gallery.
const Provider = injectTooltipProviderContext(null) ? Slot : TooltipProvider;
const language = useLanguageStore();
const anchor = ref(null);
const panel = ref(null);
const hovered = ref(false);
const focused = ref(false);
const visible = computed(() => !props.disabled && (hovered.value || focused.value));

function dismiss(event) {
    if (event.key !== 'Escape' || !visible.value) return;
    hovered.value = false;
    focused.value = false;
    // A hovered action must not consume the key intended for the expanded field.
    if (event.target instanceof Element && event.target.matches('[role="combobox"][aria-expanded="true"]')) return;
    event.preventDefault();
    event.stopPropagation();
}

watch(() => props.disabled, (disabled) => {
    if (disabled) hovered.value = focused.value = false;
});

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
    const gap = Number.parseFloat(getComputedStyle(document.documentElement).fontSize) / 2 || 8;
    let active = true;
    tooltip.dataset.positioning = '';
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
        delete tooltip.dataset.positioning;
    });
    onCleanup(() => {
        active = false;
        stop();
        delete tooltip.dataset.positioning;
        delete tooltip.dataset.position;
        tooltip.style.removeProperty('--ui-tooltip-x');
        tooltip.style.removeProperty('--ui-tooltip-y');
    });
}, { flush: 'post' });
</script>

<template>
  <component :is="Provider">
    <TooltipRoot :open="visible" :disabled="disabled" disable-hoverable-content @update:open="hovered = !disabled && $event">
      <TooltipTrigger as-child>
        <!-- The pointer bridge and the visible description belong to the same hover target.
             Keep one role and a stable id for field actions with custom aria-describedby. -->
        <span ref="anchor" class="ui-float-root" @focusin="focused = !disabled" @focusout="focused = false">
          <slot :described-by="id" :attrs="{ 'aria-describedby': disabled ? undefined : id }">
            <UiButton unstyled type="button" class="ui-tooltip-anchor" :aria-label="label ?? language.text('common.ui.details')" :aria-describedby="disabled ? undefined : id" :disabled="disabled">
              <UiIcon name="info" size="button" />
            </UiButton>
          </slot>
          <span v-show="visible" :id="id" ref="panel" class="ui-tooltip" :data-placement="placement" role="tooltip">
            <slot name="content">{{ text }}</slot>
          </span>
        </span>
      </TooltipTrigger>
    </TooltipRoot>
  </component>
</template>
