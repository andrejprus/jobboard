<script setup lang="ts">
defineProps<{
    summary: string;
    summaryClass?: string;
}>();
</script>

<template>
    <details>
        <summary :class="summaryClass ?? 'cursor-pointer font-semibold text-strong'">{{ summary }}</summary>
        <slot />
    </details>
</template>
