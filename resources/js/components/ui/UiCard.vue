<script setup>
defineProps({
    as: { type: String, default: 'section' },
    title: { type: String, default: '' },
    variant: { type: String, default: 'default' },
    padding: { type: String, default: 'md' },
    loading: Boolean,
});
</script>

<template>
  <component v-if="variant === 'surface'" :is="as" class="ui-surface"><slot /></component>
  <component v-else :is="as" class="ui-card" :data-variant="variant" :data-padding="padding" :aria-busy="loading || undefined">
    <header v-if="$slots.header || title" class="ui-card-header"><slot name="header"><h2>{{ title }}</h2></slot></header>
    <div class="ui-card-body" :data-padding="padding"><slot /></div>
    <footer v-if="$slots.footer" class="ui-card-footer" :data-padding="padding"><slot name="footer" /></footer>
  </component>
</template>
