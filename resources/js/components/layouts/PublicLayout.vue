<script setup>
import UiBreadcrumbs from '@/components/navigation/UiBreadcrumbs.vue';
import { provideBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import { computed } from 'vue';
import { RouterView, useRoute } from 'vue-router';
import Footer from '@/components/navigation/Footer.vue';
import PublicHeader from '@/components/navigation/PublicHeader.vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import { publicBreadcrumbs } from '@/modules/public/breadcrumbs';
import { CABINET_LABEL_KEYS } from '@/modules/audiences';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';

const route = useRoute();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const trail = provideBreadcrumbs(() => publicBreadcrumbs(
    route.name, t, typeof route.query.lang === 'string' ? language.current : undefined,
));
const platform = usePlatformUi();
const cabinetLabel = computed(() => CABINET_LABEL_KEYS[auth.cabinet] ? t(CABINET_LABEL_KEYS[auth.cabinet]) : '');
</script>

<template>
  <div class="flex min-h-screen flex-col bg-canvas text-strong">
    <PublicHeader :cabinet-label="cabinetLabel" />
    <p v-if="platform.maintenanceBanner" class="bg-warning-surface px-4 py-2 text-center text-sm text-warning" role="status">{{ platform.maintenanceBanner }}</p>
    <main id="main" tabindex="-1" class="min-w-0 grow focus:outline-none">
      <UiContainer size="page" class="page-trail">
        <UiBreadcrumbs v-bind="trail" />
      </UiContainer>
      <RouterView v-slot="{ Component }">
        <component v-if="route.name === 'home'" :is="Component" />
        <UiContainer v-else size="page" :class="{ 'pb-8': route.meta.identityPage }"><component :is="Component" /></UiContainer>
      </RouterView>
    </main>
    <Footer />
  </div>
</template>
