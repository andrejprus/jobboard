<script setup lang="ts">
import type { IconName } from '@/components/icons/registry';
import UiIcon from '../icons/UiIcon.vue';

defineProps<{
    legend?: string;
    icon?: IconName;
    legendClass?: string;
}>();
</script>

<template>
    <fieldset class="form-group">
        <legend v-if="legend || $slots.legend" :class="legendClass">
            <UiIcon v-if="icon" :name="icon" class="me-1" decorative />
            <slot name="legend">{{ legend }}</slot>
        </legend>
        <slot />
    </fieldset>
</template>
