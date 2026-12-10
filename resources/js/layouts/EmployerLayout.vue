<script setup>
import { listCompanyMemberships } from '@/modules/companies/api';
import { useWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const copy = useCopy();
const language = useLanguageStore();
import { computed, nextTick, onMounted, onUnmounted, provide, ref, watch } from 'vue';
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

const auth = useAuthStore();
const flash = useFlashStore();
const route = useRoute();
const router = useRouter();
const collapsed = ref(false);
const panelOpen = ref(false);
const panelToggle = ref(null);

const sections = computed(() => visibleNav(navSections.map((section) => ({
    ...section,
    items: section.items.filter((item) => (!item.companyAbility || canCompany(item.companyAbility))
        && (item.companyAbilities?.every(canCompany) ?? true)),
})), { can: auth.can }));
const shortcuts = computed(() => Object.fromEntries(sections.value.flatMap(({ items }) => items.map((item) => [item.id, item]))));
const companies = ref([]);
const defaultCompanyId = ref(null);
const selectedCompany = computed(() => companies.value.find((company) => String(company.id) === String(route.query.company_id ?? defaultCompanyId.value)));
const indicators = useWorkspaceIndicators('employer', selectedCompany);
const canCompany = (ability) => selectedCompany.value?.abilities?.includes(ability) ?? false;
const canPublish = computed(() => selectedCompany.value?.can_create_jobs === true);
provide('selectedEmployerCompany', selectedCompany);
const companyName = computed(() => selectedCompany.value?.name ?? language.text('navigation.company', copy.value.layout.noCompany));
const companyRoute = (path) => ({ path, query: route.query.company_id ? { company_id: route.query.company_id } : {} });

let membershipRequest;
async function loadCompanies() {
    membershipRequest?.abort();
    const request = new AbortController();
    membershipRequest = request;
    try {
        const response = await listCompanyMemberships({ signal: request.signal });
        if (request.signal.aborted) return;
        companies.value = Array.isArray(response.data) ? response.data : [];
        defaultCompanyId.value = response.default_company_id;
    } catch {
        if (!request.signal.aborted) companies.value = [];
    }
}

function closePanelOnWideLayout() {
    if (panelOpen.value && !panelToggle.value?.getClientRects().length) panelOpen.value = false;
}

onMounted(() => {
    loadCompanies();
    window.addEventListener('employer-companies-updated', loadCompanies);
    window.addEventListener('resize', closePanelOnWideLayout);
});
onUnmounted(() => {
    membershipRequest?.abort();
    window.removeEventListener('employer-companies-updated', loadCompanies);
    window.removeEventListener('resize', closePanelOnWideLayout);
});

function selectCompany(event) {
    const id = event.target.value;
    if (companies.value.some((company) => String(company.id) === id)) router.push({ path: '/employer', query: { company_id: id } });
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

    <header class="employer-topbar workspace-topbar sticky top-0 layer-menu flex min-h-14 flex-wrap items-center gap-1 px-2 py-1 sm:h-14 sm:flex-nowrap sm:gap-3 sm:px-4 sm:py-0">
      <button
        ref="panelToggle"
        type="button"
        class="workspace-action rounded p-1.5 lg:hidden"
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
      <div class="employer-topbar__company order-last w-full min-w-0 truncate px-2 pb-1 text-sm sm:order-none sm:w-auto sm:px-0 sm:pb-0" data-slot="company-name">
        <slot name="company-name">
          <select v-if="companies.length > 1 || (companies.length && !selectedCompany)" :value="selectedCompany?.id ?? ''"
            :aria-label="language.text('navigation.activeCompany')" class="max-w-full rounded-md border-subtle py-1 text-sm sm:max-w-52" @change="selectCompany">
            <option v-if="!selectedCompany" value="" disabled>{{ language.text('navigation.activeCompany') }}</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
          </select>
          <span v-else>{{ companyName }}</span>
        </slot>
      </div>

      <div class="ms-auto flex items-center gap-1">
        <RouterLink v-if="shortcuts['candidate-search']" :to="companyRoute(shortcuts['candidate-search'].to)" class="workspace-action hidden min-h-9 items-center rounded-md px-2 text-secondary hover:bg-surface-muted sm:inline-flex" :aria-label="language.text('navigation.employer.candidate-search')"><UiIcon name="search" size="navigation" /></RouterLink>
        <RouterLink v-if="shortcuts.notifications" :to="companyRoute(shortcuts.notifications.to)" class="workspace-action relative inline-flex min-h-9 items-center rounded-md px-2 text-secondary hover:bg-surface-muted" :aria-label="language.text('navigation.unreadNotifications', undefined, { count: indicators.notifications.value })">
          <UiIcon :name="shortcuts.notifications.icon" size="navigation" />
          <span v-if="indicators.notifications.value" aria-hidden="true" class="absolute end-0 top-0 rounded bg-info-surface px-0.5 text-meta text-info">{{ indicators.notifications.value }}</span>
        </RouterLink>
        <RouterLink v-if="shortcuts.inbox" v-slot="{ href, navigate }" :to="companyRoute(shortcuts.inbox.to)" custom>
          <a :href="href" class="employer-topbar__messages relative rounded p-2" :aria-label="language.text('navigation.unreadMessages', undefined, { count: indicators.messages.value })" data-test="messages-shortcut" @click="navigate">
            <UiIcon :name="shortcuts.inbox.icon" size="navigation" />
            <span class="sr-only">{{ copy.layout.messages }}</span>
            <span class="absolute -end-0.5 -top-0.5" data-slot="unread-messages"><slot name="unread-messages"><span v-if="indicators.messages.value" class="rounded bg-info-surface px-0.5 text-meta text-info">{{ indicators.messages.value }}</span></slot></span>
          </a>
        </RouterLink>

        <RouterLink v-if="canPublish" v-slot="{ href, navigate }" :to="companyRoute('/employer/jobs/new')" custom>
          <a :href="href" class="employer-cta workspace-cta inline-flex min-w-9 shrink-0 items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-sm font-semibold md:px-3"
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
            class="employer-usermenu__button workspace-menu-action flex min-h-11 min-w-11 items-center justify-center gap-1.5 rounded px-1 text-sm sm:px-2"
            :aria-expanded="menuOpen ? 'true' : 'false'"
            aria-controls="employer-user-menu"
            data-test="user-menu-toggle"
            @click="flipMenu()"
          >
            <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar" size="sm" decorative />
            <span class="sr-only max-w-40 truncate sm:not-sr-only">{{ auth.user?.name }}</span>
            <span class="sr-only">{{ language.text('navigation.accountMenu', copy.layout.userMenu) }}</span>
            <UiIcon name="expand" size="inline" class="hidden sm:inline-block" />
          </button>
          <div v-if="menuOpen" id="employer-user-menu" class="employer-usermenu workspace-account-menu absolute end-0 mt-2 w-60 rounded-md py-1 shadow-ui-overlay" data-test="user-menu">
            <p class="wrap-anywhere px-3 py-2 text-xs text-muted">{{ auth.user?.email }}</p>
            <RouterLink v-if="shortcuts.account" :to="companyRoute(shortcuts.account.to)" class="workspace-action workspace-menu-link workspace-menu-action"><UiIcon name="candidate" /> {{ language.text('navigation.profileSettings') }}</RouterLink>
            <RouterLink to="/account/sessions" class="workspace-action workspace-menu-link workspace-menu-action"><UiIcon name="security" /> {{ language.text('navigation.activeSessions') }}</RouterLink>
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
        <EmployerNavigation :sections="sections" :company-route="companyRoute" :unread-messages="indicators.messages.value" />
      </aside>

      <main id="main" tabindex="-1" class="employer-main min-w-0 flex-1 px-4 py-6 focus:outline-none lg:px-8">
        <FlashNotice class="mb-4" :notices="flash.items" :label="language.text('navigation.notifications', copy.layout.notices)" :dismiss-label="language.text('navigation.dismissNotice', copy.layout.dismissNotice)" @dismiss="flash.dismiss" />
        <RouterView />
      </main>
    </div>
  </div>
</template>
