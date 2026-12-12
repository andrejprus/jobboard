<script setup lang="ts">
import { computed } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconSize } from '@/components/icons/sizes';
import { fileIconName } from './fileIconName';

const props = defineProps<{
    mime?: string | null;
    filename?: string | null;
    extension?: string | null;
    size?: IconSize;
    label?: string;
    title?: string;
    stroke?: number;
    disabled?: boolean;
    loading?: boolean;
}>();
const icon = computed(() => fileIconName(props.mime, props.filename, props.extension));
</script>

<template>
  <UiIcon :name="icon" :size="size" :stroke="stroke" :disabled="disabled" :loading="loading"
    :label="label" :title="title" :decorative="!label && !title" />
</template>
