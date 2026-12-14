<script setup lang="ts">
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import type { EmployerJobManagementRow } from '@/types/openapi.generated';
import { ModerationStatus, type JobLifecycle } from '@/generated/enums';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { jobLifecyclePresentation } from '@/components/data-display/enumStatus';
import UiLink from '@/components/ui/UiLink.vue';
import { formatJobSalary } from '../utils/jobPresentation';
import { humanize } from '@/composables/employerWorkspace';

const props = defineProps<{ row: EmployerJobManagementRow; to: RouteLocationRaw; card?: boolean }>();
const language = useLanguageStore();
const { text: t } = language;
const lifecycle = computed(() => jobLifecyclePresentation[props.row.lifecycle as JobLifecycle]);
const label = computed(() => lifecycle.value ? t(lifecycle.value.label) : humanize(props.row.lifecycle));
const salary = computed(() => formatJobSalary(props.row.salary, props.row.salary_range, props.row.currency, language.current, t));
</script>

<template>
  <template v-if="card">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <UiHeading as="h2" class="min-w-0 grow basis-48 wrap-anywhere text-card-title">
        <UiLink purpose="record" :to="to" class="text-info underline">{{ row.title }}</UiLink>
      </UiHeading>
      <UiStatusBadge :status="row.lifecycle" :label="label"
        :variant="lifecycle?.variant" :icon="lifecycle?.icon" />
    </div>
    <p v-if="row.moderation_status === ModerationStatus.Hidden" class="text-sm text-secondary">{{ t('employer.jobs.moderationHidden') }}</p>
    <p v-if="row.location || salary" class="wrap-anywhere text-sm text-secondary">{{ [row.location, salary].filter(Boolean).join(' · ') }}</p>
  </template>
  <div v-else class="min-w-40 space-y-2">
    <UiLink purpose="record" :to="to" class="wrap-anywhere font-semibold text-info underline">{{ row.title }}</UiLink>
    <div><UiStatusBadge :status="row.lifecycle" :label="label"
      :variant="lifecycle?.variant" :icon="lifecycle?.icon" /></div>
    <p v-if="row.moderation_status === ModerationStatus.Hidden" class="text-secondary">{{ t('employer.jobs.moderationHidden') }}</p>
    <p v-if="row.location" class="wrap-anywhere text-secondary">{{ row.location }}</p>
    <p v-if="salary" class="wrap-anywhere text-strong">{{ salary }}</p>
  </div>
</template>
