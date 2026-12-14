<script setup>
import { workspaceBreadcrumbs } from '@/modules/audiences/workspaceBreadcrumbs';
import NavigationLink from '@/components/navigation/NavigationLink.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { computed, nextTick, provide, watch } from 'vue';
import { selectSearchKey } from '@/components/forms/formContext';
import FormSelectSearch from '@/components/forms/FormSelectSearch.vue';
import { useRoute } from 'vue-router';
import UiIcon from '@/components/icons/UiIcon.vue';
import WorkspaceAccountMenu from '@/components/navigation/WorkspaceAccountMenu.vue';
import WorkspaceNavigation from '@/components/navigation/WorkspaceNavigation.vue';
import { focusableIn, useDisclosure } from '@/composables/useDisclosure';
import { useCopy } from '@/localization/cabinets/admin';
import { navSections } from '@/modules/admin/nav';
import { navigationItemIsActive, visibleNav } from '@/modules/audiences';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import WorkspaceLayout from './WorkspaceLayout.vue';

provide(selectSearchKey, FormSelectSearch);
const auth = useAuthStore();
const route = useRoute();
const copy = useCopy();
const language = useLanguageStore();
const sections = computed(() => visibleNav(navSections, { can: auth.can }));
const settings = computed(() => sections.value.flatMap(({ items }) => items).find(({ id }) => id === 'settings')?.to);
const { open: drawerOpen, root: drawerRoot, toggle: drawerToggle, show: showDrawer, hide: hideDrawer } = useDisclosure({ trap: true });

watch(drawerOpen, async (open) => {
    if (!open) return;
    await nextTick();
    focusableIn(drawerRoot.value)[0]?.focus();
});

watch(() => route.fullPath, async () => {
    if (drawerOpen.value) {
        hideDrawer();
        await nextTick();
        document.getElementById('main')?.focus();
    }
});
const breadcrumbs = computed(() => workspaceBreadcrumbs(route, { sections: sections.value, navSections }, language.text));
</script>

<template>
  <WorkspaceLayout :breadcrumbs="breadcrumbs" audience="admin" :labels="copy.layout" :drawer-open="drawerOpen">
    <template #overlay="{ collapsed }">
      <div v-if="drawerOpen" class="admin-backdrop workspace-backdrop fixed inset-0 layer-menu lg:hidden" aria-hidden="true" data-test="drawer-backdrop" @click="hideDrawer({ restoreFocus: true })" />

      <aside
        id="admin-sidebar"
        ref="drawerRoot"
        class="admin-sidebar workspace-sidebar workspace-navigation fixed inset-y-0 start-0 layer-drawer flex flex-col transition-transform motion-standard lg:translate-x-0 rtl:lg:translate-x-0"
        :class="drawerOpen ? 'translate-x-0' : '-translate-x-full rtl:translate-x-full invisible lg:visible'"
        :role="drawerOpen ? 'dialog' : undefined"
        :aria-modal="drawerOpen ? 'true' : undefined"
        :aria-label="drawerOpen ? language.text('navigation.adminArea', copy.layout.navLabel) : undefined"
        :data-nav-collapsed="collapsed && !drawerOpen"
        data-test="admin-sidebar"
      >
        <div class="admin-sidebar__brand workspace-sidebar-brand flex h-14 shrink-0 items-center justify-between px-4">
          <NavigationLink :to="{ name: 'admin.dashboard' }" class="workspace-brand inline-flex items-center gap-2" :title="collapsed && !drawerOpen ? copy.layout.brand : undefined">
            <UiIcon name="admin" size="navigation" />
            <span class="workspace-nav-label">{{ copy.layout.brand }}</span>
          </NavigationLink>
          <UiButton unstyled type="button" class="admin-sidebar__close workspace-action rounded p-1 lg:hidden" :aria-label="language.text('navigation.close', copy.layout.closeNav)" data-test="drawer-close" @click="hideDrawer({ restoreFocus: true })">
            <UiIcon name="close" size="navigation" />
          </UiButton>
        </div>

        <WorkspaceNavigation searchable search-class="mx-2 my-2" :sections="sections" :active="navigationItemIsActive" :label="language.text('navigation.adminArea', copy.layout.navLabel)"
          :collapsed="collapsed && !drawerOpen" class="min-h-0 flex-1 overflow-y-auto px-2 pb-4" />

        <div class="admin-sidebar__footer shrink-0 px-2 py-3">
          <NavigationLink :to="{ name: 'home' }" class="admin-sidebar__link workspace-nav-link vertical-menu-item rounded px-3 py-2"
            :title="collapsed && !drawerOpen ? language.text('navigation.backToSite', copy.layout.backToSite) : undefined" data-test="back-to-site">
            <UiIcon name="home" size="navigation" /><span class="workspace-nav-label">{{ language.text('navigation.backToSite', copy.layout.backToSite) }}</span>
          </NavigationLink>
        </div>
      </aside>
    </template>
    <template #navigation-toggle>
      <UiButton unstyled
        :ref="el => { drawerToggle = el && '$el' in el ? el.$el : null }"
        type="button"
        class="workspace-action rounded p-2 lg:hidden"
        :aria-label="language.text('navigation.open', copy.layout.openNav)"
        aria-controls="admin-sidebar"
        aria-haspopup="dialog"
        :aria-expanded="drawerOpen ? 'true' : 'false'"
        data-test="drawer-toggle"
        @click="showDrawer()"
      >
        <UiIcon name="menu" size="primary" />
      </UiButton>
    </template>
    <template #toolbar>
      <div class="ms-auto flex items-center gap-1 sm:gap-3">
        <div v-if="$slots.environment" data-slot="environment"><slot name="environment" /></div>
        <div v-if="$slots['system-status']" data-slot="system-status"><slot name="system-status" /></div>
        <WorkspaceAccountMenu audience="admin" :labels="copy.layout" :settings="settings" settings-icon="settings" />
      </div>
    </template>
  </WorkspaceLayout>
</template>
