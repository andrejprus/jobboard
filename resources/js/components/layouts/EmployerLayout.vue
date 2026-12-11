<script setup>
import { pagePath } from '../../router/pagePath.ts';
import UiButton from '@/components/ui/UiButton.vue';
import { computed, defineAsyncComponent, nextTick, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiIcon from '@/components/icons/UiIcon.vue';
import CompanySelect from '@/components/navigation/CompanySelect.vue';
import WorkspaceAccountMenu from '@/components/navigation/WorkspaceAccountMenu.vue';
import WorkspaceNavigation from '@/components/navigation/WorkspaceNavigation.vue';
import { workspaceLinks } from '@/components/navigation/workspaceLinks';
import NotificationBell from '@/components/notifications/NotificationBell.vue';
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import { useCompanyMemberships } from '@/composables/useCompanyMemberships';
import { useWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { useCopy } from '@/localization/cabinets/employer';
import { pathIsActive, visibleNav } from '@/modules/audiences';
import { navSections } from '@/modules/employer/nav';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import WorkspaceLayout from './WorkspaceLayout.vue';

const OnboardingReturn = defineAsyncComponent(() => import('@/modules/onboarding/components/OnboardingReturn.vue'));

const copy = useCopy();
const language = useLanguageStore();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const mobileCommandTarget = ref(null);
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
    if (companies.value.some((company) => company.id === id)) router.push({ path: pagePath('employer.dashboard'), query: { company_id: id } });
}
async function followMobileLink() {
    panelOpen.value = false;
    await nextTick();
    await nextTick();
    document.getElementById('main')?.focus();
}

watch(() => route.fullPath, () => { panelOpen.value = false; });

function isNavigationActive(path, item) {
    if (item.id === 'candidates') return path === item.to || route.name === 'employer.applications.show';
    return pathIsActive(path, item.to, item);
}
</script>

<template>
  <WorkspaceLayout audience="employer" :labels="copy.layout">
    <template #navigation-toggle>
      <UiButton unstyled
        :ref="el => { panelToggle = el && '$el' in el ? el.$el : null }"
        type="button"
        class="workspace-action rounded p-2 lg:hidden"
        :aria-label="panelOpen ? language.text('navigation.close', copy.layout.closeNav) : language.text('navigation.open', copy.layout.openNav)"
        aria-haspopup="dialog"
        :aria-expanded="panelOpen ? 'true' : 'false'"
        data-test="panel-toggle"
        @click="panelOpen = true"
      >
        <UiIcon :name="panelOpen ? 'close' : 'menu'" size="primary" />
      </UiButton>
    </template>
    <template #toolbar>
      <RouterLink v-slot="{ href, navigate }" :to="companyRoute(pagePath('employer.dashboard'))" custom>
        <a :href="href" class="employer-topbar__brand workspace-brand hidden items-center gap-2 sm:inline-flex" @click="navigate">
          <UiIcon name="jobs" size="navigation" /><span>{{ copy.layout.brand }}</span>
        </a>
      </RouterLink>
      <div class="employer-topbar__company min-w-0 truncate px-2 text-sm sm:px-0" data-slot="company-name">
        <slot name="company-name">
          <CompanySelect v-if="companies.length > 1 || (companies.length && !selectedCompany)" :companies="companies"
            :selected="selectedCompany?.id" class="sm:max-w-52" @select="selectCompany" />
          <span v-else>{{ companyName }}</span>
        </slot>
      </div>

      <div class="col-span-2 flex min-w-0 flex-wrap items-center justify-end gap-1 sm:ms-auto sm:flex-nowrap">
        <div ref="mobileCommandTarget" class="me-auto sm:me-0 lg:hidden"></div>
        <NotificationBell v-if="shortcuts.notifications" audience="employer" :company-id="selectedCompany?.id"
                :destination="companyRoute(shortcuts.notifications.to)" :unread="indicators.notifications.value" :can-configure="auth.can('settings.own')" />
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

        <WorkspaceAccountMenu audience="employer" :labels="copy.layout"
          :settings="shortcuts.account ? companyRoute(shortcuts.account.to) : undefined" :settings-icon="shortcuts.account?.icon" />
      </div>
    </template>
    <template #sidebar="{ collapsed }">
      <WorkspaceNavigation searchable :mobile-target="mobileCommandTarget" :sections="sections" :label="language.text('navigation.employerArea', copy.layout.navLabel)"
        :destination="companyRoute" :active="isNavigationActive" messages-item="inbox" :unread-messages="indicators.messages.value"
        :collapsed="collapsed" back-to-site class="px-2 py-4" />
    </template>
    <template #before-page>
      <OnboardingReturn v-if="route.query.setup === '1' && route.name !== 'employer.onboarding'" />
    </template>
    <template #mobile-navigation>
      <UiDrawer v-model:open="panelOpen" :side="language.direction === 'rtl' ? 'right' : 'left'" size="sm"
        :title="language.text('navigation.employerArea', copy.layout.navLabel)" :close-label="language.text('navigation.close', copy.layout.closeNav)">
        <WorkspaceNavigation :sections="sections" :label="language.text('navigation.employerArea', copy.layout.navLabel)"
          :destination="companyRoute" :active="isNavigationActive" messages-item="inbox" :unread-messages="indicators.messages.value"
          back-to-site class="px-2 py-4" @follow="followMobileLink" />
      </UiDrawer>
    </template>
  </WorkspaceLayout>
</template>
