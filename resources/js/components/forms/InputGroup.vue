<script setup lang="ts">
defineOptions({ inheritAttrs: false });
defineProps<{ loading?: boolean; invalid?: boolean }>();
</script>

<template>
    <div v-bind="$attrs" class="form-input-layout" :aria-busy="loading || undefined" :data-invalid="invalid || undefined">
        <slot name="prefix" />
        <slot name="leading" />
        <slot />
        <slot name="suffix" />
        <div v-if="$slots.trailing || $slots.actions" class="form-input-actions">
            <slot name="actions" />
            <slot name="trailing" />
        </div>
    </div>
    <slot name="description" />
    <slot name="error" />
    <slot name="footer" />
</template>
