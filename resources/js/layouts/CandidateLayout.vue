<script setup>
import LanguageSelect from '@/components/navigation/LanguageSelect.vue';
import { useLanguageStore } from '@/stores/language';
const language = useLanguageStore();
import { computed, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { ChevronDownIcon } from '@heroicons/vue/24/outline';
import SkipLink from '@/components/navigation/SkipLink.vue';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import { useDisclosure } from '@/components/navigation/useDisclosure';
import { useAuthStore } from '@/stores/auth';
import { useFlashStore } from '@/stores/flash';
import { pathIsActive, visibleNav } from '@/modules/audiences';
import { navSections } from '@/modules/candidate/nav';
import { copy } from '@/modules/candidate/copy';

// The job seeker's personal cabinet: narrow and friendly. Tabs across the top (a bottom tab bar
// on phones), a warm teal accent that no other cabinet uses, and a slot for the profile
// completeness widget. Nothing here is shared with the other cabinets.
//
// Slots, wired later by the pages that know the values:
//   profile-completeness  the "how complete is my profile" widget, shown above the page
const auth = useAuthStore();
const flash = useFlashStore();
const route = useRoute();
const router = useRouter();

// one unlabeled section = one tab bar
const tabs = computed(() => visibleNav(navSections, { can: auth.can }).flatMap((section) => section.items));
const isActive = (item) => pathIsActive(route.path, item.to, item);

const { open: menuOpen, root: menuRoot, toggle: menuToggle, hide: hideMenu, flip: flipMenu } = useDisclosure();
const { open: moreOpen, root: moreRoot, toggle: moreToggle, hide: hideMore, flip: flipMore } = useDisclosure();

watch(() => route.fullPath, () => {
    hideMenu();
    hideMore();
});

async function logout() {
    hideMenu();
    await auth.logout();
    router.push('/');
}
</script>

<template>
  <div class="candidate-shell min-h-screen">
    <SkipLink :label="copy.layout.skipLink" />

    <header class="candidate-header">
      <div class="mx-auto flex h-14 max-w-5xl items-center justify-between gap-3 px-4">
        <RouterLink v-slot="{ href, navigate }" to="/candidate" custom>
          <a :href="href" class="candidate-header__brand" @click="navigate">{{ copy.layout.brand }}</a>
        </RouterLink>

        <div class="flex items-center gap-1">
          <RouterLink to="/" class="candidate-header__site rounded-full px-3 py-1.5 text-sm" data-test="back-to-site">{{ copy.layout.backToSite }}</RouterLink>

        <LanguageSelect />
          <div ref="menuRoot" class="relative">
            <button
              ref="menuToggle"
              type="button"
              class="candidate-usermenu__button flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm"
              :aria-expanded="menuOpen ? 'true' : 'false'"
              aria-controls="candidate-user-menu"
              :aria-label="`${copy.layout.userMenu}: ${auth.user?.name ?? ''}`"
              data-test="user-menu-toggle"
              @click="flipMenu()"
            >
              <span class="max-w-32 truncate">{{ auth.user?.name }}</span>
              <ChevronDownIcon class="h-4 w-4" aria-hidden="true" />
            </button>
            <div v-if="menuOpen" id="candidate-user-menu" class="candidate-usermenu absolute right-0 mt-2 w-56 rounded-xl py-1 shadow-lg" data-test="user-menu">
              <p class="truncate px-4 py-2 text-xs text-gray-500">{{ auth.user?.email }}</p>
              <button type="button" class="candidate-usermenu__item block w-full px-4 py-2 text-left text-sm" data-test="logout" @click="logout">{{ language.text('navigation.logout', copy.layout.logout) }}</button>
            </div>
          </div>
        </div>
      </div>

      <nav :aria-label="copy.layout.navLabel" class="mx-auto hidden max-w-5xl px-4 md:block" data-test="tabs">
        <ul role="list" class="candidate-tabs -mb-px flex flex-wrap gap-x-1">
          <li v-for="item in tabs" :key="item.id" class="shrink-0">
            <RouterLink v-slot="{ href, navigate }" :to="item.to" custom>
              <a
                :href="href"
                class="candidate-tabs__link flex items-center gap-2 whitespace-nowrap px-3 py-3 text-sm"
                :aria-current="isActive(item) ? 'page' : undefined"
                :data-item="item.id"
                @click="navigate"
              >
                {{ language.text('navigation.candidate.' + item.id, item.label) }}
                <span v-if="item.soon" class="candidate-tabs__soon rounded-full px-1.5" data-test="soon-badge">{{ copy.layout.soon }}</span>
              </a>
            </RouterLink>
          </li>
        </ul>
      </nav>
    </header>

    <div class="mx-auto max-w-5xl px-4 pb-24 pt-6 md:pb-10">
      <aside v-if="$slots['profile-completeness']" class="mb-6" :aria-label="copy.layout.profileCompleteness" data-slot="profile-completeness">
        <slot name="profile-completeness" />
      </aside>

      <main id="main" tabindex="-1" class="focus:outline-none">
        <FlashNotice class="mb-4" :notices="flash.items" :label="copy.layout.notices" :dismiss-label="copy.layout.dismissNotice" @dismiss="flash.dismiss" />
        <RouterView />
      </main>
    </div>

    <nav :aria-label="copy.layout.mobileNavLabel" class="candidate-bottombar fixed inset-x-0 bottom-0 z-30 md:hidden" data-test="bottom-bar">
      <div class="flex">
      <ul role="list" class="flex min-w-0 flex-1 overflow-x-auto">
        <li v-for="item in tabs" :key="item.id" class="min-w-20 flex-1 shrink-0">
          <RouterLink v-slot="{ href, navigate }" :to="item.to" custom>
            <a
              :href="href"
              class="candidate-bottombar__link flex flex-col items-center gap-0.5 px-2 py-2 text-xs"
              :aria-current="isActive(item) ? 'page' : undefined"
              :data-item="item.id"
              @click="navigate"
            >
              <component :is="item.icon" class="h-6 w-6" aria-hidden="true" />
              <span class="whitespace-nowrap">{{ language.text('navigation.candidate.' + item.id, item.label) }}</span>
              <span v-if="item.soon" class="sr-only">({{ copy.layout.soon }})</span>
            </a>
          </RouterLink>
        </li>
      </ul>
      <div ref="moreRoot" class="shrink-0 border-l border-teal-100">
        <button ref="moreToggle" type="button" class="flex h-full flex-col items-center justify-center gap-0.5 px-3 text-xs font-medium text-teal-800" :aria-expanded="moreOpen" aria-controls="candidate-more-menu" @click="flipMore()">
          <ChevronDownIcon class="h-5 w-5 rotate-180" aria-hidden="true" />
          {{ language.text('navigation.candidate.more', 'More') }}
        </button>
        <div v-if="moreOpen" id="candidate-more-menu" class="absolute inset-x-0 bottom-full max-h-[60vh] overflow-y-auto rounded-t-xl border border-teal-100 bg-white p-3 shadow-lg">
          <div class="grid grid-cols-2 gap-1">
            <RouterLink v-for="item in tabs" :key="item.id" :to="item.to" class="flex items-center gap-2 rounded-md p-2 text-sm text-gray-800 hover:bg-teal-50" @click="hideMore()">
              <component :is="item.icon" class="h-4 w-4 shrink-0 text-teal-700" aria-hidden="true" />
              {{ language.text('navigation.candidate.' + item.id, item.label) }}
            </RouterLink>
          </div>
        </div>
      </div>
      </div>
    </nav>
  </div>
</template>

<style lang="scss" scoped>
// The candidate's identity: warm teal on soft white, rounded shapes, a narrow centered column.
.candidate-shell {
  --candidate-page: var(--color-teal-50, #f0fdfa);
  --candidate-accent: var(--color-teal-600, #0d9488);
  --candidate-accent-strong: var(--color-teal-700, #0f766e);
  --candidate-line: var(--color-teal-100, #ccfbf1);

  background: var(--candidate-page);
}

.candidate-header {
  background: #fff;
  border-bottom: 1px solid var(--candidate-line);

  &__brand {
    font-weight: 700;
    color: var(--candidate-accent-strong);
  }

  &__site {
    color: var(--color-gray-600, #4b5563);

    &:hover {
      background: var(--candidate-page);
    }
  }
}

.candidate-tabs {
  scrollbar-width: thin;

  &__link {
    color: var(--color-gray-600, #4b5563);
    border-bottom: 3px solid transparent;

    &:hover {
      color: var(--candidate-accent-strong);
    }

    &:focus-visible {
      outline: 2px solid var(--candidate-accent);
      outline-offset: -2px;
    }

    &[aria-current='page'] {
      color: var(--candidate-accent-strong);
      font-weight: 600;
      border-bottom-color: var(--candidate-accent);
    }
  }

  &__soon {
    font-size: 0.6875rem;
    background: var(--candidate-page);
    color: var(--candidate-accent-strong);
  }
}

.candidate-usermenu {
  background: #fff;
  border: 1px solid var(--candidate-line);

  &__button:hover,
  &__item:hover {
    background: var(--candidate-page);
  }
}

.candidate-bottombar {
  background: #fff;
  border-top: 1px solid var(--candidate-line);
  padding-bottom: env(safe-area-inset-bottom);

  &__link {
    color: var(--color-gray-500, #6b7280);

    &[aria-current='page'] {
      color: var(--candidate-accent-strong);
      font-weight: 600;
    }

    &:focus-visible {
      outline: 2px solid var(--candidate-accent);
      outline-offset: -2px;
    }
  }
}
</style>
