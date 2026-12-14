<script setup>
import { ConfigProvider, TooltipProvider } from 'reka-ui';
import { useLanguageStore } from '@/stores/language';
import { computed, watchEffect } from 'vue';
import { RouterView, useRoute } from 'vue-router';
import NavigationProgress from '@/components/feedback/NavigationProgress.vue';
import PendingSignOut from '@/components/feedback/PendingSignOut.vue';
import { useAuthStore } from '@/stores/auth';
import { providePlatformUi } from '@/composables/usePlatformUi';
import { useVisualViewport } from '@/composables/useVisualViewport';
import { forbiddenViewRoute, initialForbiddenPath } from '@/router';

const language = useLanguageStore();
const platform = providePlatformUi();
const auth = useAuthStore();
const route = useRoute();
const recoveryRoute = computed(() => initialForbiddenPath === route.path ? forbiddenViewRoute : undefined);
const canRenderRoute = computed(() => auth.isAuthenticated || !(route.meta.requiresAuth || route.meta.cabinet || route.meta.role));
useVisualViewport();
platform.load();
watchEffect(() => {
    const { ui_density, ui_card_radius, ui_motion } = platform.settings;
    const root = document.documentElement;
    root.dataset.uiDensity = ui_density;
    root.dataset.uiCardRadius = ui_card_radius;
    root.dataset.uiMotion = ui_motion;
});
</script>

<template>
  <ConfigProvider :dir="language.direction" :locale="language.current">
    <TooltipProvider>
      <NavigationProgress />
      <PendingSignOut v-if="auth.logoutPending" />
      <RouterView v-if="recoveryRoute || canRenderRoute" :route="recoveryRoute" />
    </TooltipProvider>
  </ConfigProvider>
</template>
