<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import { sectionIcons, type Result } from '../content/changelog';
import UiHeading from '@/components/ui/UiHeading.vue';
import copy from '@/localization/fixed/changelog.lt.json';
import { formatApplicationName } from '@/localization/applicationName';

defineProps<{ results: Result[]; displayDate: (date: string) => string }>();
</script>

<template>
  <ol role="list" class="changelog-timeline">
    <li v-for="day in results" :key="day.date">
      <UiRegion role="region" :aria-label="displayDate(day.date)" class="changelog-day">
        <UiHeading as="h2" :id="`changelog-${day.date}`" class="changelog-date changelog-line gap-2">
            <UiIcon name="calendar" size="navigation" />
            <time :datetime="day.date">{{ displayDate(day.date) }}</time>
        </UiHeading>
        <UiRegion class="changelog-groups">
          <UiCard v-for="section in day.sections" :key="section.key" variant="surface" class="changelog-topic">
            <UiHeading v-if="section.key !== 'mobile'" as="h3" class="changelog-line gap-2">
              <UiIcon :name="sectionIcons[section.key]" size="navigation" /><span>{{ copy.sections[section.key] }}</span>
            </UiHeading>
            <ul role="list" class="changelog-entries">
              <li v-for="change in section.entries" :key="change.id" class="changelog-line gap-3">
                <UiIcon :name="change.icon as IconName" size="navigation" />
                <span class="min-w-0">{{ formatApplicationName(change.text) }}</span>
              </li>
            </ul>
          </UiCard>
        </UiRegion>
      </UiRegion>
    </li>
  </ol>
</template>
