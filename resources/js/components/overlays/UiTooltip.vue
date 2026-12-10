<script setup>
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
const language = useLanguageStore();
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
</script>

<template>
  <span class="ui-float-root" @mouseenter="reveal(); hovered = true" @mouseleave="hovered = false"
    @focusin="reveal(); focused = true" @focusout="focused = false">
    <slot :described-by="id" :attrs="{ 'aria-describedby': disabled ? undefined : id }">
      <button type="button" class="ui-tooltip-anchor" :aria-label="label ?? language.text('common.ui.details')" :aria-describedby="disabled ? undefined : id" :disabled="disabled">
        <UiIcon name="info" size="button" />
      </button>
    </slot>
    <span v-show="visible" :id="id" class="ui-tooltip" role="tooltip" :data-placement="placement">
      <slot name="content">{{ text }}</slot>
    </span>
  </span>
</template>
