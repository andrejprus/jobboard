<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUiStore } from '@/stores/platformUi';
import { footerNav } from '@/modules/public/nav';
import UiContainer from '@/components/ui/UiContainer.vue';
import LanguageSelect from './LanguageSelect.vue';

const { text: t } = useLanguageStore();
const platform = usePlatformUiStore();
const route = useRoute();
const router = useRouter();
const links = computed(() => footerNav.filter(({ to }) => to !== '/companies' || platform.settings.ui_company_navigation));

function currentValue(destination) {
    const section = router.resolve(destination).query.section;
    if (section === undefined) return 'page';
    return route.query.section === section ? 'location' : 'false';
}
</script>

<template>
  <footer class="mt-auto border-t border-subtle bg-surface">
    <UiContainer size="page" class="grid gap-5 py-8 lg:flex lg:flex-wrap lg:items-start lg:justify-between">
      <nav :aria-label="t('navigation.footer')">
        <ul role="list" class="grid grid-cols-2 gap-x-4 gap-y-1 sm:flex sm:flex-wrap sm:gap-x-6">
          <li v-for="item in links" :key="item.to" class="min-w-0">
            <RouterLink :to="item.to" :lang="'lang' in item ? item.lang : undefined" :aria-current-value="currentValue(item.to)"
              class="inline-flex min-h-11 items-center wrap-anywhere text-sm text-secondary hover:text-strong hover:underline">
              {{ 'labelKey' in item ? t(item.labelKey) : item.label }}
            </RouterLink>
          </li>
        </ul>
      </nav>
      <LanguageSelect footer />
      <p class="text-meta text-muted lg:w-full">{{ t('navigation.footer.copyright') }}</p>
    </UiContainer>
  </footer>
</template>
