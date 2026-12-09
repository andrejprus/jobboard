<script setup>
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, nextTick, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { Bars3Icon, ChevronDownIcon, XMarkIcon } from '@heroicons/vue/24/outline';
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
  <div class="admin-shell min-h-screen">
    <SkipLink :label="copy.layout.skipLink" />

    <div v-if="drawerOpen" class="admin-backdrop fixed inset-0 z-30 lg:hidden" aria-hidden="true" data-test="drawer-backdrop" @click="hideDrawer()" />

    <aside
      id="admin-sidebar"
      ref="drawerRoot"
      class="admin-sidebar fixed inset-y-0 left-0 z-40 flex w-64 flex-col transition-transform duration-200 lg:translate-x-0"
      :class="drawerOpen ? 'translate-x-0' : '-translate-x-full invisible lg:visible'"
      :role="drawerOpen ? 'dialog' : undefined"
      :aria-modal="drawerOpen ? 'true' : undefined"
      :aria-label="drawerOpen ? copy.layout.navLabel : undefined"
      data-test="admin-sidebar"
    >
      <div class="admin-sidebar__brand flex h-14 shrink-0 items-center justify-between px-4">
        <RouterLink v-slot="{ href, navigate }" to="/admin" custom>
          <a :href="href" class="admin-sidebar__brand-link" @click="navigate">{{ copy.layout.brand }}</a>
        </RouterLink>
        <button type="button" class="admin-sidebar__close rounded p-1 lg:hidden" :aria-label="copy.layout.closeNav" data-test="drawer-close" @click="hideDrawer({ restoreFocus: true })">
          <XMarkIcon class="h-5 w-5" aria-hidden="true" />
        </button>
      </div>

      <nav :aria-label="copy.layout.navLabel" class="min-h-0 flex-1 overflow-y-auto px-2 pb-4">
        <section v-for="section in sections" :key="section.id" class="admin-sidebar__section" :data-section="section.id">
          <h2 class="admin-sidebar__heading px-2">{{ section.label }}</h2>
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
                  <span class="truncate">{{ language.text('navigation.admin.' + item.id, item.label) }}</span>
                  <span v-if="item.soon" class="admin-sidebar__soon shrink-0 rounded px-1.5" data-test="soon-badge">{{ copy.layout.soon }}</span>
                </a>
              </RouterLink>
            </li>
          </ul>
        </section>
      </nav>

      <div class="admin-sidebar__footer shrink-0 px-2 py-3">
        <RouterLink to="/" class="admin-sidebar__link flex items-center rounded px-2 py-1.5" data-test="back-to-site">{{ copy.layout.backToSite }}</RouterLink>
      </div>
    </aside>

    <div class="lg:pl-64">
      <header class="admin-topbar sticky top-0 z-20 flex h-14 items-center gap-3 px-4 lg:px-6">
        <button
          ref="drawerToggle"
          type="button"
          class="rounded p-1.5 lg:hidden"
          :aria-label="copy.layout.openNav"
          aria-controls="admin-sidebar"
          :aria-expanded="drawerOpen ? 'true' : 'false'"
          data-test="drawer-toggle"
          @click="showDrawer()"
        >
          <Bars3Icon class="h-6 w-6" aria-hidden="true" />
        </button>

        <div class="ml-auto flex items-center gap-3">
          <div v-if="$slots.environment" data-slot="environment"><slot name="environment" /></div>
          <div v-if="$slots['system-status']" data-slot="system-status"><slot name="system-status" /></div>

          <LanguageSelect />
        <div ref="menuRoot" class="relative">
            <button
              ref="menuToggle"
              type="button"
              class="admin-usermenu__button flex items-center gap-1.5 rounded px-2 py-1"
              :aria-expanded="menuOpen ? 'true' : 'false'"
              aria-controls="admin-user-menu"
              :aria-label="`${copy.layout.userMenu}: ${auth.user?.name ?? ''}`"
              data-test="user-menu-toggle"
              @click="flipMenu()"
            >
              <span class="hidden max-w-40 truncate sm:block">{{ auth.user?.name }}</span>
              <ChevronDownIcon class="h-4 w-4" aria-hidden="true" />
            </button>
            <div v-if="menuOpen" id="admin-user-menu" class="admin-usermenu absolute right-0 mt-2 w-60 rounded-md py-1 shadow-lg" data-test="user-menu">
              <p class="truncate px-3 py-2 text-xs text-slate-500">{{ auth.user?.email }}</p>
              <button type="button" class="admin-usermenu__item block w-full px-3 py-2 text-left" data-test="logout" @click="logout">{{ language.text('navigation.logout', copy.layout.logout) }}</button>
            </div>
          </div>
        </div>
      </header>

      <main id="main" tabindex="-1" class="admin-main px-4 py-5 focus:outline-none lg:px-6">
        <FlashNotice class="mb-4" :notices="flash.items" :label="copy.layout.notices" :dismiss-label="copy.layout.dismissNotice" @dismiss="flash.dismiss" />
        <RouterView />
      </main>
    </div>
  </div>
</template>

<style lang="scss" scoped>
// The administrator's identity: dark slate, dense type, a blue edge on the active item.
.admin-shell {
  --admin-page: var(--color-slate-100, #f1f5f9);
  --admin-sidebar: var(--color-slate-900, #0f172a);
  --admin-sidebar-line: var(--color-slate-800, #1e293b);
  --admin-text: var(--color-slate-300, #cbd5e1);
  --admin-text-strong: #fff;
  --admin-accent: var(--color-primary-400, #60a5fa);

  background: var(--admin-page);
  font-size: 0.8125rem;
}

.admin-backdrop {
  background: rgb(15 23 42 / 0.6);
}

.admin-sidebar {
  background: var(--admin-sidebar);
  color: var(--admin-text);
  border-right: 1px solid var(--admin-sidebar-line);

  &__brand {
    border-bottom: 1px solid var(--admin-sidebar-line);
  }

  &__brand-link {
    color: var(--admin-text-strong);
    font-weight: 700;
    letter-spacing: 0.02em;
  }

  &__close {
    color: var(--admin-text);

    &:hover {
      color: var(--admin-text-strong);
    }
  }

  &__section {
    margin-top: 1rem;
  }

  &__heading {
    margin-bottom: 0.25rem;
    font-size: 0.6875rem;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--color-slate-500, #64748b);
  }

  &__link {
    color: var(--admin-text);

    &:hover {
      background: var(--admin-sidebar-line);
      color: var(--admin-text-strong);
    }

    &:focus-visible {
      outline: 2px solid var(--admin-accent);
      outline-offset: -2px;
    }

    &[aria-current='page'] {
      background: var(--admin-sidebar-line);
      color: var(--admin-text-strong);
      font-weight: 600;
      box-shadow: inset 3px 0 0 var(--admin-accent);
    }
  }

  &__soon {
    font-size: 0.625rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    background: var(--admin-sidebar-line);
    color: var(--color-slate-400, #94a3b8);
  }

  &__footer {
    border-top: 1px solid var(--admin-sidebar-line);
  }
}

.admin-topbar {
  background: #fff;
  border-bottom: 1px solid var(--color-slate-200, #e2e8f0);
  color: var(--color-slate-700, #334155);
}

.admin-usermenu {
  background: #fff;
  border: 1px solid var(--color-slate-200, #e2e8f0);
  color: var(--color-slate-800, #1e293b);

  &__button:hover,
  &__item:hover {
    background: var(--color-slate-100, #f1f5f9);
  }
}
</style>
