<script setup>
import UiBreadcrumbs from '@/components/navigation/UiBreadcrumbs.vue';
import { provideBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import UiButton from '@/components/ui/UiButton.vue';
import '../../../scss/layouts/_workspaces.scss';
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { RouterView } from 'vue-router';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import Footer from '@/components/navigation/Footer.vue';
import PublicHeader from '@/components/navigation/PublicHeader.vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { useFlashStore } from '@/stores/flash';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({
    audience: { type: String, required: true },
    labels: { type: Object, required: true },
    drawerOpen: Boolean,
    breadcrumbs: { type: Array, required: true },
});
const flash = useFlashStore();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const trail = provideBreadcrumbs(() => {
    const home = { label: t('navigation.public.home'), icon: 'home', to: { name: 'home' } };
    const items = [home, ...props.breadcrumbs];
    if (typeof route.query?.lang !== 'string') return items;
    return items.map(item => item.to ? {
        ...item, to: { ...item.to, query: { lang: language.current, ...item.to.query } },
    } : item);
});
const platform = usePlatformUi();
const collapsedOverride = ref(null);
const collapsed = computed(() => collapsedOverride.value ?? platform.settings.ui_sidebar_default === 'collapsed');
</script>

<template>
  <div class="workspace-shell" :class="`${audience}-shell`" :data-sidebar-collapsed="collapsed">
    <slot name="overlay" :collapsed="collapsed" />
    <div class="workspace-body" :class="`${audience}-body`" :inert="props.drawerOpen || undefined">
      <PublicHeader workspace />
      <div class="workspace-topbar" :class="`${audience}-topbar`">
        <slot name="navigation-toggle" />
        <UiButton unstyled type="button" class="workspace-action workspace-sidebar-toggle min-h-9 min-w-9 items-center justify-center rounded-md text-secondary hover:bg-surface-muted"
          :aria-label="collapsed ? t('navigation.expand') : t('navigation.collapse')" :aria-expanded="!collapsed"
          :aria-controls="`${audience}-sidebar`" @click="collapsedOverride = !collapsed">
          <UiIcon :name="collapsed ? 'sidebar-open' : 'sidebar-close'" size="navigation" />
        </UiButton>
        <slot name="toolbar" />
      </div>

      <div class="workspace-columns">
        <aside v-if="$slots.sidebar" :id="`${audience}-sidebar`" class="workspace-sidebar workspace-navigation"
          :class="[`${audience}-sidebar`, audience === 'candidate' ? 'hidden md:block' : 'hidden lg:block']"
          :data-nav-collapsed="collapsed" :data-test="audience === 'candidate' ? 'tabs' : `${audience}-sidebar`">
          <slot name="sidebar" :collapsed="collapsed" />
        </aside>
        <div class="workspace-content">
          <slot name="before-main" />
          <main id="main" tabindex="-1" :class="`${audience}-main`" class="min-w-0 focus:outline-none">
            <UiBreadcrumbs v-bind="trail" class="workspace-trail" />
            <FlashNotice class="mb-4" :notices="flash.items" :label="t('navigation.notifications', labels.notices)"
              :dismiss-label="t('navigation.dismissNotice', labels.dismissNotice)" @dismiss="flash.dismiss" />
            <slot name="before-page" />
            <RouterView />
          </main>
        </div>
      </div>
      <Footer v-if="audience !== 'admin'" :class="{ 'candidate-site-footer': audience === 'candidate' }" />
    </div>
    <slot name="mobile-navigation" />
  </div>
</template>
