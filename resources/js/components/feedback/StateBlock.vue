<script setup>
import { computed } from 'vue';
import { useComponentCopy } from '../copy';
import StateIllustration from './StateIllustration.vue';
import UiButton from '../ui/UiButton.vue';
import UiLoadingState from './UiLoadingState.vue';
import UiAlert from './UiAlert.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({
    state: { type: String, default: 'empty', validator: (value) => ['loading', 'empty', 'error', 'offline', 'forbidden', 'not-found', 'partial', 'stale'].includes(value) },
    title: { type: String, default: '' },
    message: { type: String, default: '' },
    actionLabel: { type: String, default: '' },
    layout: { type: String, default: 'panel' },
});

defineEmits(['action']);

const defaults = useComponentCopy();
const { text: t } = useLanguageStore();
const headings = {
    offline: 'components.states.offline',
    forbidden: 'errors.workspaceUnavailable',
    'not-found': 'errors.notFound.title',
    partial: 'components.states.partial',
    stale: 'components.states.stale',
};
const heading = computed(() => props.title || (headings[props.state]
    ? t(headings[props.state])
    : { loading: defaults.value.loading, empty: defaults.value.emptyTitle, error: defaults.value.errorTitle }[props.state]));
const failed = computed(() => ['error', 'offline', 'forbidden', 'not-found'].includes(props.state));
const hasAction = computed(() => props.actionLabel && !['forbidden', 'not-found'].includes(props.state));
</script>

<template>
  <UiLoadingState v-if="state === 'loading'" :label="heading" :layout="layout" :data-state="state" data-test="state-block">
    <template v-if="$slots.skeleton" #skeleton><slot name="skeleton" /></template>
  </UiLoadingState>
  <UiAlert v-else-if="state === 'stale' || state === 'partial'" variant="warning" :title="heading" announce :data-state="state" data-test="state-block">
    <slot>{{ message }}</slot>
    <template v-if="$slots.action || actionLabel" #actions>
      <slot name="action"><UiButton icon="refresh" class="mt-2" variant="secondary" size="sm" data-test="state-action" @click="$emit('action')">{{ actionLabel }}</UiButton></slot>
    </template>
  </UiAlert>
  <div v-else
    class="rounded-lg border border-dashed border-control bg-surface px-6 py-10 text-center"
    :class="{ 'border-danger-line bg-danger-surface': failed }"
    :role="failed ? 'alert' : undefined"
    :data-state="state"
    data-test="state-block"
  >
    <StateIllustration :state="state" />
    <p class="text-sm font-semibold" :class="failed ? 'text-danger' : 'text-strong'" data-test="state-title">{{ heading }}</p>
    <div v-if="$slots.default || message" class="mx-auto mt-1 max-w-md text-sm" :class="failed ? 'text-danger' : 'text-secondary'" data-test="state-message">
      <slot>{{ message }}</slot>
    </div>
    <div v-if="$slots.action || hasAction" class="mt-4">
      <slot name="action">
        <UiButton icon="refresh" variant="secondary" size="sm" data-test="state-action" @click="$emit('action')">{{ actionLabel }}</UiButton>
      </slot>
    </div>
  </div>
</template>
