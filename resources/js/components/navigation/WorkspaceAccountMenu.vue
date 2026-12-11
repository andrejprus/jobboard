<script setup>
import NavigationLink from '@/components/navigation/NavigationLink.vue';
import { pagePath } from '../../router/pagePath.ts';
import UiButton from '@/components/ui/UiButton.vue';
import { watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useDisclosure } from '@/composables/useDisclosure';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { accountSessions } from './workspaceLinks';

defineProps({
    audience: { type: String, required: true },
    labels: { type: Object, required: true },
    settings: [String, Object],
    settingsIcon: { type: String, default: 'candidate' },
});

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const { open, root, toggle, hide, flip } = useDisclosure();

watch(() => route.fullPath, () => hide());

async function logout() {
    hide();
    await auth.logout();
    if (!auth.logoutPending) router.push(pagePath('home'));
}
</script>

<template>
  <div ref="root" class="relative shrink-0">
    <UiButton unstyled :ref="el => { toggle = el && '$el' in el ? el.$el : null }" type="button"
      class="workspace-menu-action flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-md px-1 text-sm sm:px-2"
      :aria-expanded="open" :aria-controls="`${audience}-user-menu`" data-test="user-menu-toggle" @click="flip()">
      <UiAvatar :name="auth.user?.name" :src="auth.user?.avatar_url ?? auth.user?.avatar" size="sm" decorative />
      <span class="sr-only max-w-40 whitespace-normal wrap-anywhere text-start sm:not-sr-only">{{ auth.user?.name }}</span>
      <span class="sr-only">{{ t('navigation.accountMenu', labels.userMenu) }}</span>
      <span class="hidden sm:inline-flex"><UiIcon name="expand" size="inline" /></span>
    </UiButton>
    <div v-if="open" :id="`${audience}-user-menu`" class="workspace-account-menu absolute end-0 layer-menu mt-2 w-60 rounded-md py-1 shadow-ui-overlay" data-test="user-menu">
      <p class="wrap-anywhere px-3 py-2 text-sm text-secondary">{{ auth.user?.email }}</p>
      <NavigationLink v-if="settings" :to="settings" :icon="settingsIcon" :label="t('navigation.profileSettings')"
        class="workspace-action workspace-menu-link workspace-menu-action vertical-menu-item" />
      <NavigationLink :to="accountSessions.to" :icon="accountSessions.icon" :label="t(accountSessions.labelKey)"
        class="workspace-action workspace-menu-link workspace-menu-action vertical-menu-item" />
      <UiButton unstyled type="button" class="workspace-action workspace-menu-link workspace-menu-action vertical-menu-item" data-test="logout" @click="logout">
        <UiIcon name="logout" />{{ t('navigation.logout', labels.logout) }}
      </UiButton>
    </div>
  </div>
</template>
