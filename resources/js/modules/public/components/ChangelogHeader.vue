<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiText from '@/components/ui/UiText.vue';
import copy from '@/localization/fixed/changelog.lt.json';
import { formatApplicationName } from '@/localization/applicationName';

defineProps<{ date?: string }>();
const month = new Intl.DateTimeFormat('lt', { month: 'long', timeZone: 'UTC' });
</script>

<template>
    <UiRegion as="header" class="changelog-header">
        <UiHeading as="h1" size="xl" id="changelog-title" class="changelog-line gap-3">
            <UiIcon name="history" size="category" /><span>{{ copy.title }}</span>
        </UiHeading>
        <UiText inherit>{{ formatApplicationName(copy.intro) }}</UiText>
        <span v-if="date" class="changelog-calendar" aria-hidden="true">
            <span>{{ month.format(new Date(date)) }}</span>
            {{ date.slice(-2) }}
        </span>
    </UiRegion>
</template>
