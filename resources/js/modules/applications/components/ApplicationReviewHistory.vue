<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import type { EmployerApplicationDetail } from '@/types/openapi.generated';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate, panel } from '@/composables/employerWorkspace';

const props = defineProps<{ application: EmployerApplicationDetail }>();
const { text: t } = useLanguageStore();
const label = (key: string) => props.application.stages.find((stage) => stage.key === key)?.name ?? key;
</script>

<template>
  <section :class="panel" class="min-w-0 wrap-anywhere">
    <UiHeading as="h3" class="font-semibold">{{ t('employer.ui.stage-history') }}</UiHeading>
    <ul v-if="application.history.length" class="mt-2 divide-y divide-subtle">
      <li v-for="step in application.history" :key="step.id" class="py-2 text-sm text-secondary">
        <div v-if="step.actor" class="mb-1 flex items-center gap-2">
          <UiAvatar :src="step.actor.avatar_url" :name="step.actor.name" :size="24" decorative />
          <span>{{ step.actor.name }}</span>
        </div>
        <template v-if="step.from_stage">
          {{ label(step.from_stage) }} <UiIcon name="forward" :label="t('common.ui.transition-to')" />
        </template>
        {{ label(step.to_stage) }}
        <span v-if="step.closing_reason_name"> · {{ step.closing_reason_name }}</span>
        <time v-if="step.created_at" :datetime="step.created_at" class="block text-xs text-muted">{{ formatDate(step.created_at) }}</time>
      </li>
    </ul>
    <p v-else class="mt-2 text-sm text-secondary">{{ t('employer.ui.no-recorded-changes') }}</p>
  </section>
</template>
