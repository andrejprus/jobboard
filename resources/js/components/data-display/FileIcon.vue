<script setup lang="ts">
import { computed } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { fileIconName } from './fileIconName';

const props = defineProps<{ mime?: string | null; filename?: string | null; extension?: string | null }>();
const icon = computed(() => fileIconName(props.mime, props.filename, props.extension));
</script>

<template><UiIcon :name="icon" /></template>
