<script setup lang="ts">
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate, humanize, panel } from '@/composables/employerWorkspace';

type Change = {
    id: number;
    action: string;
    actor_id?: number | null;
    created_at: string;
    meta?: { before?: Record<string, string>; after?: Record<string, string>; fields?: string[] };
};
defineProps<{ history: Change[] }>();

const { text: t } = useLanguageStore();
</script>

<template>
  <section :class="panel" class="ui-section-flow">
    <UiHeading as="h2" class="font-semibold">{{ t('common.ui.change-history') }}</UiHeading>
    <ol class="divide-y divide-subtle text-sm">
      <li v-for="change in history" :key="change.id" class="py-2">
        {{ change.action.replaceAll('.', ' ') }} · {{ formatDate(change.created_at) }}
        <span v-if="change.actor_id" class="text-muted"> {{ t('employer.ui.account-value1', undefined, { value1: (change.actor_id) }) }}</span>
        <UiDisclosure v-if="Object.keys(change.meta?.after ?? {}).length" class="mt-1 text-secondary" summary-class="cursor-pointer" :summary="t('employer.ui.changed-fields')">
          <dl class="mt-2 space-y-2 pl-3">
            <div v-for="(value, key) in change.meta?.after" :key="key">
              <dt class="font-medium"><UiIcon :name="fieldIcon(key)" class="me-1" decorative /> {{ humanize(key) }}</dt>
              <dd class="break-words whitespace-pre-wrap text-secondary">{{ t('employer.ui.previous-value1-updated-value2', undefined, { value1: (change.meta?.before?.[key] ?? '—'), value2: (value ?? '—') }) }}</dd>
            </div>
          </dl>
        </UiDisclosure>
        <p v-else-if="change.meta?.fields?.length" class="mt-1 text-secondary">{{ change.meta.fields.map(humanize).join(', ') }}</p>
      </li>
    </ol>
  </section>
</template>
