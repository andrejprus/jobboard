<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { panel } from '@/composables/employerWorkspace';

defineProps({ operations: Object, scoped: Function });
const language = useLanguageStore();
const { text: t } = language;
const number = (value) => formatNumber(value, undefined, language.current);
</script>

<template>
    <div class="grid gap-3" :class="{ 'sm:grid-cols-2': operations.overdue_tasks !== null }" data-test="employer-dashboard-operations">
      <UiLink v-if="operations.overdue_tasks !== null" :to="scoped(pagePath('employer.tasks'))" purpose="record" variant="plain" :class="panel" class="flex items-center gap-3 hover:border-control">
        <span class="rounded-md p-2" :class="operations.overdue_tasks ? 'bg-warning-surface text-warning' : 'bg-surface-muted text-secondary'"><UiIcon name="tasks" size="navigation" /></span>
        <span class="flex-1 text-sm font-medium text-secondary">{{ t('employer.dashboard.overdueTasks') }}</span>
        <strong class="text-card-title text-strong">{{ number(operations.overdue_tasks) }}</strong>
      </UiLink>
      <UiLink :to="scoped(pagePath('employer.messages'))" purpose="record" variant="plain" :class="panel" class="flex items-center gap-3 hover:border-control">
        <span class="rounded-md bg-info-surface p-2 text-info"><UiIcon name="messages" size="navigation" /></span>
        <span class="flex-1 text-sm font-medium text-secondary">{{ t('employer.dashboard.unreadMessages') }}</span>
        <strong class="text-card-title text-strong">{{ number(operations.unread_messages) }}</strong>
      </UiLink>
    </div>
</template>
