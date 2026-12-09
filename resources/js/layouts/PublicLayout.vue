<script setup>
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, onMounted, ref, watch } from 'vue'
import { RouterView, useRouter } from 'vue-router'
import UiIcon from '@/components/icons/UiIcon.vue';
import UiDrawer from '@/components/ui/UiDrawer.vue';
import api from '@/services/api'
import Footer from '@/components/layout/Footer.vue'
import SkipLink from '@/components/navigation/SkipLink.vue'
import { useAuthStore } from '@/stores/auth'
import { CABINET_LABELS } from '@/modules/audiences'

// The public shell: header, page area and footer around every public page. Cabinets (admin,
// employer, candidate) have their own layouts and never show this one. A signed-in user gets
// exactly ONE link into their own cabinet, labelled by cabinet, and Log out: what is inside
// the cabinet is the cabinet's own business, so nothing here branches on the user's role.
const mobileMenuOpen = ref(false)
const canPublish = ref(false)
const maintenanceBanner = ref('');
onMounted(async () => {
    try {
        maintenanceBanner.value = (await api.get('/v1/public/settings')).data.data.maintenance_banner ?? '';
    } catch {
        maintenanceBanner.value = '';
    }
});
const authStore = useAuthStore()
const router = useRouter()

watch(() => authStore.isEmployer, async (employer) => {
    canPublish.value = false
    if (!employer) return
    try {
        const payload = (await api.get('/v1/employer/companies')).data
        const current = payload.data.find((company) => company.id === payload.default_company_id)
        canPublish.value = current ? Boolean(current.can_create_jobs) : authStore.can('jobs.manage')
    } catch { canPublish.value = false }
}, { immediate: true })

const cabinetLabel = computed(() => {
    const fallback = CABINET_LABELS[authStore.cabinet];
    return fallback ? language.text(`navigation.workspace.${authStore.cabinet}`, fallback) : '';
})

// The router guard asks /api/user once before the first page renders (see router/index.js).

const handleLogout = async () => {
    await authStore.logout();
    router.push('/');
}

const navigation = [
  { id: 'home', name: 'Home', to: '/' },
  { id: 'jobs', name: 'Find Jobs', to: '/jobs' },
  { id: 'companies', name: 'Companies', to: '/companies' },
  { id: 'about', name: 'About Us', to: '/about' },
  { id: 'contact', name: 'Contact Us', to: '/contact' },
];
</script>

<template>
  <div class="flex min-h-screen flex-col bg-canvas">
    <!-- A full-height flex column: <main> grows, so the footer sits at the bottom of short pages. -->
    <header class="border-b border-subtle bg-surface">
      <SkipLink />
      <!-- whitespace-nowrap (inherited by every item): header entries never wrap onto a second line. -->
      <nav class="mx-auto flex max-w-7xl items-center justify-between gap-x-2 px-4 py-4 whitespace-nowrap sm:gap-x-6 sm:p-6 lg:px-8" aria-label="Global">
        <div class="flex lg:flex-1">
          <router-link to="/" class="-m-1.5 p-1.5">
            <span class="inline-flex items-center gap-2 text-card-title font-bold text-strong"><UiIcon name="jobs" size="navigation" class="text-primary" /> Job Board</span>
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
            v-for="item in navigation"
            :key="item.name"
            :to="item.to"
            class="text-sm font-semibold leading-6 text-strong hover:text-primary"
            active-class="text-primary font-bold"
          >
            {{ language.text('navigation.public.' + item.id, item.name) }}
          </router-link>
        </div>
        <div class="hidden lg:flex lg:flex-1 lg:justify-end lg:gap-x-4 items-center" v-if="!authStore.isAuthenticated">
             <router-link to="/login" class="text-sm font-semibold leading-6 text-strong">{{ language.text('navigation.login', 'Log in') }}</router-link>
             <router-link to="/register" class="text-sm font-semibold leading-6 text-on-primary bg-primary px-3 py-2 rounded-md hover:bg-action-hover">{{ language.text('navigation.register', 'Register') }}</router-link>
        </div>
        <div class="hidden lg:flex lg:flex-1 lg:justify-end lg:gap-x-4 items-center" v-else>
             <!-- the name shows from xl up (cut short if very long); below xl only the icon, with the name as its tooltip -->
             <div class="flex items-center gap-x-2" :title="authStore.user?.name">
                <UiIcon name="candidate" size="primary" />
                <span class="hidden max-w-40 truncate text-sm font-semibold leading-6 text-strong xl:block">{{ authStore.user?.name }}</span>
             </div>
             <router-link v-if="canPublish" to="/employer/jobs/new" class="workspace-action inline-flex items-center gap-2 text-sm font-semibold text-info"><UiIcon name="add" size="button" /> {{ language.text('navigation.postJob') }}</router-link>
             <router-link v-if="cabinetLabel" :to="authStore.homePath" class="text-sm font-semibold leading-6 text-on-primary bg-primary px-3 py-2 rounded-md hover:bg-action-hover" data-test="cabinet-link">{{ cabinetLabel }}</router-link>
             <button @click="handleLogout" class="text-sm font-semibold leading-6 text-strong hover:text-danger">{{ language.text('navigation.logout', 'Log out') }}</button>
        </div>
      </nav>
      <UiDrawer v-model:open="mobileMenuOpen" size="sm" :title="language.text('navigation.menu.title', 'Main menu')" :close-label="language.text('navigation.menu.close', 'Close menu')">
        <nav class="grid gap-1 font-semibold text-strong" aria-label="Mobile">
          <RouterLink v-for="item in navigation" :key="item.id" :to="item.to"
            class="rounded-md px-3 py-2.5 hover:bg-canvas" active-class="text-primary bg-canvas" @click="mobileMenuOpen = false">
            {{ language.text('navigation.public.' + item.id, item.name) }}
          </RouterLink>
          <div class="mt-3 grid gap-1 border-t border-subtle pt-3">
            <template v-if="!authStore.isAuthenticated">
              <RouterLink to="/login" class="rounded-md px-3 py-2.5 hover:bg-canvas" @click="mobileMenuOpen = false">{{ language.text('navigation.login', 'Log in') }}</RouterLink>
              <RouterLink to="/register" class="rounded-md px-3 py-2.5 text-primary hover:bg-canvas" @click="mobileMenuOpen = false">{{ language.text('navigation.register', 'Register') }}</RouterLink>
            </template>
            <template v-else>
              <p class="break-words px-3 py-2 text-secondary">{{ authStore.user?.name }}</p>
              <RouterLink v-if="canPublish" to="/employer/jobs/new" class="rounded-md px-3 py-2.5 text-info hover:bg-canvas" @click="mobileMenuOpen = false">{{ language.text('navigation.postJob') }}</RouterLink>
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
