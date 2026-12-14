<script setup>
import { Separator } from 'reka-ui';

defineProps({ orientation: { type: String, default: 'horizontal' }, decorative: Boolean });
</script>

<template>
  <Separator as="span" class="ui-divider" :orientation="orientation" :decorative="decorative" :aria-hidden="decorative || undefined" />
</template>
