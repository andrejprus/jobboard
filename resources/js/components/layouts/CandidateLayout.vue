<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import UiIcon from '@/components/icons/UiIcon.vue';
import WorkspaceAccountMenu from '@/components/navigation/WorkspaceAccountMenu.vue';
import WorkspaceNavigation from '@/components/navigation/WorkspaceNavigation.vue';
import WorkspaceNavigationSearch from '@/components/navigation/WorkspaceNavigationSearch.vue';
import NotificationBell from '@/components/notifications/NotificationBell.vue';
import { useDisclosure } from '@/composables/useDisclosure';
import { useWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { useCopy } from '@/localization/cabinets/candidate';
import { navigationItemIsActive, visibleNav } from '@/modules/audiences';
import { navSections } from '@/modules/candidate/nav';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import WorkspaceLayout from './WorkspaceLayout.vue';

const OnboardingReturn = defineAsyncComponent(() => import('@/modules/onboarding/components/OnboardingReturn.vue'));
const auth = useAuthStore();
const route = useRoute();
const copy = useCopy();
const language = useLanguageStore();
const { text: uiText } = language;
const mobileCommandTarget = ref(null);
const indicators = useWorkspaceIndicators('candidate');

const sections = computed(() => visibleNav(navSections, { can: auth.can }));
const tabs = computed(() => sections.value.flatMap((section) => section.items));
const shortcuts = computed(() => Object.fromEntries(tabs.value.map((item) => [item.id, item])));
const mobileTabs = computed(() => tabs.value.filter((item) => item.mobileLabelKey));
const moreTabs = computed(() => tabs.value.filter((item) => !item.mobileLabelKey));
const isActive = (item) => navigationItemIsActive(route.path, item);

const { open: moreOpen, root: moreRoot, toggle: moreToggle, hide: hideMore, flip: flipMore } = useDisclosure();
watch(() => route.fullPath, () => hideMore());
</script>

<template>
  <WorkspaceLayout audience="candidate" :labels="copy.layout">
    <template #toolbar>
      <RouterLink to="/candidate" class="workspace-brand flex min-w-0 items-center gap-2">
        <UiIcon name="candidate" size="navigation" /><span class="min-w-0 wrap-anywhere">{{ language.text('navigation.workspace.candidate', copy.layout.brand) }}</span>
      </RouterLink>
      <div class="ms-auto flex shrink-0 items-center gap-1">
        <div ref="mobileCommandTarget" class="md:hidden"></div>
        <RouterLink to="/" class="workspace-action hidden items-center gap-2 rounded-md px-3 py-2 text-sm sm:inline-flex" data-test="back-to-site">
          <UiIcon name="home" size="navigation" /><span>{{ language.text('navigation.backToSite', copy.layout.backToSite) }}</span>
        </RouterLink>
        <RouterLink v-if="shortcuts.messages" :to="shortcuts.messages.to"
          :aria-label="language.text('navigation.unreadMessages', undefined, { count: indicators.messages.value })"
          class="workspace-action relative hidden min-h-9 items-center rounded-md px-2 hover:bg-surface-muted sm:inline-flex">
          <UiIcon :name="shortcuts.messages.icon" size="navigation" />
          <span v-if="indicators.messages.value" aria-hidden="true" class="absolute end-0 top-0 rounded bg-info-surface text-meta text-info">{{ indicators.messages.value }}</span>
        </RouterLink>
        <NotificationBell v-if="shortcuts.notifications" audience="candidate" :destination="shortcuts.notifications.to"
          :unread="indicators.notifications.value" :can-configure="auth.can('settings.own')" />
        <WorkspaceAccountMenu audience="candidate" :labels="copy.layout" :settings="shortcuts.profile?.to" :settings-icon="shortcuts.profile?.icon" />
      </div>
    </template>
    <template #sidebar="{ collapsed }">
      <WorkspaceNavigationSearch :sections="sections" :mobile-target="mobileCommandTarget" class="mx-2 mt-2" />
      <WorkspaceNavigation :sections="sections" :active="navigationItemIsActive" :label="language.text('navigation.candidateArea', copy.layout.navLabel)"
        messages-item="messages" :unread-messages="indicators.messages.value" :collapsed="collapsed" class="px-2 py-4" />
    </template>
    <template v-if="$slots['profile-completeness']" #before-main>
      <aside class="mb-6" :aria-label="copy.layout.profileCompleteness" data-slot="profile-completeness">
        <slot name="profile-completeness" />
      </aside>
    </template>
    <template #before-page>
      <OnboardingReturn v-if="route.query.setup === '1' && route.name !== 'candidate.onboarding'" />
    </template>
    <template #mobile-navigation>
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
                  class="vertical-menu-item min-h-11 rounded-md p-2 text-sm text-strong hover:bg-info-surface" @click="hideMore()">
                  <UiIcon :name="item.icon" class="text-info" />
                  <span class="min-w-0 wrap-anywhere">{{ language.text(item.labelKey) }}</span>
                </RouterLink>
              </div>
            </div>
          </li>
        </ul>
      </nav>
    </template>
  </WorkspaceLayout>
</template>
