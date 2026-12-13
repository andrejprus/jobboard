<script setup>
import { computed, ref, useId } from 'vue';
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
import NavigationLink from './NavigationLink.vue';
import LanguageSelect from './LanguageSelect.vue';

const { text: t } = useLanguageStore();
const platform = usePlatformUi();
const route = useRoute();
const router = useRouter();
const groupId = useId();
const openGroup = ref(null);
const groupIcons = {
    'navigation.footer.findWork': 'search',
    'navigation.footer.support': 'help',
    'navigation.footer.aboutPlatform': 'info',
};
const groups = computed(() => footerGroups.map(({ labelKey, links }) => ({
    labelKey,
    icon: groupIcons[labelKey],
    links: links.filter(({ to }) => to !== publicLinks.companies.to || platform.settings.ui_company_navigation),
})));

function currentValue(destination) {
    const target = router.resolve(destination);
    if (target.path !== route.path) return undefined;
    const section = target.query.section;
    if (section === undefined) return 'page';
    return route.query.section === section ? 'location' : undefined;
}
</script>

<template>
  <footer class="site-footer mt-auto border-t border-subtle bg-surface text-strong">
    <UiContainer size="page" class="footer-directory">
      <nav :aria-label="t('navigation.footer')" class="footer-navigation">
        <div v-for="(group, index) in groups" :key="group.labelKey" class="footer-group min-w-0">
          <UiHeading as="h2" size="sm" class="footer-heading">
            <span class="hidden sm:inline">{{ t(group.labelKey) }}</span>
            <UiButton unstyled :icon="group.icon" class="footer-group-toggle rounded-sm" data-test="footer-group"
              :aria-controls="groupId + '-' + index" :aria-expanded="openGroup === index"
              @click="openGroup = openGroup === index ? null : index">
              <span class="min-w-0 flex-1">{{ t(group.labelKey) }}</span>
              <UiIcon :name="openGroup === index ? 'collapse' : 'expand'" size="inline" />
            </UiButton>
          </UiHeading>
          <ul role="list" :id="groupId + '-' + index" class="sm:block" :class="{ hidden: openGroup !== index }">
            <li v-for="item in group.links" :key="item.to">
              <NavigationLink :to="item.to" :icon="item.icon" :aria-current="currentValue(item.to)"
                class="footer-group-link rounded-sm">
                <UiIcon :name="item.icon" size="inline" />
                <span class="min-w-0 wrap-anywhere">{{ t(item.labelKey) }}</span>
              </NavigationLink>
            </li>
          </ul>
        </div>
        <div class="footer-app min-w-0">
          <UiHeading as="h2" size="sm" class="footer-heading hidden sm:block">{{ t('navigation.footer.mobile') }}</UiHeading>
          <div class="footer-app-panel">
            <div class="footer-app-illustration" aria-hidden="true">
              <div class="footer-app-phone">
                <UiIcon name="jobs" size="primary" />
              </div>
            </div>
            <NavigationLink :to="{ name: 'mobile-app' }" class="footer-app-link"
              :aria-current="route.name === 'mobile-app' ? 'page' : undefined">
              <span class="min-w-0 wrap-anywhere">{{ t('navigation.footer.mobileApp') }}</span>
              <UiIcon name="lucide:arrow-right" size="button" />
            </NavigationLink>
          </div>
        </div>
      </nav>
    </UiContainer>
    <UiContainer size="page" class="footer-meta">
      <div class="footer-actions">
        <UiButton :to="changelogLink.to" :lang="changelogLink.lang" icon="history" variant="ghost" size="sm">
          <span class="min-w-0 wrap-anywhere">{{ changelogLink.label }}</span>
        </UiButton>
        <LanguageSelect footer />
        <UiButton v-if="pwaReady" href="/pwa/jobs" icon="archive" variant="ghost" size="sm">{{ t('components.pwa.snapshot') }}</UiButton>
        <UiButton icon="download" v-if="installPrompt" variant="secondary" size="sm" @click="installPwa">{{ t('components.pwa.install') }}</UiButton>
      </div>
      <p class="footer-copyright min-w-0 text-meta text-secondary wrap-anywhere">
        <span class="sm:hidden">{{ t('navigation.footer.copyrightShort') }}</span>
        <span class="hidden sm:inline">{{ t('navigation.footer.copyright') }}</span>
      </p>
    </UiContainer>
  </footer>
</template>
