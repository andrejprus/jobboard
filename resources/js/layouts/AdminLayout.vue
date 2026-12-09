<script setup>
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import UiAvatar from '@/components/ui/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import SkipLink from '@/components/navigation/SkipLink.vue';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import { focusableIn, useDisclosure } from '@/components/navigation/useDisclosure';
import { useAuthStore } from '@/stores/auth';
import { useFlashStore } from '@/stores/flash';
import { pathIsActive, visibleNav } from '@/modules/audiences';
import { navSections } from '@/modules/admin/nav';
import { copy } from '@/modules/admin/copy';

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
const collapsed = ref(false);

const sections = computed(() => visibleNav(navSections, { can: auth.can }));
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
watch(() => route.fullPath, () => {
    hideMenu();
    if (drawerOpen.value) {
        hideDrawer();
        document.getElementById('main')?.focus();
    }
});

async function logout() {
    hideMenu();
    await auth.logout();
    router.push('/');
}
</script>

<template>
  <div class="admin-shell min-h-screen" :data-sidebar-collapsed="collapsed">
    <SkipLink />

    <div v-if="drawerOpen" class="admin-backdrop fixed inset-0 z-30 lg:hidden" aria-hidden="true" data-test="drawer-backdrop" @click="hideDrawer()" />

    <aside
      id="admin-sidebar"
      ref="drawerRoot"
      class="admin-sidebar workspace-navigation fixed inset-y-0 left-0 z-40 flex w-64 flex-col transition-transform duration-200 lg:translate-x-0"
      :class="drawerOpen ? 'translate-x-0' : '-translate-x-full invisible lg:visible'"
      :role="drawerOpen ? 'dialog' : undefined"
      :aria-modal="drawerOpen ? 'true' : undefined"
      :aria-label="drawerOpen ? language.text('navigation.adminArea', copy.layout.navLabel) : undefined"
      data-test="admin-sidebar"
    >
      <div class="admin-sidebar__brand flex h-14 shrink-0 items-center justify-between px-4">
        <RouterLink v-slot="{ href, navigate }" to="/admin" custom>
          <a :href="href" class="admin-sidebar__brand-link" @click="navigate">{{ copy.layout.brand }}</a>
        </RouterLink>
        <button type="button" class="admin-sidebar__close rounded p-1 lg:hidden" :aria-label="language.text('navigation.close', copy.layout.closeNav)" data-test="drawer-close" @click="hideDrawer({ restoreFocus: true })">
          <UiIcon name="close" size="navigation" />
        </button>
      </div>

      <nav :aria-label="language.text('navigation.adminArea', copy.layout.navLabel)" class="min-h-0 flex-1 overflow-y-auto px-2 pb-4">
        <section v-for="section in sections" :key="section.id" class="admin-sidebar__section" :data-section="section.id">
          <h2 class="admin-sidebar__heading px-2">{{ language.text('navigation.admin.section.' + section.id, section.label) }}</h2>
          <ul role="list">
            <li v-for="item in section.items" :key="item.id">
              <RouterLink v-slot="{ href, navigate }" :to="item.to" custom>
                <a
                  :href="href"
                  class="admin-sidebar__link flex items-center justify-between gap-2 rounded px-2 py-1.5"
                  :aria-current="isActive(item) ? 'page' : undefined"
                  :data-item="item.id"
                  @click="navigate"
                >
                  <UiIcon :name="item.icon" size="navigation" />
                  <span class="workspace-nav-label min-w-0 flex-1 wrap-anywhere">{{ language.text('navigation.admin.' + item.id, item.label) }}</span>
                  <span v-if="item.soon" class="admin-sidebar__soon shrink-0 rounded px-1.5" data-test="soon-badge">{{ language.text('navigation.soon', copy.layout.soon) }}</span>
                </a>
              </RouterLink>
            </li>
          </ul>
        </section>
      </nav>

      <div class="admin-sidebar__footer shrink-0 px-2 py-3">
        <RouterLink to="/" class="admin-sidebar__link flex items-center rounded px-2 py-1.5" data-test="back-to-site">{{ language.text('navigation.backToSite', copy.layout.backToSite) }}</RouterLink>
      </div>
    </aside>

    <div class="admin-body">
      <header class="admin-topbar sticky top-0 z-20 flex h-14 items-center gap-3 px-4 lg:px-6">
        <button
          ref="drawerToggle"
          type="button"
          class="rounded p-1.5 lg:hidden"
          :aria-label="language.text('navigation.open', copy.layout.openNav)"
          aria-controls="admin-sidebar"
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
        <div class="ml-auto flex items-center gap-3">
          <div v-if="$slots.environment" data-slot="environment"><slot name="environment" /></div>
          <div v-if="$slots['system-status']" data-slot="system-status"><slot name="system-status" /></div>

          <RouterLink v-if="auth.can('admin.users')" to="/admin/users" class="workspace-action inline-flex min-h-9 items-center rounded-md px-2 text-secondary hover:bg-surface-muted" :aria-label="language.text('navigation.searchUsers')"><UiIcon name="search" size="navigation" /></RouterLink>
          <LanguageSelect />
        <div ref="menuRoot" class="relative">
            <button
              ref="menuToggle"
              type="button"
              class="admin-usermenu__button flex items-center gap-1.5 rounded px-2 py-1"
              :aria-expanded="menuOpen ? 'true' : 'false'"
              aria-controls="admin-user-menu"
              data-test="user-menu-toggle"
              @click="flipMenu()"
            >
              <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar" size="sm" decorative />
              <span class="sr-only max-w-40 truncate sm:not-sr-only">{{ auth.user?.name }}</span>
              <span class="sr-only">{{ language.text('navigation.accountMenu', copy.layout.userMenu) }}</span>
              <UiIcon name="expand" size="inline" />
            </button>
            <div v-if="menuOpen" id="admin-user-menu" class="admin-usermenu absolute right-0 mt-2 w-60 rounded-md py-1 shadow-ui-overlay" data-test="user-menu">
              <p class="wrap-anywhere px-3 py-2 text-xs text-muted">{{ auth.user?.email }}</p>
              <RouterLink v-if="auth.can('admin.settings')" to="/admin/settings" class="workspace-action flex items-center gap-2 rounded-md px-3 py-2 text-sm text-secondary hover:bg-surface-muted"><UiIcon name="candidate" /> {{ language.text('navigation.profileSettings') }}</RouterLink>
              <RouterLink to="/account/sessions" class="workspace-action flex items-center gap-2 rounded-md px-3 py-2 text-sm text-secondary hover:bg-surface-muted"><UiIcon name="security" /> {{ language.text('navigation.activeSessions') }}</RouterLink>
              <button type="button" class="admin-usermenu__item block w-full px-3 py-2 text-left" data-test="logout" @click="logout"><UiIcon name="logout" class="mr-1" />{{ language.text('navigation.logout', copy.layout.logout) }}</button>
            </div>
          </div>
        </div>
      </header>

      <main id="main" tabindex="-1" class="admin-main px-4 py-5 focus:outline-none lg:px-6">
        <FlashNotice class="mb-4" :notices="flash.items" :label="language.text('navigation.notifications', copy.layout.notices)" :dismiss-label="language.text('navigation.dismissNotice', copy.layout.dismissNotice)" @dismiss="flash.dismiss" />
        <RouterView />
      </main>
    </div>
  </div>
</template>

<style scoped>
.admin-shell {
  --workspace-sidebar-width: 15rem;
  background: var(--ui-color-canvas);
}
.admin-shell[data-sidebar-collapsed='true'] { --workspace-sidebar-width: 4.5rem; }
.admin-sidebar, .admin-topbar, .admin-usermenu { background: var(--ui-color-surface); color: var(--ui-color-text); }
.admin-sidebar { border-right: 1px solid var(--ui-color-border); }
.admin-topbar, .admin-sidebar__brand { border-bottom: 1px solid var(--ui-color-border); }
.admin-sidebar__brand-link, .admin-topbar__brand { font-weight: 650; color: var(--ui-color-text); }
.admin-topbar__company { color: var(--ui-color-text-secondary); font-size: var(--ui-font-secondary); }
.admin-sidebar__heading { color: var(--ui-color-text-muted); font-weight: 650; font-size: var(--ui-font-meta); margin-block: 0.25rem; }
.admin-sidebar__section + .admin-sidebar__section { margin-block-start: 1.25rem; }
.admin-sidebar__link { color: var(--ui-color-text-secondary); min-block-size: var(--ui-control-height-compact); font-size: var(--ui-font-secondary); }
.admin-sidebar__link:hover, .admin-usermenu__button:hover, .admin-usermenu__item:hover { background: var(--ui-color-surface-muted); }
.admin-sidebar__link[aria-current='page'] { background: var(--ui-color-info-bg); color: var(--ui-color-info); font-weight: 650; box-shadow: inset 3px 0 var(--ui-color-focus); }
.admin-sidebar__soon { color: var(--ui-color-text-muted); font-size: var(--ui-font-meta); }
.admin-sidebar__footer, .admin-usermenu { border: 1px solid var(--ui-color-border); }
.admin-backdrop { background: var(--ui-color-overlay); }
.employer-cta { color: var(--ui-color-on-primary); background: var(--ui-color-primary); min-block-size: var(--ui-control-height-compact); }
.employer-cta:hover { background: var(--ui-color-primary-hover); }
.employer-cta:active { background: var(--ui-color-primary-active); }
@media (min-width: 1024px) {
  .admin-sidebar { width: var(--workspace-sidebar-width); }
  .admin-body { padding-left: var(--workspace-sidebar-width); }
  [data-sidebar-collapsed='true'] .workspace-nav-label, [data-sidebar-collapsed='true'] .admin-sidebar__heading, [data-sidebar-collapsed='true'] .admin-sidebar__brand-link { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
  [data-sidebar-collapsed='true'] .admin-sidebar__link[data-item] { justify-content: center; }
}
</style>
