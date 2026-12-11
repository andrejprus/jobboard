<script setup lang="ts">
import { RouterLink } from 'vue-router';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import type { HeaderLink } from '@/modules/public/nav';

defineProps<{ links: (HeaderLink & { id: string })[]; drawer?: boolean }>();
defineEmits<{ follow: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <ul role="list" :class="drawer ? 'grid gap-1' : 'flex min-w-0 items-center gap-1'">
    <li v-for="item in links" :key="item.id" class="min-w-0">
      <RouterLink :to="item.to" :title="t(item.labelKey)"
        class="public-navigation-link min-h-11 rounded-md text-sm font-semibold text-secondary hover:bg-canvas hover:text-primary"
        :class="drawer ? 'vertical-menu-item px-3 py-2' : 'flex items-center gap-2 px-2'"
        exact-active-class="bg-info-surface text-primary" @click="$emit('follow')">
        <UiIcon :name="item.icon" size="navigation" />
        <span :class="drawer ? 'min-w-0 wrap-anywhere' : 'truncate'">{{ t(item.labelKey) }}</span>
      </RouterLink>
    </li>
  </ul>
</template>
