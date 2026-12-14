<script setup lang="ts">
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{
    to: RouteLocationRaw;
    icon?: IconName;
    label?: string;
    truncate?: boolean;
}>();
</script>

<template>
    <RouterLink :to="to">
        <slot>
            <UiIcon v-if="icon" :name="icon" size="navigation" />
            <span v-if="label" :class="truncate ? 'truncate' : 'min-w-0 wrap-anywhere'">{{ label }}</span>
        </slot>
    </RouterLink>
</template>
