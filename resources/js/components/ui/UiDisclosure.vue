<script setup lang="ts">
import UiIcon from '../icons/UiIcon.vue';
import type { IconName } from '../icons/registry';

defineProps<{
    icon?: IconName;
    summary: string;
    summaryClass?: string;
}>();
</script>

<template>
    <details :class="{ 'ui-editor-section': icon }">
        <summary :class="summaryClass ?? 'cursor-pointer font-semibold text-strong'">
            <UiIcon v-if="icon" :name="icon" decorative size="navigation" />
            <slot name="summary">{{ summary }}</slot>
            <UiIcon v-if="icon" class="ui-disclosure-chevron" name="lucide:chevron-down" decorative />
        </summary>
        <slot />
    </details>
</template>
