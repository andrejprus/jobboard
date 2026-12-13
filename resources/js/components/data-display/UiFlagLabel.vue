<script setup lang="ts">
import { useReferenceName } from '@/components/forms/referenceNames';
import UiCountryFlag from './UiCountryFlag.vue';

defineProps<{ code?: string | null; locale?: string | null; label?: string | null }>();
const languageName = useReferenceName('language');
</script>

<template>
    <span class="inline-flex min-w-0 items-center gap-2">
        <UiCountryFlag :code="code" :locale="locale" />
        <span class="min-w-0 wrap-anywhere"><slot>{{ locale && (!label || label === locale) ? languageName(locale) : label }}</slot></span>
    </span>
</template>
