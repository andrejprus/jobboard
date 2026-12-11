<script setup>
import '../../../scss/layouts/_workspaces.scss';
import WorkspaceNavigationSearch from '@/components/navigation/WorkspaceNavigationSearch.vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import Footer from '@/components/navigation/Footer.vue';
import PublicHeader from '@/components/navigation/PublicHeader.vue';
import { accountSessions } from '@/components/navigation/workspaceLinks';
import { useLanguageStore } from '@/stores/language';
const copy = useCopy();
const language = useLanguageStore();
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import { focusableIn, useDisclosure } from '@/composables/useDisclosure';
import { useAuthStore } from '@/stores/auth';
import { useFlashStore } from '@/stores/flash';
import { pathIsActive, visibleNav } from '@/modules/audiences';
import { navSections } from '@/modules/admin/nav';
import { useCopy } from '@/localization/cabinets/admin';

// The administrator's workspace: a dense, dark, fixed sidebar with grouped sections, a thin top
// bar (environment badge and system-status pill slots, user menu) and the page area. Below lg the
// sidebar is a modal drawer. Nothing here is shared with the other cabinets.
//
// Slots, wired later by the pages that know the values:
//   environment    a badge such as "Staging" in the top bar
//   system-status  a status pill such as "All systems normal"
const auth = useAuthStore();
const flash = useFlashStore();
const route = useRoute();
const router = useRouter();
const platform = usePlatformUi();
const collapsedOverride = ref(null);
const collapsed = computed({
    get: () => collapsedOverride.value ?? platform.settings.ui_sidebar_default === 'collapsed',
    set: (value) => { collapsedOverride.value = value; },
});

const sections = computed(() => visibleNav(navSections, { can: auth.can }));
const shortcuts = computed(() => Object.fromEntries(sections.value.flatMap(({ items }) => items.map((item) => [item.id, item]))));
const isActive = (item) => pathIsActive(route.path, item.to, item);

const { open: drawerOpen, root: drawerRoot, toggle: drawerToggle, show: showDrawer, hide: hideDrawer } = useDisclosure({ trap: true });
const { open: menuOpen, root: menuRoot, toggle: menuToggle, hide: hideMenu, flip: flipMenu } = useDisclosure();

// the drawer takes the focus when it opens ...
watch(drawerOpen, async (open) => {
    if (!open) return;
    await nextTick();
    focusableIn(drawerRoot.value)[0]?.focus();
});

// ... and gives it to the page when a link in it was followed
watch(() => route.fullPath, async () => {
    hideMenu();
    if (drawerOpen.value) {
        hideDrawer();
        await nextTick();
        document.getElementById('main')?.focus();
    }
});

async function logout() {
    hideMenu();
    await auth.logout();
    if (!auth.logoutPending) router.push('/');
}
</script>

<template>
  <div class="admin-shell workspace-shell" :data-sidebar-collapsed="collapsed">
    <div v-if="drawerOpen" class="admin-backdrop workspace-backdrop fixed inset-0 layer-menu lg:hidden" aria-hidden="true" data-test="drawer-backdrop" @click="hideDrawer({ restoreFocus: true })" />

    <aside
      id="admin-sidebar"
      ref="drawerRoot"
      class="admin-sidebar workspace-sidebar workspace-navigation fixed inset-y-0 start-0 layer-drawer flex flex-col transition-transform motion-standard lg:translate-x-0 rtl:lg:translate-x-0"
      :class="drawerOpen ? 'translate-x-0' : '-translate-x-full rtl:translate-x-full invisible lg:visible'"
      :role="drawerOpen ? 'dialog' : undefined"
      :aria-modal="drawerOpen ? 'true' : undefined"
      :aria-label="drawerOpen ? language.text('navigation.adminArea', copy.layout.navLabel) : undefined"
      data-test="admin-sidebar"
    >
      <div class="admin-sidebar__brand workspace-sidebar-brand flex h-14 shrink-0 items-center justify-between px-4">
        <RouterLink v-slot="{ href, navigate }" to="/admin" custom>
          <a :href="href" class="workspace-brand inline-flex items-center gap-2" :title="collapsed && !drawerOpen ? copy.layout.brand : undefined" @click="navigate">
            <UiIcon name="admin" size="navigation" />
            <span class="workspace-nav-label">{{ copy.layout.brand }}</span>
          </a>
        </RouterLink>
        <button type="button" class="admin-sidebar__close workspace-action rounded p-1 lg:hidden" :aria-label="language.text('navigation.close', copy.layout.closeNav)" data-test="drawer-close" @click="hideDrawer({ restoreFocus: true })">
          <UiIcon name="close" size="navigation" />
        </button>
      </div>

      <WorkspaceNavigationSearch :sections="sections" class="mx-2 my-2" />
      <nav :aria-label="language.text('navigation.adminArea', copy.layout.navLabel)" class="min-h-0 flex-1 overflow-y-auto px-2 pb-4">
        <section v-for="section in sections" :key="section.id" class="admin-sidebar__section workspace-nav-section" :data-section="section.id">
          <h2 class="admin-sidebar__heading workspace-nav-heading px-2">
            {{ language.text(section.labelKey) }}
          </h2>
          <ul role="list">
            <li v-for="item in section.items" :key="item.id">
              <RouterLink v-slot="{ href, navigate }" :to="item.to" custom>
                <a
                  :href="href"
                  class="admin-sidebar__link workspace-nav-link flex items-center justify-between gap-2 rounded px-2 py-2"
                  :aria-current="isActive(item) ? 'page' : undefined"
                  :data-item="item.id"
                  :title="collapsed && !drawerOpen ? language.text(item.labelKey) : undefined"
                  @click="navigate"
                >
                  <UiIcon :name="item.icon" size="navigation" />
                  <span class="workspace-nav-label min-w-0 flex-1 wrap-anywhere">{{ language.text(item.labelKey) }}</span>
                  <span v-if="item.soon" class="admin-sidebar__soon shrink-0 rounded px-2" data-test="soon-badge">{{ language.text('navigation.soon', copy.layout.soon) }}</span>
                </a>
              </RouterLink>
            </li>
          </ul>
        </section>
      </nav>

      <div class="admin-sidebar__footer shrink-0 px-2 py-3">
        <RouterLink to="/" class="admin-sidebar__link workspace-nav-link flex items-center gap-2 rounded px-2 py-2"
          :title="collapsed && !drawerOpen ? language.text('navigation.backToSite', copy.layout.backToSite) : undefined" data-test="back-to-site">
          <UiIcon name="home" size="navigation" /><span class="workspace-nav-label">{{ language.text('navigation.backToSite', copy.layout.backToSite) }}</span>
        </RouterLink>
      </div>
    </aside>

    <div class="admin-body flex min-h-screen flex-col" :inert="drawerOpen">
      <PublicHeader workspace />
      <div class="admin-topbar workspace-topbar sticky top-0 layer-sticky flex h-14 items-center gap-3 px-4 lg:px-6">
        <button
          ref="drawerToggle"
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
        </button>

      <button type="button" class="workspace-action hidden min-h-9 min-w-9 items-center justify-center rounded-md text-secondary hover:bg-surface-muted lg:inline-flex"
        :aria-label="collapsed ? language.text('navigation.expand') : language.text('navigation.collapse')" :aria-expanded="!collapsed" aria-controls="admin-sidebar" @click="collapsed = !collapsed">
        <UiIcon :name="collapsed ? 'sidebar-open' : 'sidebar-close'" size="navigation" />
      </button>
        <div class="ms-auto flex items-center gap-1 sm:gap-3">
          <div v-if="$slots.environment" data-slot="environment"><slot name="environment" /></div>
          <div v-if="$slots['system-status']" data-slot="system-status"><slot name="system-status" /></div>

        <div ref="menuRoot" class="relative">
            <button
              ref="menuToggle"
              type="button"
              class="admin-usermenu__button workspace-menu-action flex items-center gap-2 rounded px-2 py-1"
              :aria-expanded="menuOpen ? 'true' : 'false'"
              aria-controls="admin-user-menu"
              data-test="user-menu-toggle"
              @click="flipMenu()"
            >
              <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar_url ?? auth.user?.avatar" size="sm" decorative />
              <span class="sr-only max-w-40 truncate sm:not-sr-only">{{ auth.user?.name }}</span>
              <span class="sr-only">{{ language.text('navigation.accountMenu', copy.layout.userMenu) }}</span>
              <UiIcon name="expand" size="inline" />
            </button>
            <div v-if="menuOpen" id="admin-user-menu" class="admin-usermenu workspace-account-menu absolute end-0 mt-2 w-60 rounded-md py-1 shadow-ui-overlay" data-test="user-menu">
              <p class="wrap-anywhere px-3 py-2 text-sm text-secondary">{{ auth.user?.email }}</p>
              <RouterLink v-if="shortcuts.settings" :to="shortcuts.settings.to" class="workspace-action workspace-menu-link workspace-menu-action"><UiIcon name="candidate" /> {{ language.text('navigation.profileSettings') }}</RouterLink>
              <RouterLink :to="accountSessions.to" class="workspace-action workspace-menu-link workspace-menu-action"><UiIcon :name="accountSessions.icon" /> {{ language.text(accountSessions.labelKey) }}</RouterLink>
              <button type="button" class="admin-usermenu__item workspace-menu-action block w-full px-3 py-2 text-left" data-test="logout" @click="logout"><UiIcon name="logout" class="mr-1" />{{ language.text('navigation.logout', copy.layout.logout) }}</button>
            </div>
          </div>
        </div>
      </div>

      <main id="main" tabindex="-1" class="admin-main px-4 py-5 focus:outline-none lg:px-6">
        <FlashNotice class="mb-4" :notices="flash.items" :label="language.text('navigation.notifications', copy.layout.notices)" :dismiss-label="language.text('navigation.dismissNotice', copy.layout.dismissNotice)" @dismiss="flash.dismiss" />
        <RouterView />
      </main>
      <Footer />
    </div>
  </div>
</template>
