<script setup>
import { useWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { useCompanyMemberships } from '@/composables/useCompanyMemberships';
import CompanySelect from '@/components/navigation/CompanySelect.vue';
import { accountSessions, workspaceLinks } from '@/components/navigation/workspaceLinks';
import WorkspaceNavigationSearch from '@/components/navigation/WorkspaceNavigationSearch.vue';
import { usePlatformUiStore } from '@/stores/platformUi';
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const copy = useCopy();
const language = useLanguageStore();
import { computed, defineAsyncComponent, nextTick, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import SkipLink from '@/components/navigation/SkipLink.vue';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import { useDisclosure } from '@/composables/useDisclosure';
import { useAuthStore } from '@/stores/auth';
import { useFlashStore } from '@/stores/flash';
import { visibleNav } from '@/modules/audiences';
import { navSections } from '@/modules/employer/nav';
import EmployerNavigation from '@/modules/employer/components/EmployerNavigation.vue';
import { useCopy } from '@/localization/cabinets/employer';

const OnboardingReturn = defineAsyncComponent(() => import('@/modules/onboarding/components/OnboardingReturn.vue'));

const auth = useAuthStore();
const flash = useFlashStore();
const route = useRoute();
const router = useRouter();
const platform = usePlatformUiStore();
const collapsedOverride = ref(null);
const collapsed = computed({
    get: () => collapsedOverride.value ?? platform.settings.ui_sidebar_default === 'collapsed',
    set: (value) => { collapsedOverride.value = value; },
});
const panelOpen = ref(false);
const panelToggle = ref(null);

const sections = computed(() => visibleNav(navSections.map((section) => ({
    ...section,
    items: section.items.filter((item) => (!item.companyAbility || canCompany(item.companyAbility))
        && (item.companyAbilities?.every(canCompany) ?? true)),
})), { can: auth.can }));
const shortcuts = computed(() => Object.fromEntries(sections.value.flatMap(({ items }) => items.map((item) => [item.id, item]))));
const { companies, defaultCompanyId } = useCompanyMemberships();
const selectedCompany = computed(() => companies.value.find((company) => String(company.id) === String(route.query.company_id ?? defaultCompanyId.value)));
const indicators = useWorkspaceIndicators('employer', selectedCompany);
const canCompany = (ability) => selectedCompany.value?.abilities?.includes(ability) ?? false;
const canPublish = computed(() => selectedCompany.value?.can_create_jobs === true);
provide('selectedEmployerCompany', selectedCompany);
const companyName = computed(() => selectedCompany.value?.name ?? language.text('navigation.company', copy.value.layout.noCompany));
const companyRoute = (path) => ({ path, query: route.query.company_id ? { company_id: route.query.company_id } : {} });

watch(selectedCompany, (company) => {
    if (company) auth.navigationCompanyId = company.id;
}, { immediate: true });

function closePanelOnWideLayout() {
    if (panelOpen.value && !panelToggle.value?.getClientRects().length) panelOpen.value = false;
}

onMounted(() => {
    window.addEventListener('resize', closePanelOnWideLayout);
});
onUnmounted(() => {
    window.removeEventListener('resize', closePanelOnWideLayout);
});

function selectCompany(id) {
    if (companies.value.some((company) => company.id === id)) router.push({ path: '/employer', query: { company_id: id } });
}

const { open: menuOpen, root: menuRoot, toggle: menuToggle, hide: hideMenu, flip: flipMenu } = useDisclosure();

async function followMobileLink() {
    panelOpen.value = false;
    await nextTick();
    await nextTick();
    document.getElementById('main')?.focus();
}

watch(() => route.fullPath, () => {
    hideMenu();
    panelOpen.value = false;
});

async function logout() {
    hideMenu();
    await auth.logout();
    router.push('/');
}
</script>

<template>
  <div class="employer-shell workspace-shell" :data-sidebar-collapsed="collapsed">
    <SkipLink />

    <header class="employer-topbar workspace-topbar sticky top-0 layer-menu grid min-h-14 items-center gap-1 px-3 py-1 sm:flex sm:h-14 sm:gap-3 sm:px-6 sm:py-0 lg:px-8">
      <button
        ref="panelToggle"
        type="button"
        class="workspace-action rounded p-2 lg:hidden"
        :aria-label="panelOpen ? language.text('navigation.close', copy.layout.closeNav) : language.text('navigation.open', copy.layout.openNav)"
        aria-haspopup="dialog"
        :aria-expanded="panelOpen ? 'true' : 'false'"
        data-test="panel-toggle"
        @click="panelOpen = true"
      >
        <UiIcon :name="panelOpen ? 'close' : 'menu'" size="primary" />
      </button>

      <button type="button" class="workspace-action hidden min-h-9 min-w-9 items-center justify-center rounded-md text-secondary hover:bg-surface-muted lg:inline-flex"
        :aria-label="collapsed ? language.text('navigation.expand') : language.text('navigation.collapse')" :aria-expanded="!collapsed" aria-controls="employer-sidebar" @click="collapsed = !collapsed">
        <UiIcon :name="collapsed ? 'sidebar-open' : 'sidebar-close'" size="navigation" />
      </button>
      <RouterLink v-slot="{ href, navigate }" :to="companyRoute('/employer')" custom>
        <a :href="href" class="employer-topbar__brand workspace-brand hidden sm:block" @click="navigate">{{ copy.layout.brand }}</a>
      </RouterLink>
      <div class="employer-topbar__company min-w-0 truncate px-2 text-sm sm:px-0" data-slot="company-name">
        <slot name="company-name">
          <CompanySelect v-if="companies.length > 1 || (companies.length && !selectedCompany)" :companies="companies"
            :selected="selectedCompany?.id" class="sm:max-w-52" @select="selectCompany" />
          <span v-else>{{ companyName }}</span>
        </slot>
      </div>

      <div class="col-span-2 flex min-w-0 flex-wrap items-center justify-end gap-1 sm:ms-auto sm:flex-nowrap">
        <RouterLink v-if="shortcuts.notifications" :to="companyRoute(shortcuts.notifications.to)" class="workspace-action relative inline-flex min-h-9 items-center rounded-md px-2 text-secondary hover:bg-surface-muted" :aria-label="language.text('navigation.unreadNotifications', undefined, { count: indicators.notifications.value })">
          <UiIcon :name="shortcuts.notifications.icon" size="navigation" />
          <span v-if="indicators.notifications.value" aria-hidden="true" class="absolute end-0 top-0 rounded bg-info-surface px-1 text-meta text-info">{{ indicators.notifications.value }}</span>
        </RouterLink>
        <RouterLink v-if="shortcuts.inbox" v-slot="{ href, navigate }" :to="companyRoute(shortcuts.inbox.to)" custom>
          <a :href="href" class="employer-topbar__messages workspace-action relative inline-flex items-center justify-center rounded-md p-2" :aria-label="language.text('navigation.unreadMessages', undefined, { count: indicators.messages.value })" data-test="messages-shortcut" @click="navigate">
            <UiIcon :name="shortcuts.inbox.icon" size="navigation" />
            <span class="sr-only">{{ copy.layout.messages }}</span>
            <span class="absolute -end-0.5 -top-0.5" data-slot="unread-messages"><slot name="unread-messages"><span v-if="indicators.messages.value" class="rounded bg-info-surface px-1 text-meta text-info">{{ indicators.messages.value }}</span></slot></span>
          </a>
        </RouterLink>

        <RouterLink v-if="canPublish" v-slot="{ href, navigate }" :to="companyRoute(workspaceLinks.employer.publish.to)" custom>
          <a :href="href" class="employer-cta workspace-cta inline-flex min-w-9 shrink-0 items-center justify-center gap-2 rounded-md px-2 py-2 text-sm font-semibold md:px-3"
            :aria-label="language.text('navigation.postJob', copy.layout.postJob)" data-test="post-job" @click="navigate">
            <UiIcon name="add" size="button" />
            <span class="hidden md:inline">{{ language.text('navigation.postJob', copy.layout.postJob) }}</span>
          </a>
        </RouterLink>

        <LanguageSelect />
        <div ref="menuRoot" class="relative">
          <button
            ref="menuToggle"
            type="button"
            class="employer-usermenu__button workspace-menu-action flex min-h-11 min-w-11 items-center justify-center gap-2 rounded px-1 text-sm sm:px-2"
            :aria-expanded="menuOpen ? 'true' : 'false'"
            aria-controls="employer-user-menu"
            data-test="user-menu-toggle"
            @click="flipMenu()"
          >
            <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar" size="sm" decorative />
            <span class="sr-only max-w-40 truncate sm:not-sr-only">{{ auth.user?.name }}</span>
            <span class="sr-only">{{ language.text('navigation.accountMenu', copy.layout.userMenu) }}</span>
            <span class="hidden sm:inline-flex"><UiIcon name="expand" size="inline" /></span>
          </button>
          <div v-if="menuOpen" id="employer-user-menu" class="employer-usermenu workspace-account-menu absolute end-0 mt-2 w-60 rounded-md py-1 shadow-ui-overlay" data-test="user-menu">
            <p class="wrap-anywhere px-3 py-2 text-sm text-secondary">{{ auth.user?.email }}</p>
            <RouterLink v-if="shortcuts.account" :to="companyRoute(shortcuts.account.to)" class="workspace-action workspace-menu-link workspace-menu-action"><UiIcon name="candidate" /> {{ language.text('navigation.profileSettings') }}</RouterLink>
            <RouterLink :to="accountSessions.to" class="workspace-action workspace-menu-link workspace-menu-action"><UiIcon :name="accountSessions.icon" /> {{ language.text(accountSessions.labelKey) }}</RouterLink>
            <button type="button" class="employer-usermenu__item workspace-menu-action block w-full px-3 py-2 text-left text-sm" data-test="logout" @click="logout"><UiIcon name="logout" class="mr-1" />{{ language.text('navigation.logout', copy.layout.logout) }}</button>
          </div>
        </div>
      </div>
    </header>

    <UiDrawer v-model:open="panelOpen" :side="language.direction === 'rtl' ? 'right' : 'left'" size="sm"
      :title="language.text('navigation.employerArea', copy.layout.navLabel)" :close-label="language.text('navigation.close', copy.layout.closeNav)">
      <EmployerNavigation :sections="sections" :company-route="companyRoute" :unread-messages="indicators.messages.value" @follow="followMobileLink" />
    </UiDrawer>

    <div class="lg:flex">
      <aside
        id="employer-sidebar"
        class="employer-sidebar workspace-sidebar workspace-navigation hidden lg:sticky lg:block lg:shrink-0 lg:overflow-y-auto"
        data-test="employer-sidebar"
      >
        <WorkspaceNavigationSearch :sections="sections" :destination="companyRoute" class="mx-2 mt-2" />
        <EmployerNavigation :sections="sections" :company-route="companyRoute" :unread-messages="indicators.messages.value" :collapsed="collapsed" />
      </aside>

      <main id="main" tabindex="-1" class="employer-main min-w-0 flex-1 px-3 py-6 focus:outline-none sm:px-6 lg:px-8">
        <FlashNotice class="mb-4" :notices="flash.items" :label="language.text('navigation.notifications', copy.layout.notices)" :dismiss-label="language.text('navigation.dismissNotice', copy.layout.dismissNotice)" @dismiss="flash.dismiss" />
        <OnboardingReturn v-if="route.query.setup === '1' && route.name !== 'employer.onboarding'" />
        <RouterView />
      </main>
    </div>
  </div>
</template>
