<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { publicLinks } from '@/modules/public/nav';
import { changelogLink, footerGroups } from '@/modules/public/footerLinks';
import UiContainer from '@/components/ui/UiContainer.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { installPrompt, installPwa, pwaReady } from '@/composables/pwa';
import SiteBrandLink from './SiteBrandLink.vue';
import NavigationLink from './NavigationLink.vue';
import LanguageSelect from './LanguageSelect.vue';

const { text: t } = useLanguageStore();
const platform = usePlatformUi();
const route = useRoute();
const router = useRouter();
const groups = computed(() => footerGroups.map(({ labelKey, links }) => ({
    labelKey,
    links: links.filter(({ to }) => to !== publicLinks.companies.to || platform.settings.ui_company_navigation),
})));

function currentValue(destination) {
    const section = router.resolve(destination).query.section;
    if (section === undefined) return 'page';
    return route.query.section === section ? 'location' : 'false';
}
</script>

<template>
  <footer class="site-footer mt-auto border-t border-subtle bg-surface-muted text-strong">
    <UiContainer size="page" class="grid gap-6 py-8 lg:grid-cols-4 lg:gap-10 lg:py-10">
      <div>
        <SiteBrandLink footer />
      </div>
      <nav :aria-label="t('navigation.footer')" class="grid grid-cols-2 gap-x-5 gap-y-5 sm:grid-cols-3 lg:col-span-3 lg:gap-x-8">
        <div v-for="group in groups" :key="group.labelKey" class="min-w-0 last:col-span-2 sm:last:col-span-1">
          <UiHeading as="h2" size="sm" class="mb-1 wrap-anywhere">{{ t(group.labelKey) }}</UiHeading>
          <ul role="list" :class="{ 'grid grid-cols-2 gap-x-5 sm:block': group.labelKey === 'navigation.footer.aboutPlatform' }">
            <li v-for="item in group.links" :key="item.to">
              <NavigationLink :to="item.to" :icon="item.icon" :label="t(item.labelKey)" :aria-current-value="currentValue(item.to)"
                class="vertical-menu-item min-h-11 rounded-sm py-2 text-sm text-secondary wrap-anywhere hover:text-primary hover:underline underline-offset-4" />
            </li>
          </ul>
        </div>
      </nav>
    </UiContainer>
    <div class="border-t border-subtle bg-surface">
      <UiContainer size="page" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 py-3">
        <div class="flex min-w-0 flex-wrap items-center gap-x-5 gap-y-2">
          <RouterLink :to="changelogLink.to" :lang="changelogLink.lang"
            class="flex min-h-11 max-w-full items-center gap-2 rounded-md text-sm font-semibold text-primary hover:underline underline-offset-4">
            <UiIcon name="history" />
            <span class="min-w-0 wrap-anywhere">{{ changelogLink.label }}</span>
          </RouterLink>
          <LanguageSelect footer />
          <UiButton variant="secondary" v-if="pwaReady" href="/pwa/jobs" class="ui-button" data-size="sm" data-variant="ghost"><UiIcon name="archive" size="inline" /> {{ t('components.pwa.snapshot') }}</UiButton>
          <UiButton icon="download" v-if="installPrompt" variant="secondary" size="sm" @click="installPwa">{{ t('components.pwa.install') }}</UiButton>
        </div>
        <p class="min-w-0 py-2 text-sm text-secondary wrap-anywhere">{{ t('navigation.footer.copyright') }}</p>
      </UiContainer>
    </div>
  </footer>
</template>
