<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUiStore } from '@/stores/platformUi';
import UiCommandPalette from '../overlays/UiCommandPalette.vue';
import UiButton from '../ui/UiButton.vue';
import UiIcon from '../icons/UiIcon.vue';

const props = defineProps({
    sections: { type: Array, required: true },
    destination: { type: Function, default: (to) => to },
});
const { text: t } = useLanguageStore();
const platform = usePlatformUiStore();
const router = useRouter();
const open = ref(false);
const items = computed(() => props.sections.flatMap((section) => section.items
    .filter((item) => item.to)
    .map((item) => ({
        id: item.id, label: t(item.labelKey), description: section.labelKey ? t(section.labelKey) : undefined,
        icon: item.icon, to: props.destination(item.to),
    }))));
</script>

<template>
  <div v-if="platform.settings.ui_navigation_search && items.length" class="workspace-search">
    <UiButton variant="ghost" size="sm" class="workspace-search-trigger" :aria-label="t('navigation.workspaceSearch')"
      :title="t('navigation.workspaceSearch')" aria-haspopup="dialog" :aria-expanded="open" @click="open = true">
      <UiIcon name="search" size="button" />
      <span class="workspace-nav-label">{{ t('navigation.workspaceSearch') }}</span>
    </UiButton>
    <UiCommandPalette v-model:open="open" :title="t('navigation.workspaceSearch')" :items="items" @select="router.push($event.to)">
      <template #item="{ item }">
        <span class="inline-flex items-center gap-2"><UiIcon :name="item.icon" size="inline" />{{ item.label }}</span>
        <small v-if="item.description">{{ item.description }}</small>
      </template>
    </UiCommandPalette>
  </div>
</template>
