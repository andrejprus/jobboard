<script setup>
import { PopoverContent, PopoverRoot, PopoverTrigger } from 'reka-ui';
import { useLanguageStore } from '@/stores/language';
import UiButton from '../ui/UiButton.vue';
import { useFloatingPanel } from './useFloatingPanel';

const { text: t } = useLanguageStore();
const props = defineProps({
    open: { type: Boolean, default: undefined },
    label: String,
    placement: { type: String, default: 'bottom-start' },
    disabled: Boolean,
    readonly: Boolean,
});
const emit = defineEmits(['update:open']);
const { id, open, locked, triggerAttrs, position, setOpen, close, escape } = useFloatingPanel(props, emit, 'dialog');
</script>

<template>
  <div class="ui-float-root">
    <PopoverRoot :open="open" @update:open="setOpen">
      <PopoverTrigger as-child :disabled="locked">
        <slot name="trigger" :attrs="triggerAttrs" :open="open">
          <UiButton icon="view" v-bind="triggerAttrs" variant="secondary" :disabled="locked">{{ label ?? t('common.ui.details') }}</UiButton>
        </slot>
      </PopoverTrigger>
      <PopoverContent :id="id" class="ui-float-panel ui-popover" :data-placement="placement" v-bind="position" @escape-key-down="escape">
        <slot :close="close" />
      </PopoverContent>
    </PopoverRoot>
  </div>
</template>
