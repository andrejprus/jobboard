<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { navSections } from '../nav';

defineProps({ title: { type: String, required: true }, description: String, eyebrow: String });
const route = useRoute();
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const pages = new Map(navSections.flatMap(group => group.items.map(item => [item.id, item])));
const page = computed(() => String(route?.name ?? '').replace(/^admin\./, ''));
const current = computed(() => pages.get(page.value));
const related = {
    dashboard: ['users', 'companies', 'jobs'],
    analytics: ['jobs', 'applications'],
    monitoring: ['audit-log'],
    'audit-log': ['monitoring'],
    'platform-quality': ['companies', 'references', 'geography'],
    'translation-dictionaries': ['references', 'geography'],
    'translation-terminology': ['translations'],
    verification: ['companies'],
    backup: ['monitoring'],
    applications: ['jobs', 'candidates'],
    'page-sections': ['jobs'],
};
const links = computed(() => (related[page.value] ?? []).map(key => pages.get(key))
    .filter(item => item && auth.can(item.ability)));
</script>

<template>
  <PageHeader :title="title" :description="description" :eyebrow="eyebrow">
    <template #leading>
      <UiIcon :name="current?.icon ?? 'admin'" size="primary" class="shrink-0 text-brand" decorative />
    </template>
    <template v-if="$slots.actions || links.length" #actions>
      <UiButton v-for="item in links" :key="item.id" :to="item.to" :icon="item.icon" variant="secondary" size="sm">
        {{ t(item.labelKey) }}
      </UiButton>
      <slot name="actions" />
    </template>
  </PageHeader>
</template>
