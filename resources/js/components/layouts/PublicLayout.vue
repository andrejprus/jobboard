<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import CompanySelect from '@/components/navigation/CompanySelect.vue';
import Footer from '@/components/navigation/Footer.vue';
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import SkipLink from '@/components/navigation/SkipLink.vue';
import { accountSessions, workspaceLinks } from '@/components/navigation/workspaceLinks';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import UiDropdown from '@/components/overlays/UiDropdown.vue';
import UiDropdownItem from '@/components/overlays/UiDropdownItem.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import { useCompanyMemberships } from '@/composables/useCompanyMemberships';
import { useWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { CABINET_LABEL_KEYS } from '@/modules/audiences';
import { usePlatformUiStore } from '@/stores/platformUi';
import { guestLinks, publicLinks, publicNav } from '@/modules/public/nav';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const route = useRoute();
const router = useRouter();
const mobileMenuOpen = ref(false);
const mobileToggle = ref(null);
const accountOpen = ref(false);
const platform = usePlatformUiStore();
const { companies, defaultCompanyId } = useCompanyMemberships();
const explicitCompany = computed(() => companies.value.find(({ id }) => id === auth.navigationCompanyId));
const activeCompany = computed(() => explicitCompany.value ?? companies.value.find(({ id }) => id === defaultCompanyId.value) ?? companies.value[0]);
const audience = computed(() => auth.isEmployer || auth.isSeeker ? auth.cabinet : null);
const indicators = useWorkspaceIndicators(audience, activeCompany);

function companyTarget(path, company = activeCompany.value) {
    return auth.isEmployer && company && company.id !== defaultCompanyId.value
        ? { path, query: { company_id: company.id } }
        : { path };
}

const cabinetLabel = computed(() => CABINET_LABEL_KEYS[auth.cabinet] ? t(CABINET_LABEL_KEYS[auth.cabinet]) : '');
const cabinetTarget = computed(() => companyTarget(auth.homePath));
const navigation = computed(() => {
    const search = workspaceLinks.employer.candidateSearch;
    const items = publicNav.filter(({ id }) => id !== 'companies' || platform.settings.ui_company_navigation);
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
        { ...links.messages, count: indicators.messages.value, countKey: 'navigation.unreadMessages' },
        { ...links.notifications, count: indicators.notifications.value, countKey: 'navigation.unreadNotifications' },
    ];
});

function selectCompany(id) {
    if (companies.value.some((company) => company.id === id)) auth.navigationCompanyId = id;
}

function closeMobileAfterResize() {
    if (mobileMenuOpen.value && !mobileToggle.value?.getClientRects().length) mobileMenuOpen.value = false;
}

async function followMobile() {
    mobileMenuOpen.value = false;
    await nextTick();
    await nextTick();
    document.getElementById('main')?.focus();
}

async function logout() {
    mobileMenuOpen.value = false;
    accountOpen.value = false;
    await auth.logout();
    await router.push(publicLinks.home.to);
}

watch(() => route.fullPath, () => { accountOpen.value = false; mobileMenuOpen.value = false; });
onMounted(() => {
    window.addEventListener('resize', closeMobileAfterResize);
    platform.load();
});
onUnmounted(() => window.removeEventListener('resize', closeMobileAfterResize));
</script>

<template>
  <div class="flex min-h-screen flex-col bg-canvas">
    <header class="border-b border-subtle bg-surface">
      <SkipLink />
      <UiContainer as="nav" size="page" class="public-navigation flex items-center gap-2 whitespace-nowrap py-1 sm:gap-3"
        :aria-label="t('navigation.ui.global')">
        <RouterLink :to="publicLinks.home.to" class="inline-flex min-h-11 shrink-0 items-center gap-2 text-card-title font-bold text-strong">
          <UiIcon :name="platform.settings.ui_brand_icon" size="navigation" class="text-primary" />{{ t('common.brand.name') }}
        </RouterLink>
        <div class="hidden min-w-0 flex-wrap items-center gap-x-1 lg:flex">
          <RouterLink v-for="item in navigation" :key="item.id" :to="item.to"
            class="public-navigation-link inline-flex min-h-11 items-center rounded-md px-2 text-sm font-semibold text-secondary hover:bg-canvas hover:text-primary"
            exact-active-class="bg-info-surface text-primary">
            {{ t(item.labelKey) }}
          </RouterLink>
        </div>
        <div class="ms-auto flex min-w-0 flex-wrap items-center justify-end gap-1 sm:gap-2">
          <LanguageSelect />
          <template v-if="auth.isAuthenticated">
            <RouterLink v-if="publish" :to="publish.to" class="workspace-action hidden min-h-11 items-center gap-2 rounded-md px-2 text-sm font-semibold text-primary xl:inline-flex">
              <UiIcon :name="publish.icon" size="button" />{{ t(publish.labelKey) }}
            </RouterLink>
            <CompanySelect v-if="companies.length > 1" :companies="companies" :selected="activeCompany?.id" class="hidden max-w-40 xl:flex" @select="selectCompany" />
            <UiButton v-if="cabinetLabel" variant="secondary" :to="cabinetTarget" class="hidden lg:inline-flex" data-test="cabinet-link">{{ cabinetLabel }}</UiButton>
            <RouterLink v-for="item in activity" :key="item.to" :to="companyTarget(item.to)"
              :aria-label="t(item.countKey, undefined, { count: item.count })"
              class="workspace-action relative hidden min-h-11 min-w-11 items-center justify-center rounded-md hover:bg-surface-muted lg:inline-flex">
              <UiIcon :name="item.icon" size="navigation" />
              <span v-if="item.count" aria-hidden="true" class="absolute end-0 top-0 rounded bg-info-surface px-1 text-meta text-info">{{ item.count > 99 ? '99+' : item.count }}</span>
            </RouterLink>
            <UiDropdown v-model:open="accountOpen">
              <template #trigger="{ attrs }">
                <button v-bind="attrs" type="button" class="workspace-menu-action flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-md px-1 text-sm sm:px-2"
                  :title="auth.user?.name" data-test="public-account-toggle">
                  <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar" size="sm" decorative />
                  <span class="hidden max-w-40 truncate xl:block">{{ auth.user?.name }}</span>
                  <span class="sr-only">{{ t('navigation.accountMenu') }}</span>
                  <UiIcon name="expand" class="hidden sm:inline-block" />
                </button>
              </template>
              <template #default="{ close }">
                <p class="whitespace-normal wrap-anywhere px-3 py-2 text-sm text-secondary">{{ auth.user?.email }}</p>
                <UiDropdownItem v-for="item in accountLinks" :key="item.labelKey" :to="item.to" @select="close">
                  <UiIcon :name="item.icon" />{{ t(item.labelKey) }}
                </UiDropdownItem>
                <UiDropdownItem v-if="publish" :to="publish.to" class="xl:hidden" @select="close">
                  <UiIcon :name="publish.icon" />{{ t(publish.labelKey) }}
                </UiDropdownItem>
                <UiDropdownItem danger @select="logout"><UiIcon name="logout" />{{ t('navigation.logout') }}</UiDropdownItem>
              </template>
            </UiDropdown>
          </template>
          <template v-else>
            <RouterLink :to="guestLinks.login.to" class="hidden rounded-md px-3 py-2 text-sm font-semibold text-strong lg:inline-flex">{{ t(guestLinks.login.labelKey) }}</RouterLink>
            <span class="hidden lg:inline-flex">
              <UiButton :to="guestLinks.register.to">{{ t(guestLinks.register.labelKey) }}</UiButton>
            </span>
          </template>
          <button ref="mobileToggle" type="button" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-secondary lg:hidden"
            :aria-label="t('navigation.menu.open')" aria-haspopup="dialog" :aria-expanded="mobileMenuOpen" @click="mobileMenuOpen = true">
            <UiIcon name="menu" size="primary" />
          </button>
        </div>
      </UiContainer>
      <UiDrawer v-model:open="mobileMenuOpen" size="sm" :title="t('navigation.menu.title')" :close-label="t('navigation.menu.close')">
        <nav class="grid gap-1 font-semibold text-strong" :aria-label="t('navigation.ui.mobile')">
          <RouterLink v-for="item in navigation" :key="item.id" :to="item.to"
            class="workspace-action flex items-center gap-2 rounded-md px-3 py-3 hover:bg-canvas" active-class="text-primary bg-canvas" @click="followMobile">
            <UiIcon :name="item.icon" size="navigation" />{{ t(item.labelKey) }}
          </RouterLink>
          <div class="mt-3 grid gap-1 border-t border-subtle pt-3">
            <template v-if="!auth.isAuthenticated">
              <RouterLink v-for="item in guestLinks" :key="item.to" :to="item.to" class="rounded-md px-3 py-3 hover:bg-canvas" @click="followMobile">{{ t(item.labelKey) }}</RouterLink>
            </template>
            <template v-else>
              <p class="flex items-center gap-2 wrap-anywhere px-3 py-2 text-secondary">
                <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar" size="sm" decorative />{{ auth.user?.name }}
              </p>
              <CompanySelect v-if="companies.length > 1" :companies="companies" :selected="activeCompany?.id" @select="selectCompany" />
              <RouterLink v-for="item in activity" :key="item.to" :to="companyTarget(item.to)" class="workspace-action flex items-center gap-2 rounded-md px-3 py-3 hover:bg-canvas"
                :aria-label="t(item.countKey, undefined, { count: item.count })" @click="followMobile">
                <UiIcon :name="item.icon" size="navigation" />{{ t(item.labelKey) }}
                <span v-if="item.count" aria-hidden="true" class="rounded bg-info-surface px-1 text-meta text-info">{{ item.count > 99 ? '99+' : item.count }}</span>
              </RouterLink>
              <RouterLink v-if="publish" :to="publish.to" class="workspace-action flex items-center gap-2 rounded-md px-3 py-3 text-primary hover:bg-canvas" @click="followMobile">
                <UiIcon :name="publish.icon" size="button" />{{ t(publish.labelKey) }}
              </RouterLink>
              <RouterLink v-if="cabinetLabel" :to="cabinetTarget" class="rounded-md px-3 py-3 text-primary hover:bg-canvas" data-test="cabinet-link" @click="followMobile">{{ cabinetLabel }}</RouterLink>
              <RouterLink v-for="item in accountLinks" :key="item.labelKey" :to="item.to" class="workspace-action flex items-center gap-2 rounded-md px-3 py-3 hover:bg-canvas" @click="followMobile">
                <UiIcon :name="item.icon" size="navigation" />{{ t(item.labelKey) }}
              </RouterLink>
              <button type="button" class="workspace-action flex items-center gap-2 rounded-md px-3 py-3 text-start text-danger hover:bg-canvas" @click="logout">
                <UiIcon name="logout" size="navigation" />{{ t('navigation.logout') }}
              </button>
            </template>
          </div>
        </nav>
      </UiDrawer>
    </header>
    <p v-if="platform.maintenanceBanner" class="bg-warning-surface px-4 py-2 text-center text-sm text-warning" role="status">{{ platform.maintenanceBanner }}</p>
    <main id="main" tabindex="-1" class="min-w-0 grow focus:outline-none">
      <RouterView v-slot="{ Component }">
        <component v-if="route.name === 'home'" :is="Component" />
        <UiContainer v-else size="page"><component :is="Component" /></UiContainer>
      </RouterView>
    </main>
    <Footer />
  </div>
</template>
