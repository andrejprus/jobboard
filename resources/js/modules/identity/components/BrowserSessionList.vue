<script setup>
import { useLanguageStore } from '@/stores/language';
import { formatDate } from '@/localization/format';
import { computed } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiIcon from '@/components/icons/UiIcon.vue';

const props = defineProps({ sessions: Array, busy: Boolean, loading: Boolean });
defineEmits(['end']);
const language = useLanguageStore();
const { text: t } = language;

const hasOthers = computed(() => props.sessions.some((session) => !session.current));
const date = (value) => formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
</script>

<template>
    <UiCard variant="surface" class="grid w-full min-w-0 gap-4 p-4 sm:gap-5 sm:p-6">
      <header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
        <div class="ui-row min-w-0 gap-3">
          <span class="grid size-10 shrink-0 place-items-center rounded-lg border border-info-line bg-info-surface text-primary">
            <UiIcon name="lucide:monitor" size="navigation" />
          </span>
          <div class="min-w-0">
            <p class="font-semibold text-strong">{{ t('auth.browserSessions') }}</p>
            <p class="text-sm text-secondary">{{ t('auth.browser') }}</p>
          </div>
        </div>
        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-surface-muted text-sm font-semibold tabular-nums text-strong"
          :aria-label="t('auth.browserSessions')">{{ sessions.length }}</span>
        <UiButton icon="logout" v-if="hasOthers" type="button" aria-haspopup="dialog" variant="secondary" :disabled="!!busy" @click="$emit('end')">
          {{ t('auth.endOtherSessions') }}
        </UiButton>
      </header>
      <ul class="grid min-w-0 gap-3" :aria-busy="loading || !!busy">
        <li v-for="session in sessions" :key="session.id"
          class="flex min-w-0 flex-col gap-3 rounded-lg border border-subtle bg-canvas p-3 sm:flex-row sm:items-center sm:justify-between sm:gap-5 sm:p-4">
          <div class="flex min-w-0 flex-1 items-center gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-md bg-surface-muted text-secondary">
              <UiIcon name="lucide:app-window" size="navigation" />
            </span>
            <div class="min-w-0 flex-1">
              <p class="break-words text-sm font-medium text-strong">{{ session.user_agent || t('auth.browser') }}</p>
              <p class="mt-1 text-sm text-secondary">{{ date(session.last_activity_at) }}</p>
              <p v-if="session.ip_address" class="mt-1 break-all font-mono text-xs text-muted">{{ session.ip_address }}</p>
            </div>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-2 sm:justify-end">
            <span v-if="session.current" class="inline-flex items-center gap-2 rounded-full bg-success-surface px-3 py-1 text-xs font-medium text-success">
              <UiIcon name="success" size="inline" />{{ t('auth.currentSession') }}
            </span>
            <UiButton icon="logout" v-else type="button" aria-haspopup="dialog" variant="secondary" size="sm" :disabled="!!busy" @click="$emit('end', session)">
              {{ t('auth.endSession') }}
            </UiButton>
          </div>
        </li>
      </ul>
    </UiCard>
</template>
