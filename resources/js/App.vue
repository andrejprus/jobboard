<script setup>
import { watchEffect } from 'vue';
import { RouterView } from 'vue-router';
import { providePlatformUi } from '@/composables/usePlatformUi';
import { useVisualViewport } from '@/composables/useVisualViewport';

const platform = providePlatformUi();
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
  <!-- Nothing but the host of the current layout: PublicLayout for the public pages, or the
       AdminLayout / EmployerLayout / CandidateLayout of the cabinet the user is in. -->
  <RouterView />
</template>
