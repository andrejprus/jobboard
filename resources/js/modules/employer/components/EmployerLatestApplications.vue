<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import { humanize, panel } from '@/composables/employerWorkspace';

defineProps({ applications: Array, scoped: Function });
const language = useLanguageStore();
const { text: t } = language;
</script>

<template>
    <section :class="panel" aria-labelledby="recent-applications">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <UiHeading as="h2" id="recent-applications" class="font-semibold text-strong">{{ t('common.ui.recent-applications') }}</UiHeading>
        <UiButton :to="scoped(pagePath('employer.candidates'))" icon="candidates" variant="ghost" size="sm">{{ t('employer.ui.view-all') }}</UiButton>
      </div>
      <ul v-if="applications.length" class="divide-y divide-subtle">
        <li v-for="application in applications" :key="application.id" class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
          <div class="flex min-w-0 items-center gap-2 wrap-anywhere">
            <UiAvatar v-if="application.candidate" :name="application.candidate.name" :src="application.candidate.avatar_url" :size="32" decorative />
            <div class="min-w-0">
              <UiLink :to="scoped(pagePath('employer.applications.show', { id: application.id }))" purpose="record" class="font-semibold">{{ application.candidate?.name ?? application.job?.title }}</UiLink>
              <p v-if="application.candidate" class="text-secondary">{{ application.job?.title }}</p>
            </div>
          </div>
          <span class="rounded-sm bg-surface-muted px-3 py-1 text-xs font-medium text-secondary">{{ humanize(application.status) }}</span>
        </li>
      </ul>
      <p v-else class="py-3 text-sm text-secondary">{{ t('employer.dashboard.applicationsEmpty') }}</p>
    </section>
</template>
