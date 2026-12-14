<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import NavigationLink from './NavigationLink.vue';
import { useLanguageStore } from '@/stores/language';
import type { HeaderLink } from '@/modules/public/nav';

defineProps<{ links: (HeaderLink & { id: string })[]; pending?: HeaderLink; drawer?: boolean; bar?: boolean }>();
defineEmits<{ follow: [] }>();
const { text: t } = useLanguageStore();
const linkStyle = 'public-navigation-link min-h-11 rounded-md text-sm font-semibold text-secondary hover:bg-canvas hover:text-primary';
const barStyle = 'flex h-full items-center gap-2 px-2';
const drawerStyle = 'vertical-menu-item py-3 px-3';
</script>

<template>
  <ul role="list" :class="drawer ? 'grid grid-cols-1 gap-1' : bar ? 'public-navigation-tabs' : 'flex min-w-0 items-center gap-1'">
    <li v-for="item in links" :key="item.id" class="min-w-0">
      <NavigationLink :to="item.to" :icon="item.icon" :label="t(item.labelKey)" :truncate="!drawer && !bar" :title="t(item.labelKey)"
        :class="[linkStyle, drawer ? drawerStyle : barStyle]"
        exact-active-class="bg-info-surface text-primary" @click="$emit('follow')" />
    </li>
    <!-- Match the translated link's intrinsic width without exposing an action before authorization. -->
    <li v-if="pending" class="relative min-w-0" aria-hidden="true">
      <span class="invisible" :class="[linkStyle, drawer ? drawerStyle : barStyle]">
        <UiIcon :name="pending.icon" size="navigation" />
        <span class="min-w-0 wrap-anywhere">{{ t(pending.labelKey) }}</span>
      </span>
      <span class="absolute inset-3 flex items-center"><UiSkeleton /></span>
    </li>
  </ul>
</template>
