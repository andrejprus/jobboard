<script setup lang="ts">
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useComponentCopy } from '@/components/copy';
import { useLanguageStore } from '@/stores/language';
import { formatDate as localizedDate } from '@/localization/format';
import type { PlatformThemePublication, PlatformThemeResponse } from '@/types/openapi.generated';

defineProps<{ workspace: PlatformThemeResponse['data']; disabled: boolean }>();
defineEmits<{ restore: [entry: PlatformThemePublication]; navigate: [page: number] }>();
const language = useLanguageStore();
const { text: t } = language;
const sharedCopy = useComponentCopy();

function formatDate(value: string) {
    return localizedDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
}
</script>

<template>
  <SettingsSection :title="t('platform_theme.history')" :description="t('platform_theme.history_help')">
    <StateBlock v-if="!workspace.history.length" state="empty" :title="t('platform_theme.history_empty')" />
    <ul v-else class="divide-y divide-subtle">
      <li v-for="entry in workspace.history" :key="entry.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
        <div>
          <p class="font-semibold">{{ t('platform_theme.publication_number', undefined, { number: entry.id }) }}</p>
          <time class="text-sm text-secondary" :datetime="entry.published_at">{{ formatDate(entry.published_at) }}</time>
          <p v-if="entry.restored_from_id !== null" class="text-sm text-secondary">
            {{ t('platform_theme.restored_from', undefined, { number: entry.restored_from_id }) }}
          </p>
        </div>
        <span v-if="entry.id === workspace.publication?.id" class="text-sm font-semibold text-strong">{{ t('platform_theme.current') }}</span>
        <UiButton icon="restore" v-else variant="secondary" size="sm" :disabled="disabled"
          :aria-label="t('platform_theme.restore_number', undefined, { number: entry.id })" @click="$emit('restore', entry)">
          {{ t('platform_theme.restore') }}
        </UiButton>
      </li>
    </ul>
    <nav v-if="workspace.history_page > 1 || workspace.history_has_next" class="flex flex-wrap gap-3" :aria-label="t('platform_theme.history')">
      <UiButton icon="back" variant="secondary" size="sm" :disabled="workspace.history_page <= 1 || disabled"
        @click="$emit('navigate', workspace.history_page - 1)">{{ sharedCopy.table.previous }}</UiButton>
      <UiButton icon="forward" variant="secondary" size="sm" :disabled="!workspace.history_has_next || disabled"
        @click="$emit('navigate', workspace.history_page + 1)">{{ sharedCopy.table.next }}</UiButton>
    </nav>
  </SettingsSection>
</template>
