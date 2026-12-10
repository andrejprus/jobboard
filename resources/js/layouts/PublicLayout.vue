<script setup>
import { listCompanyMemberships } from '@/modules/companies/api';
import { loadPublicSettings } from '@/modules/public/api';
import { publicNav } from '@/modules/public/nav';
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, onMounted, ref, watch } from 'vue'
import { RouterView, useRouter } from 'vue-router'
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import Footer from '@/components/navigation/Footer.vue'
import SkipLink from '@/components/navigation/SkipLink.vue'
import { useAuthStore } from '@/stores/auth'
import { CABINET_LABEL_KEYS } from '@/modules/audiences'

// The public shell: header, page area and footer around every public page. Cabinets (admin,
// employer, candidate) have their own layouts and never show this one. A signed-in user gets
// exactly ONE link into their own cabinet, labelled by cabinet, and Log out: what is inside
// the cabinet is the cabinet's own business, so nothing here branches on the user's role.
const mobileMenuOpen = ref(false)
const publishTarget = ref(null)
const maintenanceBanner = ref('');
onMounted(async () => {
    try {
        maintenanceBanner.value = (await loadPublicSettings()).data.data.maintenance_banner ?? '';
    } catch {
        maintenanceBanner.value = '';
    }
});
const authStore = useAuthStore()
const router = useRouter()

watch(() => authStore.isEmployer ? authStore.user?.id : null, async (employerId, _, onCleanup) => {
    publishTarget.value = null
    if (employerId == null) return
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const { data: companies, default_company_id: defaultId } = await listCompanyMemberships({ signal: controller.signal });
        if (controller.signal.aborted) return;
        const allowed = (companies ?? []).filter((company) => company.can_create_jobs === true);
        const company = allowed.find(({ id }) => id === defaultId) ?? allowed[0];
        if (company) publishTarget.value = {
            name: 'employer.jobs.new',
            query: company.id === defaultId ? {} : { company_id: company.id },
        };
    } catch {
        // The action stays hidden until the service confirms a company that can publish.
    }
}, { immediate: true })

const cabinetLabel = computed(() => {
    const key = CABINET_LABEL_KEYS[authStore.cabinet];
    return key ? language.text(key) : '';
})

// The router guard asks /api/user once before the first page renders (see router/index.js).

const handleLogout = async () => {
    await authStore.logout();
    router.push('/');
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <div class="flex min-h-screen flex-col bg-canvas">
    <!-- A full-height flex column: <main> grows, so the footer sits at the bottom of short pages. -->
    <header class="border-b border-subtle bg-surface">
      <SkipLink />
      <!-- whitespace-nowrap (inherited by every item): header entries never wrap onto a second line. -->
      <nav class="mx-auto flex max-w-7xl items-center justify-between gap-x-2 px-3 py-4 whitespace-nowrap sm:gap-x-6 sm:p-6 lg:px-8" :aria-label="uiText('navigation.ui.global')">
        <div class="flex lg:flex-1">
          <router-link to="/" class="-m-1.5 p-1.5">
            <span class="inline-flex items-center gap-2 text-card-title font-bold text-strong"><UiIcon name="jobs" size="navigation" class="text-primary" />{{ uiText('common.brand.name') }}</span>
          </router-link>
        </div>
        <LanguageSelect />
        <div class="flex lg:hidden">
          <button type="button" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-secondary" aria-haspopup="dialog" :aria-expanded="mobileMenuOpen" @click="mobileMenuOpen = true">
            <span class="sr-only">{{ language.text('navigation.menu.open', 'Open main menu') }}</span>
            <UiIcon name="menu" size="primary" />
          </button>
        </div>
        <div class="hidden lg:flex lg:gap-x-6 xl:gap-x-10">
            <router-link
            v-for="item in publicNav"
            :key="item.id"
            :to="item.to"
            class="text-sm font-semibold leading-6 text-strong hover:text-primary"
            active-class="text-primary font-bold"
          >
            {{ language.text(item.labelKey) }}
          </router-link>
        </div>
        <div class="hidden lg:flex lg:flex-1 lg:justify-end lg:gap-x-4 items-center" v-if="!authStore.isAuthenticated">
             <router-link to="/login" class="text-sm font-semibold leading-6 text-strong">{{ language.text('navigation.login', 'Log in') }}</router-link>
             <UiButton to="/register">{{ language.text('navigation.register', 'Register') }}</UiButton>
        </div>
        <div class="hidden lg:flex lg:flex-1 lg:justify-end lg:gap-x-4 items-center" v-else>
             <!-- the name shows from xl up (cut short if very long); below xl only the icon, with the name as its tooltip -->
             <div class="flex items-center gap-x-2" :title="authStore.user?.name">
                <UiIcon name="candidate" size="primary" />
                <span class="hidden max-w-40 truncate text-sm font-semibold leading-6 text-strong xl:block">{{ authStore.user?.name }}</span>
             </div>
             <router-link v-if="publishTarget" :to="publishTarget" class="workspace-action inline-flex items-center gap-2 text-sm font-semibold text-info"><UiIcon name="add" size="button" /> {{ language.text('navigation.postJob') }}</router-link>
             <UiButton v-if="cabinetLabel" :to="authStore.homePath" data-test="cabinet-link">{{ cabinetLabel }}</UiButton>
             <button @click="handleLogout" class="text-sm font-semibold leading-6 text-strong hover:text-danger">{{ language.text('navigation.logout', 'Log out') }}</button>
        </div>
      </nav>
      <UiDrawer v-model:open="mobileMenuOpen" size="sm" :title="language.text('navigation.menu.title', 'Main menu')" :close-label="language.text('navigation.menu.close', 'Close menu')">
        <nav class="grid gap-1 font-semibold text-strong" :aria-label="uiText('navigation.ui.mobile')">
          <RouterLink v-for="item in publicNav" :key="item.id" :to="item.to"
            class="workspace-action flex items-center gap-2 rounded-md px-3 py-2.5 hover:bg-canvas" active-class="text-primary bg-canvas" @click="mobileMenuOpen = false">
            <UiIcon :name="item.icon" size="navigation" />
            {{ language.text(item.labelKey) }}
          </RouterLink>
          <div class="mt-3 grid gap-1 border-t border-subtle pt-3">
            <template v-if="!authStore.isAuthenticated">
              <RouterLink to="/login" class="rounded-md px-3 py-2.5 hover:bg-canvas" @click="mobileMenuOpen = false">{{ language.text('navigation.login', 'Log in') }}</RouterLink>
              <RouterLink to="/register" class="rounded-md px-3 py-2.5 text-primary hover:bg-canvas" @click="mobileMenuOpen = false">{{ language.text('navigation.register', 'Register') }}</RouterLink>
            </template>
            <template v-else>
              <p class="break-words px-3 py-2 text-secondary">{{ authStore.user?.name }}</p>
              <RouterLink v-if="publishTarget" :to="publishTarget" class="workspace-action flex items-center gap-2 rounded-md px-3 py-2.5 text-info hover:bg-canvas" @click="mobileMenuOpen = false"><UiIcon name="add" size="button" /> {{ language.text('navigation.postJob') }}</RouterLink>
              <RouterLink v-if="cabinetLabel" :to="authStore.homePath" class="rounded-md px-3 py-2.5 text-primary hover:bg-canvas" data-test="cabinet-link" @click="mobileMenuOpen = false">{{ cabinetLabel }}</RouterLink>
              <button type="button" class="rounded-md px-3 py-2.5 text-left text-danger hover:bg-canvas" @click="handleLogout(); mobileMenuOpen = false">{{ language.text('navigation.logout', 'Log out') }}</button>
            </template>
          </div>
        </nav>
      </UiDrawer>
    </header>
    <p v-if="maintenanceBanner" class="bg-warning-surface px-4 py-2 text-center text-sm text-warning" role="status">{{ maintenanceBanner }}</p>
    <main id="main" tabindex="-1" class="grow focus:outline-none">
        <RouterView />
    </main>
    <Footer />
  </div>
</template>
