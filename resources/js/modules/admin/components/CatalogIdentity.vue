<script setup lang="ts">
import UiAvatar from '@/components/data-display/UiAvatar.vue';

defineProps<{ name: string; avatar?: string | null; detail?: string }>();
</script>

<template>
  <span class="flex min-w-0 items-center gap-3">
    <UiAvatar :name="name" :src="avatar" :size="32" load-when-visible decorative />
    <span class="min-w-0 wrap-anywhere">
      <strong class="font-semibold text-strong">{{ name }}</strong>
      <span v-if="detail !== undefined" class="block text-xs text-secondary tabular-nums">{{ detail }}</span>
    </span>
  </span>
</template>
