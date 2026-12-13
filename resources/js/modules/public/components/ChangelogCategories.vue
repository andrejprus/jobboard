<script setup lang="ts">
import { computed } from 'vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import copy from '@/localization/fixed/changelog.lt.json';
import { sectionIcons, type Section } from '../content/changelog';

const props = defineProps<{ items: { key: Section; count: number }[]; modelValue: Section | '' }>();
defineEmits<{ 'update:modelValue': [section: Section | ''] }>();
const choices = computed(() => [
    { key: '' as const, label: copy.filters.allSections, icon: 'category', count: props.items.reduce((sum, item) => sum + item.count, 0) },
    ...props.items.map(({ key, count }) => ({ key, count, label: copy.sections[key], icon: sectionIcons[key] })),
]);
</script>

<template>
    <UiCard as="aside" variant="surface" class="changelog-categories" :aria-label="copy.filters.section">
        <UiHeading as="h2" class="changelog-line gap-2">
            <UiIcon name="filters" size="navigation" /><span>{{ copy.filters.section }}</span>
        </UiHeading>
        <UiButton v-for="choice in choices" :key="choice.key" :icon="choice.icon" variant="ghost"
            :aria-pressed="modelValue === choice.key" @click="$emit('update:modelValue', choice.key)">
            <span>{{ choice.label }}</span>
            <UiBadge :variant="modelValue === choice.key ? 'info' : 'neutral'" size="sm">{{ choice.count }}</UiBadge>
        </UiButton>
    </UiCard>
</template>
