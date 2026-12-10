<script setup>
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { panel, secondaryButton, useWorkspaceData } from '@/composables/employerWorkspace';
import { useLanguageStore } from '@/stores/language';
import { computed, inject, ref, watch } from 'vue';
import { useRoute } from 'vue-router';

const route = useRoute();
const page = ref(1);
const company = inject('selectedEmployerCompany', ref(null));
const canRecommend = computed(() => ['jobs.view', 'candidates.search'].every((ability) => company.value?.abilities?.includes(ability)));
watch(() => route.query.company_id, () => { page.value = 1; });
const { data, meta, loading, error, errorState, load, scoped } = useWorkspaceData(() => canRecommend.value ? '/jobs' : null,
    { filters: () => ({ page: page.value, lifecycle: 'active' }) });
const { text: t } = useLanguageStore();
</script>

<template>
  <PageHeader :title="t('navigation.employer.recommended-candidates')" :description="t('employer.workspace.recommendationIntro')" />
  <StateBlock v-if="!canRecommend" :title="t('errors.workspaceUnavailable')" />
  <WorkspaceStatus v-else :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <ul v-if="data?.length" :class="panel" class="divide-y divide-subtle">
      <li v-for="job in data" :key="job.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
        <h2 class="min-w-0 wrap-anywhere font-semibold text-strong">{{ job.title }}</h2>
        <RouterLink :to="scoped(`/employer/jobs/${job.id}/matches`)" :class="secondaryButton">{{ t('employer.ui.candidate-matches') }}</RouterLink>
      </li>
    </ul>
    <StateBlock v-else :title="t('employer.workspace.noActiveJobs')" />
    <UiPagination class="mt-4" :page="page" :last-page="meta.last_page ?? 1" size="md" compact @update:page="page = $event" />
  </WorkspaceStatus>
</template>
