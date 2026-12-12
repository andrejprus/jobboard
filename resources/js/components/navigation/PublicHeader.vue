<script setup>
import NavigationLink from '@/components/navigation/NavigationLink.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { computed, defineAsyncComponent, nextTick, onMounted, onUnmounted, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import SkipLink from '@/components/navigation/SkipLink.vue';
import { accountSessions, workspaceLinks } from '@/components/navigation/workspaceLinks';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import PublicAccountMenu from './PublicAccountMenu.vue';
import SiteBrandLink from './SiteBrandLink.vue';
import PublicNavigationLinks from './PublicNavigationLinks.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { guestLinks, publicLinks, orderPublicNavigation } from '@/modules/public/nav';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';

const CompanySelect = defineAsyncComponent(() => import('@/components/navigation/CompanySelect.vue'));
const PublicHeaderAccountData = defineAsyncComponent(() => import('./PublicHeaderAccountData.vue'));
const UiDrawer = defineAsyncComponent(() => import('@/components/overlays/UiDrawer.vue'));
const props = defineProps({ workspace: Boolean, cabinetLabel: { type: String, default: '' } });
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const route = useRoute();
const router = useRouter();
const mobileMenuOpen = ref(false);
const desktopQuery = globalThis.matchMedia?.('(min-width: 64rem)');
const desktopNavigation = ref(desktopQuery?.matches ?? true);
const tabletQuery = globalThis.matchMedia?.('(min-width: 40rem)');
const tabletNavigation = ref(tabletQuery?.matches ?? true);
const header = ref(null);
const menuTrigger = ref(null);
const guest = computed(() => !props.workspace && !auth.isAuthenticated);
const showAccount = computed(() => !props.workspace && auth.isAuthenticated);
const cabinetIcon = computed(() => ({ admin: 'admin', candidate: 'candidate', employer: 'companies' }[auth.cabinet] ?? 'profile'));
const platform = usePlatformUi();
const emptyAccountData = () => ({ companies: [], defaultCompanyId: null, messages: 0, notifications: 0 });
const accountData = shallowRef(emptyAccountData());
const companies = computed(() => accountData.value.companies);
const defaultCompanyId = computed(() => accountData.value.defaultCompanyId);
const explicitCompany = computed(() => companies.value.find(({ id }) => id === auth.navigationCompanyId));
const activeCompany = computed(() => explicitCompany.value ?? companies.value.find(({ id }) => id === defaultCompanyId.value) ?? companies.value[0]);
const audience = computed(() => !props.workspace && (auth.isEmployer || auth.isSeeker) ? auth.cabinet : null);
watch([audience, () => auth.user?.id], () => { accountData.value = emptyAccountData(); }, { flush: 'sync' });

function companyTarget(path, company = activeCompany.value) {
    return auth.isEmployer && company && company.id !== defaultCompanyId.value
        ? { path, query: { company_id: company.id } }
        : { path };
}

const cabinetTarget = computed(() => companyTarget(auth.homePath));
const navigation = computed(() => {
    const search = workspaceLinks.employer.candidateSearch;
    const registrationPage = ['register', 'register-candidate', 'register-employer'].includes(String(route.name));
    const items = orderPublicNavigation(platform.settings.public_header_order).filter(({ id }) => (id !== 'companies' || platform.settings.ui_company_navigation)
        && (id !== 'contact' || !registrationPage) && !platform.settings.public_header_hidden.includes(id))
        .map((item) => ({ ...item, icon: platform.settings.public_header_icons?.[item.id] ?? item.icon }));
    return auth.isEmployer && activeCompany.value?.abilities?.includes(search.companyAbility)
        ? [...items, { ...search, id: 'candidate-search', to: companyTarget(search.to) }]
        : items;
});
const publish = computed(() => {
    if (!auth.isEmployer) return null;
    const company = activeCompany.value?.can_create_jobs === true ? activeCompany.value :
        explicitCompany.value ? undefined : companies.value.find(({ can_create_jobs }) => can_create_jobs === true);
    return company ? { ...workspaceLinks.employer.publish, to: companyTarget(workspaceLinks.employer.publish.to, company) } : null;
});
const profile = computed(() => workspaceLinks[auth.cabinet]?.profile);
const accountLinks = computed(() => {
    const item = profile.value;
    return item && (!item.ability || auth.can(item.ability))
        ? [{ ...item, labelKey: 'navigation.profileSettings', to: companyTarget(item.to) }, accountSessions]
        : [accountSessions];
});
const activity = computed(() => {
    const links = workspaceLinks[audience.value];
    if (!links || (auth.isEmployer && !activeCompany.value)) return [];
    return [
        { ...links.messages, count: accountData.value.messages, countKey: 'navigation.unreadMessages' },
        { ...links.notifications, count: accountData.value.notifications, countKey: 'navigation.unreadNotifications' },
    ];
});

function setMenuTrigger(button) {
    menuTrigger.value = button?.$el ?? null;
}

function selectCompany(id) {
    if (companies.value.some((company) => company.id === id)) auth.navigationCompanyId = id;
}

async function onTabletBreakpoint(event) {
    const current = document.activeElement;
    const linkFocused = guest.value && header.value?.contains(current) && current?.closest('.public-navigation-link');
    tabletNavigation.value = event.matches;
    await nextTick();
    if (linkFocused && !current?.isConnected) menuTrigger.value?.focus();
}

async function onNavigationBreakpoint(event) {
    const previousFocus = document.activeElement;
    const focusInHeader = header.value?.contains(previousFocus);
    const leavingDrawer = mobileMenuOpen.value || previousFocus === menuTrigger.value;
    desktopNavigation.value = event.matches;
    if (event.matches) mobileMenuOpen.value = false;
    await nextTick();
    if (event.matches && leavingDrawer) header.value?.querySelector('.public-navigation-link')?.focus();
    if (!event.matches && focusInHeader && !previousFocus?.isConnected) menuTrigger.value?.focus();
}

async function followMobile() {
    mobileMenuOpen.value = false;
    await nextTick();
    await nextTick();
    document.getElementById('main')?.focus();
}

async function logout() {
    mobileMenuOpen.value = false;
    await auth.logout();
    if (!auth.logoutPending) await router.push(publicLinks.home.to);
}

watch(() => route.fullPath, () => { mobileMenuOpen.value = false; });
onMounted(() => {
    desktopQuery?.addEventListener('change', onNavigationBreakpoint);
    tabletQuery?.addEventListener('change', onTabletBreakpoint);
});
onUnmounted(() => {
    desktopQuery?.removeEventListener('change', onNavigationBreakpoint);
    tabletQuery?.removeEventListener('change', onTabletBreakpoint);
});
</script>

<template>
  <header ref="header" data-test="site-header" class="border-b border-subtle bg-surface">
    <PublicHeaderAccountData v-if="audience" :key="auth.user?.id" :audience="audience" :company="activeCompany" @update="accountData = $event" />
    <SkipLink />
    <UiContainer as="nav" size="page" class="public-navigation whitespace-nowrap" :aria-label="t('navigation.ui.global')">
      <div class="public-navigation-bar flex min-w-0 items-center gap-2 py-1 sm:gap-3">
        <SiteBrandLink :wrap="guest" />
        <PublicNavigationLinks v-if="desktopNavigation && workspace" :links="navigation" />
        <div class="ms-auto flex min-w-0 shrink-0 items-center gap-1 sm:gap-2">
          <template v-if="showAccount">
            <template v-if="desktopNavigation">
              <div v-if="companies.length > 1" class="w-32 xl:w-36">
                <CompanySelect :companies="companies" :selected="activeCompany?.id" @select="selectCompany" />
              </div>
              <UiButton v-if="publish" :to="publish.to" :title="t(publish.labelKey)" :icon="publish.icon" variant="ghost" class="max-w-40 xl:max-w-60">
                <span class="truncate">{{ t(publish.labelKey) }}</span>
              </UiButton>
              <UiButton v-if="cabinetLabel" variant="secondary" :to="cabinetTarget" :title="cabinetLabel" :icon="cabinetIcon" class="max-w-48" data-test="cabinet-link">
                <span class="truncate">{{ cabinetLabel }}</span>
              </UiButton>
              <UiIconButton v-for="item in activity" :key="item.to" :to="companyTarget(item.to)" :icon="item.icon" variant="ghost"
                :label="t(item.countKey, undefined, { count: item.count })" class="relative">
                <span v-if="item.count" aria-hidden="true" class="absolute end-0 top-0 rounded bg-info-surface px-1 text-meta text-info">{{ item.count > 99 ? '99+' : item.count }}</span>
              </UiIconButton>
            </template>
            <PublicAccountMenu :user="auth.user" :links="accountLinks" :publish="desktopNavigation ? null : publish" @logout="logout" />
          </template>
          <template v-else-if="guest">
            <UiButton v-for="(item, action) in guestLinks" :key="action" :to="item.to" :icon="item.icon"
              :title="t(item.labelKey)" :variant="action === 'login' ? 'ghost' : 'primary'"
              class="guest-header-action sm:max-w-56 min-h-11 min-w-11 whitespace-normal">
              <span class="max-sm:sr-only">{{ t(item.labelKey) }}</span>
            </UiButton>
          </template>
          <UiButton v-if="!guest" unstyled :ref="setMenuTrigger" type="button" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-secondary lg:hidden"
            :aria-label="t('navigation.menu.open')" aria-haspopup="dialog" :aria-expanded="mobileMenuOpen" @click="mobileMenuOpen = true">
            <UiIcon name="menu" size="primary" />
          </UiButton>
          <LanguageSelect icon-only />
        </div>
      </div>
      <div v-if="guest" class="flex min-w-0 items-center justify-between gap-2 whitespace-normal border-t border-subtle py-1">
        <PublicNavigationLinks :links="desktopNavigation ? navigation : navigation.slice(0, tabletNavigation ? 4 : 2)" guest />
        <UiIconButton v-if="!desktopNavigation" :ref="setMenuTrigger" variant="ghost" icon="menu" class="min-h-11 min-w-11 shrink-0"
          :label="t('navigation.menu.open')" aria-haspopup="dialog" :aria-expanded="mobileMenuOpen" @click="mobileMenuOpen = true" />
      </div>
      <PublicNavigationLinks v-else-if="desktopNavigation && showAccount" :links="navigation" class="border-t border-subtle py-1" />
    </UiContainer>
    <UiDrawer v-if="mobileMenuOpen" v-model:open="mobileMenuOpen" size="sm" :title="t('navigation.menu.title')" :close-label="t('navigation.menu.close')">
      <nav class="grid gap-1 font-semibold text-strong" :aria-label="t('navigation.ui.mobile')">
        <PublicNavigationLinks :links="navigation" drawer @follow="followMobile" />
        <div v-if="!workspace" class="mt-3 grid gap-1 border-t border-subtle pt-3">
          <template v-if="!auth.isAuthenticated">
            <NavigationLink v-for="item in guestLinks" :key="item.to" :to="item.to" class="vertical-menu-item rounded-md px-3 py-3 hover:bg-canvas" @click="followMobile">
              <UiIcon :name="item.icon" size="navigation" />{{ t(item.labelKey) }}</NavigationLink>
          </template>
          <template v-else>
            <p class="flex items-center gap-2 wrap-anywhere px-3 py-2 text-secondary">
              <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar_url ?? auth.user?.avatar" size="sm" decorative />{{ auth.user?.name }}
            </p>
            <CompanySelect v-if="companies.length > 1" :companies="companies" :selected="activeCompany?.id" @select="selectCompany" />
            <NavigationLink v-for="item in activity" :key="item.to" :to="companyTarget(item.to)" class="workspace-action vertical-menu-item rounded-md px-3 py-3 hover:bg-canvas"
              :aria-label="t(item.countKey, undefined, { count: item.count })" @click="followMobile">
              <UiIcon :name="item.icon" size="navigation" />{{ t(item.labelKey) }}
              <span v-if="item.count" aria-hidden="true" class="rounded bg-info-surface px-1 text-meta text-info">{{ item.count > 99 ? '99+' : item.count }}</span>
            </NavigationLink>
            <NavigationLink v-if="publish" :to="publish.to" class="workspace-action vertical-menu-item rounded-md px-3 py-3 text-primary hover:bg-canvas" @click="followMobile">
              <UiIcon :name="publish.icon" size="button" />{{ t(publish.labelKey) }}
            </NavigationLink>
            <NavigationLink v-if="cabinetLabel" :to="cabinetTarget" class="vertical-menu-item rounded-md px-3 py-3 text-primary hover:bg-canvas" data-test="cabinet-link" @click="followMobile">
              <UiIcon :name="cabinetIcon" size="navigation" />{{ cabinetLabel }}
            </NavigationLink>
            <NavigationLink v-for="item in accountLinks" :key="item.labelKey" :to="item.to" class="workspace-action vertical-menu-item rounded-md px-3 py-3 hover:bg-canvas" @click="followMobile">
              <UiIcon :name="item.icon" size="navigation" />{{ t(item.labelKey) }}
            </NavigationLink>
            <UiButton unstyled type="button" class="workspace-action vertical-menu-item rounded-md px-3 py-3 text-start text-danger hover:bg-canvas" @click="logout">
              <UiIcon name="logout" size="navigation" />{{ t('navigation.logout') }}
            </UiButton>
          </template>
        </div>
      </nav>
    </UiDrawer>
  </header>
</template>
