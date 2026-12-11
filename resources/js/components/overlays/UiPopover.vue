<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, useId } from 'vue';
import UiButton from '../ui/UiButton.vue';
import { useFloatingState } from '../../composables/useFloatingOverlay';

const { text: t } = useLanguageStore();
const props = defineProps({
    open: { type: Boolean, default: undefined },
    label: String,
    placement: { type: String, default: 'bottom-start' },
    disabled: Boolean,
    readonly: Boolean,
});
const emit = defineEmits(['update:open']);
const id = useId();
const { open, root, trigger, set } = useFloatingState(props, emit);
const triggerAttrs = computed(() => ({ 'aria-expanded': open.value, 'aria-controls': id, onClick: () => set(!open.value) }));
</script>

<template>
  <div ref="root" class="ui-float-root">
    <span ref="trigger">
      <slot name="trigger" :attrs="triggerAttrs" :open="open"><UiButton icon="view" v-bind="triggerAttrs" variant="secondary" :disabled="disabled || readonly">{{ label ?? t('common.ui.details') }}</UiButton></slot>
    </span>
    <div v-if="open" :id="id" class="ui-float-panel ui-popover" :data-placement="placement">
      <slot :close="() => set(false, true)" />
    </div>
  </div>
</template>
