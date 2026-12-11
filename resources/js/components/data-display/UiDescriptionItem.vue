<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';

defineProps<{
    label: string;
    icon: IconName;
    termClass?: string;
    valueClass?: string;
}>();
</script>

<template>
    <div>
        <dt :class="termClass"><UiIcon :name="icon" class="me-1" decorative /> {{ label }}</dt>
        <dd :class="valueClass"><slot /></dd>
    </div>
</template>
