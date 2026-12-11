<template>
    <div v-if="$slots.actions" class="form-search-actions">
        <div class="min-w-0"><slot /></div>
        <div class="form-search-actions-buttons"><slot name="actions" /></div>
    </div>
    <slot v-else />
</template>
