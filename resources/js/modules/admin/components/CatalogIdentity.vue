<script setup lang="ts">
import UiAvatar from '@/components/data-display/UiAvatar.vue';

defineProps<{ name: string; avatar?: string | null; label?: string; detail?: string }>();
</script>

<template>
  <span class="flex items-center gap-2">
    <UiAvatar :name="name" :src="avatar" :size="32" load-when-visible decorative />
    <span class="min-w-0 wrap-anywhere">
      {{ label ?? name }}
      <span v-if="detail !== undefined" class="block text-xs text-secondary">{{ detail }}</span>
    </span>
  </span>
</template>
