<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName, SemanticIconName } from '@/components/icons/registry';
import UiHeading from '@/components/ui/UiHeading.vue';
import copy from '@/localization/fixed/changelog.lt.json';
import { formatApplicationName } from '@/localization/applicationName';

type Section = keyof typeof copy.sections;
type Change = { id: string; text: string; icon: string };
type Result = { date: string; sections: { key: Section; entries: Change[] }[] };
defineProps<{ results: Result[]; displayDate: (date: string) => string }>();
const sectionIcons = {
    website: 'website', account: 'profile', jobSeekers: 'candidate', employers: 'companies',
    administrators: 'admin', translations: 'languages', maintenance: 'skills',
} as const satisfies Record<Section, SemanticIconName>;
</script>

<template>
  <ol role="list" class="grid gap-8">
    <li v-for="day in results" :key="day.date" class="border-t border-subtle pt-6">
      <div role="region" :aria-label="displayDate(day.date)" class="grid gap-5 lg:grid-cols-4">
        <UiHeading as="h2" :id="`changelog-${day.date}`" class="changelog-line self-start gap-2 text-balance">
          <UiIcon name="calendar" size="navigation" class="text-primary" />
          <time :datetime="day.date">{{ displayDate(day.date) }}</time>
        </UiHeading>
        <div class="grid min-w-0 gap-8 lg:col-span-3">
          <div v-for="section in day.sections" :key="section.key" class="grid gap-4">
            <UiHeading as="h3" class="changelog-line gap-2">
              <UiIcon :name="sectionIcons[section.key]" size="navigation" class="text-primary" /><span>{{ copy.sections[section.key] }}</span>
            </UiHeading>
            <ul role="list" class="grid gap-4 text-secondary">
              <li v-for="change in section.entries" :key="change.id" class="changelog-line gap-3">
                <UiIcon :name="change.icon as IconName" />
                <span class="min-w-0">{{ formatApplicationName(change.text) }}</span>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </li>
  </ol>
</template>
