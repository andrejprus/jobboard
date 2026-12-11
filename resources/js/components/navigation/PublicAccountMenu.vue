<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiDropdown from '@/components/overlays/UiDropdown.vue';
import UiDropdownItem from '@/components/overlays/UiDropdownItem.vue';
import type { AccountResponse } from '@/types/openapi.generated';
import { useLanguageStore } from '@/stores/language';
import type { HeaderLink } from '@/modules/public/nav';

type Account = Pick<AccountResponse['data'], 'name' | 'email' | 'avatar_url'> & { avatar?: string | null };
defineProps<{ user: Account; links: HeaderLink[]; publish?: HeaderLink | null }>();
defineEmits<{ logout: [] }>();
const { text: t } = useLanguageStore();
const route = useRoute();
const open = ref(false);
watch(() => route.fullPath, () => { open.value = false; });
</script>

<template>
  <UiDropdown v-model:open="open" fit-viewport>
    <template #trigger="{ attrs }">
      <UiButton unstyled v-bind="attrs" aria-haspopup="menu" type="button" class="workspace-menu-action flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-md px-1 text-sm sm:px-2"
        :title="user.name" data-test="public-account-toggle">
        <UiAvatar :name="user.name" :src="user.avatar_url ?? user.avatar" size="sm" decorative />
        <span class="hidden max-w-32 whitespace-normal wrap-anywhere text-start xl:block">{{ user.name }}</span>
        <span class="sr-only">{{ t('navigation.accountMenu') }}</span>
        <span class="hidden sm:inline-flex"><UiIcon name="expand" /></span>
      </UiButton>
    </template>
    <template #default="{ close }">
      <p class="whitespace-normal wrap-anywhere px-3 py-2 text-sm text-secondary">{{ user.email }}</p>
      <UiDropdownItem v-for="item in links" :key="item.labelKey" :to="item.to" @select="close">
        <UiIcon :name="item.icon" />{{ t(item.labelKey) }}
      </UiDropdownItem>
      <UiDropdownItem v-if="publish" :to="publish.to" @select="close">
        <UiIcon :name="publish.icon" />{{ t(publish.labelKey) }}
      </UiDropdownItem>
      <UiDropdownItem danger @select="close(); $emit('logout')"><UiIcon name="logout" />{{ t('navigation.logout') }}</UiDropdownItem>
    </template>
  </UiDropdown>
</template>
