<script setup>
import '../../../scss/layouts/_workspaces.scss';
import UiContainer from '@/components/ui/UiContainer.vue';
import { useWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import NotificationBell from '@/components/notifications/NotificationBell.vue';
import WorkspaceNavigationSearch from '@/components/navigation/WorkspaceNavigationSearch.vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import Footer from '@/components/navigation/Footer.vue';
import PublicHeader from '@/components/navigation/PublicHeader.vue';
import { accountSessions } from '@/components/navigation/workspaceLinks';
import { useLanguageStore } from '@/stores/language';
const copy = useCopy();
const language = useLanguageStore();
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import { useDisclosure } from '@/composables/useDisclosure';
import { useAuthStore } from '@/stores/auth';
import { useFlashStore } from '@/stores/flash';
import { pathIsActive, visibleNav } from '@/modules/audiences';
import { navSections } from '@/modules/candidate/nav';
import { useCopy } from '@/localization/cabinets/candidate';

const OnboardingReturn = defineAsyncComponent(() => import('@/modules/onboarding/components/OnboardingReturn.vue'));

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
const platform = usePlatformUi();
const mobileCommandTarget = ref(null);
const collapsedOverride = ref(null);
const collapsed = computed({
    get: () => collapsedOverride.value ?? platform.settings.ui_sidebar_default === 'collapsed',
    set: (value) => { collapsedOverride.value = value; },
});
const indicators = useWorkspaceIndicators('candidate');

// one unlabeled section = one tab bar
const sections = computed(() => visibleNav(navSections, { can: auth.can }));
const tabs = computed(() => sections.value.flatMap((section) => section.items));
const shortcuts = computed(() => Object.fromEntries(tabs.value.map((item) => [item.id, item])));
const mobileTabs = computed(() => tabs.value.filter((item) => item.mobileLabelKey));
const moreTabs = computed(() => tabs.value.filter((item) => !item.mobileLabelKey));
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
    if (!auth.logoutPending) router.push('/');
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <div class="candidate-shell workspace-shell flex flex-col" :data-sidebar-collapsed="collapsed">
    <PublicHeader workspace />

    <div class="candidate-header">
      <UiContainer size="page" class="flex min-h-14 items-center justify-between gap-2">
        <RouterLink v-slot="{ href, navigate }" to="/candidate" custom>
          <a :href="href" class="candidate-header__brand workspace-brand min-w-0 wrap-anywhere" @click="navigate">{{ language.text('navigation.workspace.candidate', copy.layout.brand) }}</a>
        </RouterLink>

        <div class="flex shrink-0 items-center gap-1">
          <div ref="mobileCommandTarget" class="md:hidden"></div>
          <RouterLink to="/" class="candidate-header__site hidden sm:inline-flex rounded-md px-3 py-2 text-sm" data-test="back-to-site">{{ language.text('navigation.backToSite', copy.layout.backToSite) }}</RouterLink>

          <RouterLink v-if="shortcuts.messages" :to="shortcuts.messages.to" :aria-label="language.text('navigation.unreadMessages', undefined, { count: indicators.messages.value })" class="workspace-action relative hidden min-h-9 items-center rounded-md px-2 hover:bg-surface-muted sm:inline-flex">
            <UiIcon :name="shortcuts.messages.icon" size="navigation" /><span v-if="indicators.messages.value" aria-hidden="true" class="absolute end-0 top-0 rounded bg-info-surface text-meta text-info">{{ indicators.messages.value }}</span>
          </RouterLink>
          <NotificationBell v-if="shortcuts.notifications" audience="candidate"
                :destination="shortcuts.notifications.to" :unread="indicators.notifications.value" :can-configure="auth.can('settings.own')" />
          <div ref="menuRoot" class="relative">
            <button
              ref="menuToggle"
              type="button"
              class="candidate-usermenu__button workspace-menu-action flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-md px-1 text-sm sm:px-3"
              :aria-expanded="menuOpen ? 'true' : 'false'"
              aria-controls="candidate-user-menu"
              data-test="user-menu-toggle"
              @click="flipMenu()"
            >
              <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar_url ?? auth.user?.avatar" size="sm" decorative />
              <span class="sr-only max-w-32 truncate sm:not-sr-only">{{ auth.user?.name }}</span>
              <span class="sr-only">{{ language.text('navigation.accountMenu', copy.layout.userMenu) }}</span>
              <span class="hidden sm:inline-flex"><UiIcon name="expand" size="inline" /></span>
            </button>
            <div v-if="menuOpen" id="candidate-user-menu" class="candidate-usermenu workspace-account-menu absolute end-0 mt-2 w-56 rounded-xl py-1 shadow-ui-overlay" data-test="user-menu">
              <p class="wrap-anywhere px-4 py-2 text-sm text-secondary">{{ auth.user?.email }}</p>
              <RouterLink v-if="shortcuts.profile" :to="shortcuts.profile.to" class="workspace-action workspace-menu-link workspace-menu-action"><UiIcon :name="shortcuts.profile.icon" /> {{ language.text('navigation.profileSettings') }}</RouterLink>
              <RouterLink :to="accountSessions.to" class="workspace-action workspace-menu-link workspace-menu-action"><UiIcon :name="accountSessions.icon" /> {{ language.text(accountSessions.labelKey) }}</RouterLink>
              <button type="button" class="candidate-usermenu__item workspace-menu-action block w-full px-4 py-2 text-left text-sm" data-test="logout" @click="logout"><UiIcon name="logout" class="mr-1" />{{ language.text('navigation.logout', copy.layout.logout) }}</button>
            </div>
          </div>
        </div>
      </UiContainer>

    </div>

    <UiContainer size="page" class="candidate-workspace grid items-start gap-4 pt-4">
      <nav :aria-label="language.text('navigation.candidateArea', copy.layout.navLabel)" id="candidate-sidebar" class="workspace-navigation candidate-sidebar hidden rounded-lg border border-subtle bg-surface p-3 md:block" data-test="tabs">
          <button type="button" class="workspace-action mb-2 flex min-h-9 min-w-9 items-center justify-center rounded-md text-secondary hover:bg-surface-muted"
          :aria-label="collapsed ? language.text('navigation.expand') : language.text('navigation.collapse')" :aria-expanded="!collapsed" aria-controls="candidate-sidebar" @click="collapsed = !collapsed">
          <UiIcon :name="collapsed ? 'sidebar-open' : 'sidebar-close'" size="navigation" />
        </button>
        <WorkspaceNavigationSearch :sections="sections" :mobile-target="mobileCommandTarget" class="mb-2" />
        <section v-for="section in sections" :key="section.id" class="mb-4">
          <h2 class="workspace-nav-label mb-1 px-2 text-meta font-semibold text-muted">{{ language.text(section.labelKey) }}</h2>
          <ul role="list">
            <li v-for="item in section.items" :key="item.id">
              <RouterLink v-slot="{ href, navigate }" :to="item.to" custom>
                <a :href="href" :aria-current="isActive(item) ? 'page' : undefined" :data-item="item.id"
                  :title="collapsed ? language.text(item.labelKey) : undefined"
                  class="candidate-sidebar__link workspace-nav-link flex min-h-9 items-center gap-2 rounded-md px-2 py-1 text-caption"
                  @click="navigate">
                  <UiIcon :name="item.icon" size="navigation" />
                  <span class="workspace-nav-label wrap-anywhere">{{ language.text(item.labelKey) }}</span>
                  <template v-if="item.id === 'messages' && indicators.messages.value">
                    <span aria-hidden="true" class="shrink-0 rounded bg-info-surface px-1 text-meta text-info">{{ indicators.messages.value > 99 ? '99+' : indicators.messages.value }}</span>
                    <span class="sr-only">{{ language.text('navigation.unreadMessages', undefined, { count: indicators.messages.value }) }}</span>
                  </template>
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
        <OnboardingReturn v-if="route.query.setup === '1' && route.name !== 'candidate.onboarding'" />
        <RouterView />
      </main>
      </div>
    </UiContainer>

    <Footer class="candidate-site-footer" />

    <nav :aria-label="copy.layout.mobileNavLabel" class="candidate-bottombar workspace-navigation fixed inset-x-0 bottom-0 layer-menu md:hidden" data-test="bottom-bar">
      <ul role="list" class="grid grid-cols-3 sm:grid-cols-5">
        <li v-for="item in mobileTabs" :key="item.id" class="min-w-0">
          <RouterLink v-slot="{ href, navigate }" :to="item.to" custom>
            <a
              :href="href"
              class="candidate-bottombar__link workspace-nav-link relative flex h-full min-h-11 items-center justify-center px-1 py-1 text-xs"
              :aria-current="isActive(item) ? 'page' : undefined"
              :data-item="item.id"
              @click="navigate"
            >
              <span class="flex min-w-0 items-start gap-1">
                <UiIcon :name="item.icon" size="inline" />
                <span class="min-w-0 text-start leading-tight wrap-anywhere">{{ language.text(item.mobileLabelKey) }}</span>
              </span>
              <span v-if="item.id === 'messages' && indicators.messages.value" class="absolute end-0.5 top-0 rounded bg-info-surface px-1 text-meta text-info">
                {{ indicators.messages.value < 100 ? indicators.messages.value : '99+' }}<span class="sr-only"> {{ uiText('navigation.ui.unread') }}</span>
              </span>
              <span v-if="item.soon" class="sr-only">({{ language.text('navigation.soon', copy.layout.soon) }})</span>
            </a>
          </RouterLink>
        </li>
        <li ref="moreRoot" class="col-span-2 min-w-0 border-s border-subtle sm:col-span-1">
          <button ref="moreToggle" type="button" class="flex h-full min-h-11 w-full items-center justify-center px-2 py-1 text-xs font-medium text-info"
            :class="{ 'bg-info-surface': moreTabs.some(isActive) }" :aria-expanded="moreOpen" aria-controls="candidate-more-menu" @click="flipMore()">
            <span class="flex min-w-0 items-start gap-1">
              <UiIcon name="expand" size="inline" class="rotate-180" />
              <span class="min-w-0 text-start leading-tight wrap-anywhere">{{ language.text('navigation.candidate.more') }}</span>
            </span>
          </button>
          <div v-if="moreOpen" id="candidate-more-menu" class="absolute inset-x-0 bottom-full workspace-nav-panel overflow-y-auto rounded-t-xl border border-subtle bg-surface p-3 shadow-ui-overlay">
            <div class="grid grid-cols-2 gap-1">
              <RouterLink v-for="item in moreTabs" :key="item.id" :to="item.to" :aria-current="isActive(item) ? 'page' : undefined"
                class="flex min-h-11 items-start gap-2 rounded-md p-2 text-sm text-strong hover:bg-info-surface" @click="hideMore()">
                <UiIcon :name="item.icon" class="text-info" />
                <span class="min-w-0 wrap-anywhere">{{ language.text(item.labelKey) }}</span>
              </RouterLink>
            </div>
          </div>
        </li>
      </ul>
    </nav>
  </div>
</template>
