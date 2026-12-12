<script setup lang="ts">
import NavigationLink from './NavigationLink.vue';
import { useLanguageStore } from '@/stores/language';
import type { HeaderLink } from '@/modules/public/nav';

defineProps<{ links: (HeaderLink & { id: string })[]; drawer?: boolean; guest?: boolean }>();
defineEmits<{ follow: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <ul role="list" :class="drawer ? 'grid gap-1' : 'flex min-w-0 items-center gap-1'">
    <li v-for="item in links" :key="item.id" class="min-w-0">
      <NavigationLink :to="item.to" :icon="item.icon" :label="t(item.labelKey)" :truncate="!drawer && !guest" :title="t(item.labelKey)"
        class="public-navigation-link min-h-11 rounded-md text-sm font-semibold text-secondary hover:bg-canvas hover:text-primary"
        :class="drawer ? 'vertical-menu-item px-3 py-2' : 'flex items-center gap-2 px-2'"
        exact-active-class="bg-info-surface text-primary" @click="$emit('follow')" />
    </li>
  </ul>
</template>
