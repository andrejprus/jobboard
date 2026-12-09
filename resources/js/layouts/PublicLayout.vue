<script setup>
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, onMounted, ref, watch } from 'vue'
import { RouterView, useRouter } from 'vue-router'
import UiIcon from '@/components/icons/UiIcon.vue';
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

const cabinetLabel = computed(() => CABINET_LABELS[authStore.cabinet] ?? '')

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
      <nav class="mx-auto flex max-w-7xl items-center justify-between gap-x-6 p-6 whitespace-nowrap lg:px-8" aria-label="Global">
        <div class="flex lg:flex-1">
          <router-link to="/" class="-m-1.5 p-1.5">
            <span class="inline-flex items-center gap-2 text-card-title font-bold text-strong"><UiIcon name="jobs" size="navigation" class="text-primary" /> Job Board</span>
          </router-link>
        </div>
        <LanguageSelect />
        <div class="flex lg:hidden">
          <button type="button" class="-m-2.5 inline-flex items-center justify-center rounded-md p-2.5 text-secondary" @click="mobileMenuOpen = true">
            <span class="sr-only">Open main menu</span>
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
             <router-link to="/login" class="text-sm font-semibold leading-6 text-strong">Log in</router-link>
             <router-link to="/register" class="text-sm font-semibold leading-6 text-on-primary bg-primary px-3 py-2 rounded-md hover:bg-action-hover">Register</router-link>
        </div>
        <div class="hidden lg:flex lg:flex-1 lg:justify-end lg:gap-x-4 items-center" v-else>
             <!-- the name shows from xl up (cut short if very long); below xl only the icon, with the name as its tooltip -->
             <div class="flex items-center gap-x-2" :title="authStore.user?.name">
                <UiIcon name="candidate" size="primary" />
                <span class="hidden max-w-40 truncate text-sm font-semibold leading-6 text-strong xl:block">{{ authStore.user?.name }}</span>
             </div>
             <router-link v-if="canPublish" to="/employer/jobs/new" class="workspace-action inline-flex items-center gap-2 text-sm font-semibold text-info"><UiIcon name="add" size="button" /> Post a job</router-link>
             <router-link v-if="cabinetLabel" :to="authStore.homePath" class="text-sm font-semibold leading-6 text-on-primary bg-primary px-3 py-2 rounded-md hover:bg-action-hover" data-test="cabinet-link">{{ cabinetLabel }}</router-link>
             <button @click="handleLogout" class="text-sm font-semibold leading-6 text-strong hover:text-danger">Log out</button>
        </div>
      </nav>
      <!-- Mobile menu, show/hide based on menu state. -->
        <div v-show="mobileMenuOpen" class="lg:hidden" role="dialog" aria-modal="true">
            <!-- Background backdrop, show/hide based on slide-over state. -->
            <div class="fixed inset-0 z-10"></div>
            <div class="fixed inset-y-0 right-0 z-10 w-full overflow-y-auto bg-surface px-6 py-6 sm:max-w-sm sm:ring-1 sm:ring-gray-900/10">
                <div class="flex items-center justify-between">
                    <router-link to="/" class="-m-1.5 p-1.5">
                        <span class="inline-flex items-center gap-2 text-card-title font-bold text-strong"><UiIcon name="jobs" size="navigation" class="text-primary" /> Job Board</span>
                    </router-link>
                    <button type="button" class="-m-2.5 rounded-md p-2.5 text-secondary" @click="mobileMenuOpen = false">
                        <span class="sr-only">Close menu</span>
                        <UiIcon name="close" size="navigation" />
                    </button>
                </div>
                <div class="mt-6 flow-root">
                    <div class="-my-6 divide-y divide-gray-500/10">
                        <div class="space-y-2 py-6">
                            <router-link
                                v-for="item in navigation"
                                :key="item.name"
                                :to="item.to"
                                class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 text-strong hover:bg-canvas"
                                active-class="text-primary bg-canvas"
                                @click="mobileMenuOpen = false"
                            >
                                {{ language.text('navigation.public.' + item.id, item.name) }}
                            </router-link>
                        </div>
                        <div class="py-6 space-y-2" v-if="!authStore.isAuthenticated">
                            <router-link to="/login" class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-strong hover:bg-canvas" @click="mobileMenuOpen = false">Log in</router-link>
                             <router-link to="/register" class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-primary hover:bg-canvas" @click="mobileMenuOpen = false">Register</router-link>
                        </div>
                        <div class="py-6 space-y-2" v-if="authStore.isAuthenticated">
                             <div class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 text-strong bg-canvas">
                                {{ authStore.user?.name }}
                             </div>
                             <router-link v-if="canPublish" to="/employer/jobs/new" class="workspace-action inline-flex items-center gap-2 text-sm font-semibold text-info"><UiIcon name="add" size="button" /> Post a job</router-link>
             <router-link v-if="cabinetLabel" :to="authStore.homePath" class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-primary hover:bg-canvas" data-test="cabinet-link" @click="mobileMenuOpen = false">{{ cabinetLabel }}</router-link>
                             <button @click="handleLogout(); mobileMenuOpen = false" class="-mx-3 block w-full text-left rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-danger hover:bg-canvas">Log out</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>
    <p v-if="maintenanceBanner" class="bg-warning-surface px-4 py-2 text-center text-sm text-warning" role="status">{{ maintenanceBanner }}</p>
    <main id="main" tabindex="-1" class="grow focus:outline-none">
        <RouterView />
    </main>
    <Footer />
  </div>
</template>
