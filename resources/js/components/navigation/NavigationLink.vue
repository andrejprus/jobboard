<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{
    to: RouteLocationRaw;
    icon: IconName;
    label: string;
    truncate?: boolean;
}>();
</script>

<template>
    <RouterLink :to="to">
        <UiIcon :name="icon" size="navigation" />
        <span :class="truncate ? 'truncate' : 'min-w-0 wrap-anywhere'">{{ label }}</span>
    </RouterLink>
</template>
