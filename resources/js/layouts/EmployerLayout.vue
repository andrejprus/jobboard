<script setup>
import { useWorkspaceIndicators } from '@/components/navigation/useWorkspaceIndicators';
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import UiAvatar from '@/components/ui/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import SkipLink from '@/components/navigation/SkipLink.vue';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import { useDisclosure } from '@/components/navigation/useDisclosure';
import { useAuthStore } from '@/stores/auth';
import { useFlashStore } from '@/stores/flash';
import { pathIsActive, visibleNav } from '@/modules/audiences';
import { navSections } from '@/modules/employer/nav';
import { copy } from '@/modules/employer/copy';
import employerApi from '@/modules/employer/api';

// The hiring workspace: a light sidebar of hiring sections, a top bar with the company name, the
// unread-messages shortcut and the primary "Post a job" button. Below lg the sidebar folds into a
// panel under the top bar. Nothing here is shared with the other cabinets.
//
// Slots, wired later by the pages that know the values:
//   company-name     replaces the company name shown at the left of the top bar
//   unread-messages  the unread count badge on the messages shortcut
const auth = useAuthStore();
const flash = useFlashStore();
const route = useRoute();
const router = useRouter();
const collapsed = ref(false);
const indicators = useWorkspaceIndicators('employer');

const sections = computed(() => visibleNav(navSections.map((section) => ({
    ...section,
    items: section.items.filter((item) => !item.companyAbility ||
        (companyAvailable.value && (!Array.isArray(selectedCompany.value?.abilities) || selectedCompany.value.abilities.includes(item.companyAbility)))),
})), { can: auth.can }));
const isActive = (item) => pathIsActive(route.path, item.to, item);
const companies = ref([]);
const defaultCompanyId = ref(null);
const selectedCompany = computed(() => companies.value.find((company) => String(company.id) === String(route.query.company_id ?? defaultCompanyId.value)));
const companyAvailable = computed(() => !route.query.company_id || Boolean(selectedCompany.value));
provide('selectedEmployerCompany', selectedCompany);
const companyName = computed(() => selectedCompany.value?.name ?? auth.user?.company?.name ?? language.text('navigation.company', copy.layout.noCompany));
const companyRoute = (path) => ({ path, query: route.query.company_id ? { company_id: route.query.company_id } : {} });

async function loadCompanies() {
    try {
        const response = await employerApi.get('/companies');
        companies.value = Array.isArray(response.data) ? response.data : [];
        defaultCompanyId.value = response.default_company_id;
    } catch {
        companies.value = [];
    }
}

onMounted(() => {
    loadCompanies();
    window.addEventListener('employer-companies-updated', loadCompanies);
});
onUnmounted(() => window.removeEventListener('employer-companies-updated', loadCompanies));

function selectCompany(event) {
    router.push({ path: '/employer', query: { company_id: event.target.value } });
}

const { open: panelOpen, toggle: panelToggle, flip: flipPanel, hide: hidePanel } = useDisclosure();
const { open: menuOpen, root: menuRoot, toggle: menuToggle, hide: hideMenu, flip: flipMenu } = useDisclosure();

watch(() => route.fullPath, () => {
    hideMenu();
    hidePanel();
});

async function logout() {
    hideMenu();
    await auth.logout();
    router.push('/');
}
</script>

<template>
  <div class="employer-shell min-h-screen" :data-sidebar-collapsed="collapsed">
    <SkipLink />

    <header class="employer-topbar sticky top-0 z-30 flex h-14 items-center gap-1 px-2 sm:gap-3 sm:px-4">
      <button
        ref="panelToggle"
        type="button"
        class="rounded p-1.5 lg:hidden"
        :aria-label="panelOpen ? language.text('navigation.close', copy.layout.closeNav) : language.text('navigation.open', copy.layout.openNav)"
        aria-controls="employer-sidebar"
        :aria-expanded="panelOpen ? 'true' : 'false'"
        data-test="panel-toggle"
        @click="flipPanel()"
      >
        <UiIcon :name="panelOpen ? 'close' : 'menu'" size="primary" />
      </button>

      <button type="button" class="workspace-action hidden min-h-9 min-w-9 items-center justify-center rounded-md text-secondary hover:bg-surface-muted lg:inline-flex"
        :aria-label="collapsed ? language.text('navigation.expand') : language.text('navigation.collapse')" :aria-expanded="!collapsed" aria-controls="employer-sidebar" @click="collapsed = !collapsed">
        <UiIcon :name="collapsed ? 'sidebar-open' : 'sidebar-close'" size="navigation" />
      </button>
      <RouterLink v-slot="{ href, navigate }" :to="companyRoute('/employer')" custom>
        <a :href="href" class="employer-topbar__brand hidden sm:block" @click="navigate">{{ copy.layout.brand }}</a>
      </RouterLink>
      <div class="employer-topbar__company min-w-0 truncate" data-slot="company-name">
        <slot name="company-name">
          <select v-if="companies.length > 1" :value="selectedCompany?.id" :aria-label="language.text('navigation.activeCompany')" class="max-w-full rounded-md border-subtle py-1 text-sm sm:max-w-52" @change="selectCompany">
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
          </select>
          <span v-else>{{ companyName }}</span>
        </slot>
      </div>

      <div class="ml-auto flex items-center gap-1">
        <RouterLink :to="companyRoute('/employer/candidate-search')" v-if="companyAvailable && (!selectedCompany?.abilities || selectedCompany.abilities.includes('candidates.search'))" class="workspace-action hidden min-h-9 items-center rounded-md px-2 text-secondary hover:bg-surface-muted sm:inline-flex" :aria-label="language.text('navigation.employer.candidate-search')"><UiIcon name="search" size="navigation" /></RouterLink>
        <RouterLink :to="companyRoute('/employer/notifications')" class="workspace-action relative inline-flex min-h-9 items-center rounded-md px-2 text-secondary hover:bg-surface-muted" :aria-label="language.text('navigation.unreadNotifications', undefined, { count: indicators.notifications.value })">
          <UiIcon name="notifications" size="navigation" />
          <span v-if="indicators.notifications.value" aria-hidden="true" class="absolute right-0 top-0 rounded bg-info-surface px-0.5 text-meta text-info">{{ indicators.notifications.value }}</span>
        </RouterLink>
        <RouterLink v-slot="{ href, navigate }" :to="companyRoute('/employer/messages')" custom>
          <a :href="href" class="employer-topbar__messages relative rounded p-2" :aria-label="language.text('navigation.unreadMessages', undefined, { count: indicators.messages.value })" data-test="messages-shortcut" @click="navigate">
            <UiIcon name="messages" size="navigation" />
            <span class="sr-only">{{ copy.layout.messages }}</span>
            <span class="absolute -right-0.5 -top-0.5" data-slot="unread-messages"><slot name="unread-messages"><span v-if="indicators.messages.value" class="rounded bg-info-surface px-0.5 text-meta text-info">{{ indicators.messages.value }}</span></slot></span>
          </a>
        </RouterLink>

        <RouterLink v-if="companyAvailable && selectedCompany?.can_create_jobs !== false" v-slot="{ href, navigate }" :to="companyRoute('/employer/jobs/new')" custom>
          <a :href="href" class="employer-cta inline-flex min-w-9 shrink-0 items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-sm font-semibold md:px-3"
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
            class="employer-usermenu__button flex items-center gap-1.5 rounded px-2 py-1.5 text-sm"
            :aria-expanded="menuOpen ? 'true' : 'false'"
            aria-controls="employer-user-menu"
            data-test="user-menu-toggle"
            @click="flipMenu()"
          >
            <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar" size="sm" decorative />
            <span class="sr-only max-w-40 truncate sm:not-sr-only">{{ auth.user?.name }}</span>
            <span class="sr-only">{{ language.text('navigation.accountMenu', copy.layout.userMenu) }}</span>
            <UiIcon name="expand" size="inline" />
          </button>
          <div v-if="menuOpen" id="employer-user-menu" class="employer-usermenu absolute right-0 mt-2 w-60 rounded-md py-1 shadow-ui-overlay" data-test="user-menu">
            <p class="wrap-anywhere px-3 py-2 text-xs text-muted">{{ auth.user?.email }}</p>
            <RouterLink to="/employer/settings" class="workspace-action flex items-center gap-2 rounded-md px-3 py-2 text-sm text-secondary hover:bg-surface-muted"><UiIcon name="candidate" /> {{ language.text('navigation.profileSettings') }}</RouterLink>
            <RouterLink to="/account/sessions" class="workspace-action flex items-center gap-2 rounded-md px-3 py-2 text-sm text-secondary hover:bg-surface-muted"><UiIcon name="security" /> {{ language.text('navigation.activeSessions') }}</RouterLink>
            <button type="button" class="employer-usermenu__item block w-full px-3 py-2 text-left text-sm" data-test="logout" @click="logout"><UiIcon name="logout" class="mr-1" />{{ language.text('navigation.logout', copy.layout.logout) }}</button>
          </div>
        </div>
      </div>
    </header>

    <div class="lg:flex">
      <aside
        id="employer-sidebar"
        class="employer-sidebar workspace-navigation lg:sticky lg:top-14 lg:block lg:h-[calc(100vh-3.5rem)] lg:w-60 lg:shrink-0 lg:overflow-y-auto"
        :class="panelOpen ? 'block' : 'hidden'"
        data-test="employer-sidebar"
      >
        <nav :aria-label="language.text('navigation.employerArea', copy.layout.navLabel)" class="px-3 py-4">
          <section v-for="section in sections" :key="section.id" class="employer-sidebar__section" :data-section="section.id">
            <h2 v-if="section.label" class="employer-sidebar__heading px-3">{{ language.text('navigation.employer.section.' + section.id, section.label) }}</h2>
            <ul role="list" class="space-y-0.5">
              <li v-for="item in section.items" :key="item.id">
                <RouterLink v-slot="{ href, navigate }" :to="companyRoute(item.to)" custom>
                  <a
                    :href="href"
                    class="employer-sidebar__link flex items-center justify-between gap-2 rounded-md px-3 py-2 text-sm"
                    :aria-current="isActive(item) ? 'page' : undefined"
                  :data-item="item.id"
                    @click="navigate"
                  >
                    <UiIcon :name="item.icon" size="navigation" />
                  <span class="workspace-nav-label min-w-0 flex-1 wrap-anywhere">{{ language.text('navigation.employer.' + item.id, item.label) }}</span>
                    <span v-if="item.id === 'inbox' && indicators.messages.value" class="rounded bg-info-surface px-1 text-meta text-info">{{ language.text('navigation.unreadMessages', undefined, { count: indicators.messages.value }) }}</span>
                    <span v-if="item.soon" class="employer-sidebar__soon shrink-0 rounded-full px-2" data-test="soon-badge">{{ language.text('navigation.soon', copy.layout.soon) }}</span>
                  </a>
                </RouterLink>
              </li>
            </ul>
          </section>
          <RouterLink to="/" class="employer-sidebar__link mt-6 flex items-center rounded-md px-3 py-2 text-sm" data-test="back-to-site">{{ language.text('navigation.backToSite', copy.layout.backToSite) }}</RouterLink>
        </nav>
      </aside>

      <main id="main" tabindex="-1" class="employer-main min-w-0 flex-1 px-4 py-6 focus:outline-none lg:px-8">
        <FlashNotice class="mb-4" :notices="flash.items" :label="language.text('navigation.notifications', copy.layout.notices)" :dismiss-label="language.text('navigation.dismissNotice', copy.layout.dismissNotice)" @dismiss="flash.dismiss" />
        <RouterView />
      </main>
    </div>
  </div>
</template>

<style scoped>
.employer-shell {
  --workspace-sidebar-width: 15rem;
  background: var(--ui-color-canvas);
}
.employer-shell[data-sidebar-collapsed='true'] { --workspace-sidebar-width: 4.5rem; }
.employer-sidebar, .employer-topbar, .employer-usermenu { background: var(--ui-color-surface); color: var(--ui-color-text); }
.employer-sidebar { border-right: 1px solid var(--ui-color-border); }
.employer-topbar, .employer-sidebar__brand { border-bottom: 1px solid var(--ui-color-border); }
.employer-sidebar__brand-link, .employer-topbar__brand { font-weight: 650; color: var(--ui-color-text); }
.employer-topbar__company { color: var(--ui-color-text-secondary); font-size: var(--ui-font-secondary); }
.employer-sidebar__heading { color: var(--ui-color-text-muted); font-weight: 650; font-size: var(--ui-font-meta); margin-block: 0.25rem; }
.employer-sidebar__section + .employer-sidebar__section { margin-block-start: 1.25rem; }
.employer-sidebar__link { color: var(--ui-color-text-secondary); min-block-size: var(--ui-control-height-compact); font-size: var(--ui-font-secondary); }
.employer-sidebar__link:hover, .employer-usermenu__button:hover, .employer-usermenu__item:hover { background: var(--ui-color-surface-muted); }
.employer-sidebar__link[aria-current='page'] { background: var(--ui-color-info-bg); color: var(--ui-color-info); font-weight: 650; box-shadow: inset 3px 0 var(--ui-color-focus); }
.employer-sidebar__soon { color: var(--ui-color-text-muted); font-size: var(--ui-font-meta); }
.employer-sidebar__footer, .employer-usermenu { border: 1px solid var(--ui-color-border); }
.employer-backdrop { background: var(--ui-color-overlay); }
.employer-cta { color: var(--ui-color-on-primary); background: var(--ui-color-primary); min-block-size: var(--ui-control-height-compact); }
.employer-cta:hover { background: var(--ui-color-primary-hover); }
.employer-cta:active { background: var(--ui-color-primary-active); }
@media (min-width: 1024px) {
  .employer-sidebar { width: var(--workspace-sidebar-width); }
  .admin-body { padding-left: var(--workspace-sidebar-width); }
  [data-sidebar-collapsed='true'] .workspace-nav-label, [data-sidebar-collapsed='true'] .employer-sidebar__heading, [data-sidebar-collapsed='true'] .employer-sidebar__brand-link { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
  [data-sidebar-collapsed='true'] .employer-sidebar__link[data-item] { justify-content: center; }
}
</style>
