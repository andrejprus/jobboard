<script setup lang="ts">
import UiCountryFlag from './UiCountryFlag.vue';

defineProps<{ code?: string | null; locale?: string | null; label?: string | null }>();
</script>

<template>
    <span class="inline-flex min-w-0 items-center gap-2">
        <UiCountryFlag :code="code" :locale="locale" />
        <span class="min-w-0 wrap-anywhere"><slot>{{ label }}</slot></span>
    </span>
</template>
