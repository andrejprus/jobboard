<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { ContactMessage } from '@/types/openapi.generated';

defineProps<{
    messages: ContactMessage[];
    fetching: boolean;
    saving: number | null;
    changeStatus: (id: number, resolved: boolean) => Promise<void>;
}>();
const language = useLanguageStore();
const { text: t } = language;
const dateOptions = { dateStyle: 'medium', timeStyle: 'short' } as const;
</script>

<template>
  <ul role="list" class="space-y-4" :aria-busy="fetching || undefined">
    <li v-for="row in messages" :key="row.id" class="min-w-0">
      <UiCard as="article" class="wrap-anywhere">
        <div class="space-y-4">
          <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="ui-section-flow min-w-0 flex-1">
              <UiHeading as="h2" size="sm">{{ row.subject || row.name }}</UiHeading>
              <div class="space-y-1 text-sm text-secondary">
                <p v-if="row.subject">{{ row.name }}</p>
                <p>{{ row.email }}</p>
                <p v-if="row.category">{{ t(`enums.contact_message_category.${row.category}.label`) }}</p>
              </div>
            </div>
            <time v-if="row.created_at" :datetime="row.created_at" class="text-sm text-muted">
              {{ formatDate(row.created_at, dateOptions, language.current) }}
            </time>
          </header>
          <p class="whitespace-pre-wrap">{{ row.message }}</p>
          <p v-if="row.resolved_at" class="text-sm text-secondary">
            {{ t('enums.contact_message_status.resolved.label') }} · <time :datetime="row.resolved_at">{{ formatDate(row.resolved_at, dateOptions, language.current) }}</time>
          </p>
          <UiButton :icon="row.resolved_at ? 'refresh' : 'confirm'" variant="secondary" :disabled="saving !== null && saving !== row.id" :loading="saving === row.id"
            :loading-label="t('components.loading')" @click="changeStatus(row.id, !!row.resolved_at)">{{ t(row.resolved_at ? 'admin.contact.reopen' : 'admin.contact.resolve') }}</UiButton>
        </div>
      </UiCard>
    </li>
  </ul>
</template>
