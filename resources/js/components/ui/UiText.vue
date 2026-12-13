<script setup>
defineProps({
    as: { type: String, default: 'p' },
    size: { type: String, default: 'md' },
    tone: { type: String, default: 'default' },
    weight: { type: String, default: 'normal' },
    truncate: Boolean,
    inherit: Boolean,
});
</script>

<template>
  <component v-if="inherit" :is="as"><slot /></component>
  <component v-else :is="as" class="ui-text" :class="{ 'ui-text-truncate': truncate }" :data-size="size" :data-tone="tone" :data-weight="weight"><slot /></component>
</template>
