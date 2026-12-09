<script setup>
import { useWorkspaceIndicators } from '@/components/navigation/useWorkspaceIndicators';
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import UiAvatar from '@/components/ui/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import SkipLink from '@/components/navigation/SkipLink.vue';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import { useDisclosure } from '@/components/navigation/useDisclosure';
import { useAuthStore } from '@/stores/auth';
import { useFlashStore } from '@/stores/flash';
import { pathIsActive, visibleNav } from '@/modules/audiences';
import { navSections } from '@/modules/candidate/nav';
import { copy } from '@/modules/candidate/copy';

// The job seeker's personal cabinet: narrow and friendly. Tabs across the top (a bottom tab bar
// on phones), a warm teal accent that no other cabinet uses, and a slot for the profile
// completeness widget. Nothing here is shared with the other cabinets.
//
// Slots, wired later by the pages that know the values:
//   profile-completeness  the "how complete is my profile" widget, shown above the page
const auth = useAuthStore();
const flash = useFlashStore();
const route = useRoute();
const router = useRouter();
const collapsed = ref(false);
const indicators = useWorkspaceIndicators('candidate');

// one unlabeled section = one tab bar
const sections = computed(() => visibleNav(navSections, { can: auth.can }));
const tabs = computed(() => sections.value.flatMap((section) => section.items));
const mobileTabs = computed(() => tabs.value.filter((item) => item.mobileLabel));
const moreTabs = computed(() => tabs.value.filter((item) => !item.mobileLabel));
const isActive = (item) => pathIsActive(route.path, item.to, item);

const { open: menuOpen, root: menuRoot, toggle: menuToggle, hide: hideMenu, flip: flipMenu } = useDisclosure();
const { open: moreOpen, root: moreRoot, toggle: moreToggle, hide: hideMore, flip: flipMore } = useDisclosure();

watch(() => route.fullPath, () => {
    hideMenu();
    hideMore();
});

async function logout() {
    hideMenu();
    await auth.logout();
    router.push('/');
}
</script>

<template>
  <div class="candidate-shell min-h-screen" :data-sidebar-collapsed="collapsed">
    <SkipLink />

    <header class="candidate-header">
      <div class="mx-auto flex h-14 max-w-5xl items-center justify-between gap-3 px-4">
        <RouterLink v-slot="{ href, navigate }" to="/candidate" custom>
          <a :href="href" class="candidate-header__brand" @click="navigate">{{ language.text('navigation.workspace.candidate', copy.layout.brand) }}</a>
        </RouterLink>

        <div class="flex items-center gap-1">
          <RouterLink to="/" class="candidate-header__site hidden sm:inline-flex rounded-md px-3 py-1.5 text-sm" data-test="back-to-site">{{ language.text('navigation.backToSite', copy.layout.backToSite) }}</RouterLink>

        <RouterLink to="/candidate/jobs" :aria-label="language.text('navigation.candidate.jobs')" class="workspace-action inline-flex min-h-9 items-center rounded-md px-2 hover:bg-surface-muted"><UiIcon name="search" size="navigation" /></RouterLink>
          <RouterLink to="/candidate/messages" :aria-label="language.text('navigation.unreadMessages', undefined, { count: indicators.messages.value })" class="workspace-action relative hidden min-h-9 items-center rounded-md px-2 hover:bg-surface-muted sm:inline-flex">
            <UiIcon name="messages" size="navigation" /><span v-if="indicators.messages.value" aria-hidden="true" class="absolute right-0 top-0 rounded bg-info-surface text-meta text-info">{{ indicators.messages.value }}</span>
          </RouterLink>
          <RouterLink to="/candidate/notifications" :aria-label="language.text('navigation.unreadNotifications', undefined, { count: indicators.notifications.value })" class="workspace-action relative inline-flex min-h-9 items-center rounded-md px-2 hover:bg-surface-muted">
            <UiIcon name="notifications" size="navigation" /><span v-if="indicators.notifications.value" aria-hidden="true" class="absolute right-0 top-0 rounded bg-info-surface text-meta text-info">{{ indicators.notifications.value }}</span>
          </RouterLink>
          <LanguageSelect />
          <div ref="menuRoot" class="relative">
            <button
              ref="menuToggle"
              type="button"
              class="candidate-usermenu__button flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm"
              :aria-expanded="menuOpen ? 'true' : 'false'"
              aria-controls="candidate-user-menu"
              data-test="user-menu-toggle"
              @click="flipMenu()"
            >
              <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar" size="sm" decorative />
              <span class="sr-only max-w-32 truncate sm:not-sr-only">{{ auth.user?.name }}</span>
              <span class="sr-only">{{ language.text('navigation.accountMenu', copy.layout.userMenu) }}</span>
              <UiIcon name="expand" size="inline" />
            </button>
            <div v-if="menuOpen" id="candidate-user-menu" class="candidate-usermenu absolute right-0 mt-2 w-56 rounded-xl py-1 shadow-ui-overlay" data-test="user-menu">
              <p class="wrap-anywhere px-4 py-2 text-xs text-muted">{{ auth.user?.email }}</p>
              <RouterLink to="/candidate/profile" class="workspace-action flex items-center gap-2 rounded-md px-3 py-2 text-sm text-secondary hover:bg-surface-muted"><UiIcon name="candidate" /> {{ language.text('navigation.profileSettings') }}</RouterLink>
              <RouterLink to="/account/sessions" class="workspace-action flex items-center gap-2 rounded-md px-3 py-2 text-sm text-secondary hover:bg-surface-muted"><UiIcon name="security" /> {{ language.text('navigation.activeSessions') }}</RouterLink>
              <button type="button" class="candidate-usermenu__item block w-full px-4 py-2 text-left text-sm" data-test="logout" @click="logout"><UiIcon name="logout" class="mr-1" />{{ language.text('navigation.logout', copy.layout.logout) }}</button>
            </div>
          </div>
        </div>
      </div>

    </header>

    <div class="candidate-workspace mx-auto grid max-w-7xl items-start gap-5 px-4 pb-24 pt-6 md:pb-10">
      <nav :aria-label="language.text('navigation.candidateArea', copy.layout.navLabel)" id="candidate-sidebar" class="workspace-navigation candidate-sidebar hidden rounded-lg border border-subtle bg-surface p-3 md:block" data-test="tabs">
        <button type="button" class="workspace-action mb-2 flex min-h-9 min-w-9 items-center justify-center rounded-md text-secondary hover:bg-surface-muted"
          :aria-label="collapsed ? language.text('navigation.expand') : language.text('navigation.collapse')" :aria-expanded="!collapsed" aria-controls="candidate-sidebar" @click="collapsed = !collapsed">
          <UiIcon :name="collapsed ? 'sidebar-open' : 'sidebar-close'" size="navigation" />
        </button>
        <section v-for="section in sections" :key="section.id" class="mb-4">
          <h2 class="workspace-nav-label mb-1 px-2 text-meta font-semibold text-muted">{{ language.text('navigation.candidate.section.' + section.id, section.label) }}</h2>
          <ul role="list">
            <li v-for="item in section.items" :key="item.id">
              <RouterLink v-slot="{ href, navigate }" :to="item.to" custom>
                <a :href="href" :aria-current="isActive(item) ? 'page' : undefined" :data-item="item.id"
                  class="candidate-sidebar__link flex min-h-9 items-center gap-2 rounded-md px-2 py-1 text-caption text-secondary"
                  @click="navigate">
                  <UiIcon :name="item.icon" size="navigation" />
                  <span class="workspace-nav-label wrap-anywhere">{{ language.text('navigation.candidate.' + item.id, item.label) }}</span>
                  <span v-if="item.id === 'messages' && indicators.messages.value" class="rounded bg-info-surface px-1 text-meta text-info">{{ language.text('navigation.unreadMessages', undefined, { count: indicators.messages.value }) }}</span>
                </a>
              </RouterLink>
            </li>
          </ul>
        </section>
      </nav>
      <div class="min-w-0">
      <aside v-if="$slots['profile-completeness']" class="mb-6" :aria-label="copy.layout.profileCompleteness" data-slot="profile-completeness">
        <slot name="profile-completeness" />
      </aside>

      <main id="main" tabindex="-1" class="focus:outline-none">
        <FlashNotice class="mb-4" :notices="flash.items" :label="language.text('navigation.notifications', copy.layout.notices)" :dismiss-label="language.text('navigation.dismissNotice', copy.layout.dismissNotice)" @dismiss="flash.dismiss" />
        <RouterView />
      </main>
      </div>
    </div>

    <nav :aria-label="copy.layout.mobileNavLabel" class="candidate-bottombar workspace-navigation fixed inset-x-0 bottom-0 z-30 md:hidden" data-test="bottom-bar">
      <div class="flex">
      <ul role="list" class="grid min-w-0 flex-1 auto-cols-fr grid-flow-col">
        <li v-for="item in mobileTabs" :key="item.id" class="min-w-0">
          <RouterLink v-slot="{ href, navigate }" :to="item.to" custom>
            <a
              :href="href"
              class="candidate-bottombar__link relative flex h-full min-h-11 flex-col items-center justify-center gap-0.5 px-1 py-2 text-xs"
              :aria-current="isActive(item) ? 'page' : undefined"
              :data-item="item.id"
              @click="navigate"
            >
              <UiIcon :name="item.icon" size="navigation" />
              <span class="text-center leading-tight wrap-anywhere">{{ language.text('navigation.candidate.mobile.' + item.id, item.mobileLabel) }}</span>
              <span v-if="item.id === 'messages' && indicators.messages.value" class="absolute right-0.5 top-0 rounded bg-info-surface px-0.5 text-meta text-info">
                {{ indicators.messages.value < 100 ? indicators.messages.value : '99+' }}<span class="sr-only"> unread</span>
              </span>
              <span v-if="item.soon" class="sr-only">({{ language.text('navigation.soon', copy.layout.soon) }})</span>
            </a>
          </RouterLink>
        </li>
      </ul>
      <div ref="moreRoot" class="shrink-0 border-l border-subtle">
        <button ref="moreToggle" type="button" class="flex h-full min-h-11 min-w-16 flex-col items-center justify-center gap-0.5 px-2 text-xs font-medium text-info" :class="{ 'bg-info-surface': moreTabs.some(isActive) }" :aria-expanded="moreOpen" aria-controls="candidate-more-menu" @click="flipMore()">
          <UiIcon name="expand" size="inline" class="rotate-180" />
          {{ language.text('navigation.candidate.more', 'More') }}
        </button>
        <div v-if="moreOpen" id="candidate-more-menu" class="absolute inset-x-0 bottom-full max-h-[60vh] overflow-y-auto rounded-t-xl border border-subtle bg-surface p-3 shadow-ui-overlay">
          <div class="grid grid-cols-2 gap-1">
            <RouterLink v-for="item in moreTabs" :key="item.id" :to="item.to" :aria-current="isActive(item) ? 'page' : undefined"
              class="flex min-h-11 items-center gap-2 rounded-md p-2 text-sm text-strong hover:bg-info-surface" @click="hideMore()">
              <UiIcon :name="item.icon" class="text-info" />
              {{ language.text('navigation.candidate.' + item.id, item.label) }}
            </RouterLink>
          </div>
        </div>
      </div>
      </div>
    </nav>
  </div>
</template>

<style scoped>
.candidate-shell { background: var(--ui-color-canvas); }
.candidate-header, .candidate-bottombar, .candidate-usermenu { background: var(--ui-color-surface); }
.candidate-header { border-bottom: 1px solid var(--ui-color-border); }
.candidate-header__brand { color: var(--ui-color-info); font-weight: 650; }
.candidate-bottombar { border-top: 1px solid var(--ui-color-border); padding-bottom: env(safe-area-inset-bottom); }
.candidate-sidebar__link:hover, .candidate-bottombar__link:hover, .candidate-usermenu__item:hover { background: var(--ui-color-surface-muted); }
.candidate-sidebar__link[aria-current='page'], .candidate-bottombar__link[aria-current='page'] {
  background: var(--ui-color-info-bg);
  color: var(--ui-color-info);
  font-weight: 650;
  box-shadow: inset 3px 0 var(--ui-color-focus);
}
.candidate-usermenu { border: 1px solid var(--ui-color-border); }
@media (min-width: 768px) {
  .candidate-workspace { grid-template-columns: minmax(0, 12.5rem) minmax(0, 1fr); }
  [data-sidebar-collapsed='true'] .candidate-workspace { grid-template-columns: 4rem minmax(0, 1fr); }
  [data-sidebar-collapsed='true'] .workspace-nav-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
  [data-sidebar-collapsed='true'] .candidate-sidebar__link { justify-content: center; }
}
</style>
