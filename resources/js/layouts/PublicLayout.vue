<script setup>
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, onMounted, ref } from 'vue'
import { RouterView, useRouter } from 'vue-router'
import { Bars3Icon, XMarkIcon, UserCircleIcon } from '@heroicons/vue/24/outline'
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

const cabinetLabel = computed(() => CABINET_LABELS[authStore.cabinet] ?? '')

// The router guard asks /api/user once before the first page renders (see router/index.js).

const handleLogout = async () => {
    await authStore.logout();
    router.push('/');
}

const navigation = [
  { id: 'home', name: 'Home', to: '/' },
  { id: 'jobs', name: 'Find Jobs', to: '/jobs' },
  { id: 'about', name: 'About Us', to: '/about' },
  { id: 'contact', name: 'Contact Us', to: '/contact' },
];
</script>

<template>
  <div class="flex min-h-screen flex-col bg-slate-50">
    <!-- A full-height flex column: <main> grows, so the footer sits at the bottom of short pages. -->
    <header class="bg-white shadow">
      <SkipLink />
      <!-- whitespace-nowrap (inherited by every item): header entries never wrap onto a second line. -->
      <nav class="mx-auto flex max-w-7xl items-center justify-between gap-x-6 p-6 whitespace-nowrap lg:px-8" aria-label="Global">
        <div class="flex lg:flex-1">
          <router-link to="/" class="-m-1.5 p-1.5">
            <span class="text-2xl font-bold text-gray-900">Job Board</span>
          </router-link>
        </div>
        <LanguageSelect />
        <div class="flex lg:hidden">
          <button type="button" class="-m-2.5 inline-flex items-center justify-center rounded-md p-2.5 text-gray-700" @click="mobileMenuOpen = true">
            <span class="sr-only">Open main menu</span>
            <Bars3Icon class="h-6 w-6" aria-hidden="true" />
          </button>
        </div>
        <div class="hidden lg:flex lg:gap-x-6 xl:gap-x-10">
            <router-link 
            v-for="item in navigation" 
            :key="item.name" 
            :to="item.to" 
            class="text-sm font-semibold leading-6 text-gray-900 hover:text-primary-600"
            active-class="text-primary-600 font-bold"
          >
            {{ language.text('navigation.public.' + item.id, item.name) }}
          </router-link>
        </div>
        <div class="hidden lg:flex lg:flex-1 lg:justify-end lg:gap-x-4 items-center" v-if="!authStore.isAuthenticated">
             <router-link to="/login" class="text-sm font-semibold leading-6 text-gray-900">Log in</router-link>
             <router-link to="/register" class="text-sm font-semibold leading-6 text-white bg-primary-600 px-3 py-2 rounded-md hover:bg-primary-500">Register</router-link>
        </div>
        <div class="hidden lg:flex lg:flex-1 lg:justify-end lg:gap-x-4 items-center" v-else>
             <!-- the name shows from xl up (cut short if very long); below xl only the icon, with the name as its tooltip -->
             <div class="flex items-center gap-x-2" :title="authStore.user?.name">
                <UserCircleIcon class="h-8 w-8 shrink-0 text-gray-500" aria-hidden="true" />
                <span class="hidden max-w-40 truncate text-sm font-semibold leading-6 text-gray-900 xl:block">{{ authStore.user?.name }}</span>
             </div>
             <router-link v-if="cabinetLabel" :to="authStore.homePath" class="text-sm font-semibold leading-6 text-white bg-primary-600 px-3 py-2 rounded-md hover:bg-primary-500" data-test="cabinet-link">{{ cabinetLabel }}</router-link>
             <button @click="handleLogout" class="text-sm font-semibold leading-6 text-gray-900 hover:text-red-600">Log out</button>
        </div>
      </nav>
      <!-- Mobile menu, show/hide based on menu state. -->
        <div v-show="mobileMenuOpen" class="lg:hidden" role="dialog" aria-modal="true">
            <!-- Background backdrop, show/hide based on slide-over state. -->
            <div class="fixed inset-0 z-10"></div>
            <div class="fixed inset-y-0 right-0 z-10 w-full overflow-y-auto bg-white px-6 py-6 sm:max-w-sm sm:ring-1 sm:ring-gray-900/10">
                <div class="flex items-center justify-between">
                    <router-link to="/" class="-m-1.5 p-1.5">
                        <span class="text-2xl font-bold text-gray-900">Job Board</span>
                    </router-link>
                    <button type="button" class="-m-2.5 rounded-md p-2.5 text-gray-700" @click="mobileMenuOpen = false">
                        <span class="sr-only">Close menu</span>
                        <XMarkIcon class="h-6 w-6" aria-hidden="true" />
                    </button>
                </div>
                <div class="mt-6 flow-root">
                    <div class="-my-6 divide-y divide-gray-500/10">
                        <div class="space-y-2 py-6">
                            <router-link 
                                v-for="item in navigation" 
                                :key="item.name" 
                                :to="item.to" 
                                class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 text-gray-900 hover:bg-gray-50"
                                active-class="text-primary-600 bg-gray-50"
                                @click="mobileMenuOpen = false"
                            >
                                {{ language.text('navigation.public.' + item.id, item.name) }}
                            </router-link>
                        </div>
                        <div class="py-6 space-y-2" v-if="!authStore.isAuthenticated">
                            <router-link to="/login" class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-gray-900 hover:bg-gray-50" @click="mobileMenuOpen = false">Log in</router-link>
                             <router-link to="/register" class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-primary-600 hover:bg-gray-50" @click="mobileMenuOpen = false">Register</router-link>
                        </div>
                        <div class="py-6 space-y-2" v-if="authStore.isAuthenticated">
                             <div class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 text-gray-900 bg-gray-50">
                                {{ authStore.user?.name }}
                             </div>
                             <router-link v-if="cabinetLabel" :to="authStore.homePath" class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-primary-600 hover:bg-gray-50" data-test="cabinet-link" @click="mobileMenuOpen = false">{{ cabinetLabel }}</router-link>
                             <button @click="handleLogout(); mobileMenuOpen = false" class="-mx-3 block w-full text-left rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-red-600 hover:bg-gray-50">Log out</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>
    <p v-if="maintenanceBanner" class="bg-amber-50 px-4 py-2 text-center text-sm text-amber-950" role="status">{{ maintenanceBanner }}</p>
    <main id="main" tabindex="-1" class="grow focus:outline-none">
        <RouterView />
    </main>
    <Footer />
  </div>
</template>
