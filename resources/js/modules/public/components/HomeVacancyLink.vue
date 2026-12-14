<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, type LocationQueryRaw } from 'vue-router';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import UiButton from '@/components/ui/UiButton.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';

const { count, query } = defineProps<{
    label: string;
    count: number;
    icon: IconName;
    query: LocationQueryRaw;
    country?: string;
    category?: boolean;
    shortcut?: string;
}>();
const route = useRoute();
const language = useLanguageStore();
const formatted = computed(() => formatNumber(count, undefined, language.current));
const destination = computed(() => ({ name: 'jobs', query: { ...query, lang: route.query.lang } }));
</script>

<template>
    <UiButton :to="destination" variant="ghost" :class="shortcut ? 'home-quick-link' : 'home-discovery-item'"
        :data-test="shortcut ? 'home-quick-' + shortcut : undefined">
        <template #leading>
            <UiIcon :name="icon" :size="category ? 'category' : shortcut ? 'primary' : 'button'" />
        </template>
        <UiCountryFlag v-if="country" :code="country" />
        <span>{{ label }}</span>
        <strong aria-hidden="true">{{ formatted }}</strong>
        <span class="sr-only">{{ language.text('home.jobsCount', undefined, { value1: formatted }) }}</span>
    </UiButton>
</template>
