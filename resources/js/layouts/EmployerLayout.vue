<script setup>
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { Bars3Icon, ChatBubbleLeftRightIcon, ChevronDownIcon, PlusIcon, XMarkIcon } from '@heroicons/vue/24/outline';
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

const sections = computed(() => visibleNav(navSections.map((section) => ({
    ...section,
    items: section.items.filter((item) => !item.companyAbility ||
        !Array.isArray(selectedCompany.value?.abilities) || selectedCompany.value.abilities.includes(item.companyAbility)),
})), { can: auth.can }));
const isActive = (item) => pathIsActive(route.path, item.to, item);
const companies = ref([]);
const defaultCompanyId = ref(null);
const selectedCompany = computed(() => companies.value.find((company) => String(company.id) === String(route.query.company_id ?? defaultCompanyId.value)));
const companyName = computed(() => selectedCompany.value?.name ?? auth.user?.company?.name ?? copy.layout.noCompany);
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
  <div class="employer-shell min-h-screen">
    <SkipLink :label="copy.layout.skipLink" />

    <header class="employer-topbar sticky top-0 z-30 flex h-14 items-center gap-3 px-4">
      <button
        ref="panelToggle"
        type="button"
        class="rounded p-1.5 lg:hidden"
        :aria-label="panelOpen ? copy.layout.closeNav : copy.layout.openNav"
        aria-controls="employer-sidebar"
        :aria-expanded="panelOpen ? 'true' : 'false'"
        data-test="panel-toggle"
        @click="flipPanel()"
      >
        <XMarkIcon v-if="panelOpen" class="h-6 w-6" aria-hidden="true" />
        <Bars3Icon v-else class="h-6 w-6" aria-hidden="true" />
      </button>

      <RouterLink v-slot="{ href, navigate }" :to="companyRoute('/employer')" custom>
        <a :href="href" class="employer-topbar__brand hidden sm:block" @click="navigate">{{ copy.layout.brand }}</a>
      </RouterLink>
      <div class="employer-topbar__company min-w-0 truncate" data-slot="company-name">
        <slot name="company-name">
          <select v-if="companies.length > 1" :value="selectedCompany?.id" aria-label="Active company" class="max-w-52 rounded-md border-gray-200 py-1 text-sm" @change="selectCompany">
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
          </select>
          <span v-else>{{ companyName }}</span>
        </slot>
      </div>

      <div class="ml-auto flex items-center gap-2">
        <RouterLink v-slot="{ href, navigate }" :to="companyRoute('/employer/messages')" custom>
          <a :href="href" class="employer-topbar__messages relative rounded p-2" data-test="messages-shortcut" @click="navigate">
            <ChatBubbleLeftRightIcon class="h-5 w-5" aria-hidden="true" />
            <span class="sr-only">{{ copy.layout.messages }}</span>
            <span class="absolute -right-0.5 -top-0.5" data-slot="unread-messages"><slot name="unread-messages" /></span>
          </a>
        </RouterLink>

        <RouterLink v-if="selectedCompany?.can_create_jobs !== false" v-slot="{ href, navigate }" :to="companyRoute('/employer/jobs/new')" custom>
          <a :href="href" class="employer-cta inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-semibold" data-test="post-job" @click="navigate">
            <PlusIcon class="h-4 w-4" aria-hidden="true" />
            {{ copy.layout.postJob }}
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
            :aria-label="`${copy.layout.userMenu}: ${auth.user?.name ?? ''}`"
            data-test="user-menu-toggle"
            @click="flipMenu()"
          >
            <span class="hidden max-w-40 truncate sm:block">{{ auth.user?.name }}</span>
            <ChevronDownIcon class="h-4 w-4" aria-hidden="true" />
          </button>
          <div v-if="menuOpen" id="employer-user-menu" class="employer-usermenu absolute right-0 mt-2 w-60 rounded-md py-1 shadow-lg" data-test="user-menu">
            <p class="truncate px-3 py-2 text-xs text-gray-500">{{ auth.user?.email }}</p>
            <button type="button" class="employer-usermenu__item block w-full px-3 py-2 text-left text-sm" data-test="logout" @click="logout">{{ language.text('navigation.logout', copy.layout.logout) }}</button>
          </div>
        </div>
      </div>
    </header>

    <div class="lg:flex">
      <aside
        id="employer-sidebar"
        class="employer-sidebar lg:sticky lg:top-14 lg:block lg:h-[calc(100vh-3.5rem)] lg:w-60 lg:shrink-0 lg:overflow-y-auto"
        :class="panelOpen ? 'block' : 'hidden'"
        data-test="employer-sidebar"
      >
        <nav :aria-label="copy.layout.navLabel" class="px-3 py-4">
          <section v-for="section in sections" :key="section.id" class="employer-sidebar__section" :data-section="section.id">
            <h2 v-if="section.label" class="employer-sidebar__heading px-3">{{ section.label }}</h2>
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
                    <span class="truncate">{{ language.text('navigation.employer.' + item.id, item.label) }}</span>
                    <span v-if="item.soon" class="employer-sidebar__soon shrink-0 rounded-full px-2" data-test="soon-badge">{{ copy.layout.soon }}</span>
                  </a>
                </RouterLink>
              </li>
            </ul>
          </section>
          <RouterLink to="/" class="employer-sidebar__link mt-6 flex items-center rounded-md px-3 py-2 text-sm" data-test="back-to-site">{{ copy.layout.backToSite }}</RouterLink>
        </nav>
      </aside>

      <main id="main" tabindex="-1" class="employer-main min-w-0 flex-1 px-4 py-6 focus:outline-none lg:px-8">
        <FlashNotice class="mb-4" :notices="flash.items" :label="copy.layout.notices" :dismiss-label="copy.layout.dismissNotice" @dismiss="flash.dismiss" />
        <RouterView />
      </main>
    </div>
  </div>
</template>

<style lang="scss" scoped>
// The employer's identity: a bright workspace, a light sidebar, the brand blue on one call to action.
.employer-shell {
  --employer-page: var(--color-gray-50, #f9fafb);
  --employer-line: var(--color-gray-200, #e5e7eb);
  --employer-accent: var(--color-primary-600, #2563eb);
  --employer-accent-soft: var(--color-primary-50, #eff6ff);

  background: var(--employer-page);
}

.employer-topbar {
  background: #fff;
  border-bottom: 1px solid var(--employer-line);

  &__brand {
    font-weight: 700;
    color: var(--color-gray-900, #111827);
  }

  &__company {
    font-size: 0.875rem;
    color: var(--color-gray-600, #4b5563);

    @media (min-width: 640px) {
      padding-left: 0.75rem;
      border-left: 1px solid var(--employer-line);
    }
  }

  &__messages {
    color: var(--color-gray-600, #4b5563);

    &:hover {
      background: var(--color-gray-100, #f3f4f6);
    }
  }
}

.employer-cta {
  background: var(--employer-accent);
  color: #fff;

  &:hover {
    background: var(--color-primary-500, #3b82f6);
  }
}

.employer-sidebar {
  background: #fff;
  border-right: 1px solid var(--employer-line);

  &__section {
    margin-top: 1.25rem;

    &:first-child {
      margin-top: 0;
    }
  }

  &__heading {
    margin-bottom: 0.25rem;
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--color-gray-500, #6b7280);
  }

  &__link {
    color: var(--color-gray-700, #374151);

    &:hover {
      background: var(--color-gray-100, #f3f4f6);
    }

    &:focus-visible {
      outline: 2px solid var(--employer-accent);
      outline-offset: -2px;
    }

    &[aria-current='page'] {
      background: var(--employer-accent-soft);
      color: var(--color-primary-700, #1d4ed8);
      font-weight: 600;
    }
  }

  &__soon {
    font-size: 0.6875rem;
    background: var(--color-gray-100, #f3f4f6);
    color: var(--color-gray-500, #6b7280);
  }
}

.employer-usermenu {
  background: #fff;
  border: 1px solid var(--employer-line);
  color: var(--color-gray-800, #1f2937);

  &__button:hover,
  &__item:hover {
    background: var(--color-gray-100, #f3f4f6);
  }
}
</style>
