<script setup>
import { useLanguageStore } from '@/stores/language';
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { field, panel, secondaryButton, useWorkspaceData } from '../../../composables/employerWorkspace';

const route = useRoute();
const template = ref('');
const ids = computed(() => typeof route.query.application_ids === 'string'
    ? route.query.application_ids.split(',').filter((id) => /^[1-9]\d*$/.test(id)) : []);
const { data: templates, scoped } = useWorkspaceData('/scorecards/templates');
const { data: scores, loading, error, load } = useWorkspaceData(
    () => template.value && ids.value.length >= 2 ? '/scorecards/compare' : null,
    { filters: () => ({ template_id: template.value, application_ids: ids.value }) },
);
const criteria = computed(() => templates.value?.find((item) => item.id === template.value)?.criteria ?? []);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.compare-applicant-scorecards')" :description="uiText('employer.scorecards.compareIntro')">
    <template #actions><RouterLink :to="scoped('/employer/candidates')" :class="secondaryButton">{{ uiText('employer.ui.back-to-applicants') }}</RouterLink></template>
  </PageHeader>
  <label v-if="ids.length >= 2" class="mb-5 block max-w-xs space-y-1 text-sm"><span>{{ uiText('employer.ui.template') }}</span>
    <select v-model="template" :class="field">
      <option value="">{{ uiText('employer.ui.choose-a-template') }}</option><option v-for="item in templates ?? []" :key="item.id" :value="item.id">{{ item.name }}</option>
    </select>
  </label>
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div :class="panel" class="overflow-x-auto">
      <table v-if="scores?.length" class="w-full divide-y divide-subtle text-left text-sm">
        <caption class="sr-only">{{ uiText('employer.scorecards.evaluatorGrouping') }}</caption>
        <thead><tr><th scope="col" class="p-2">{{ uiText('employer.ui.criterion') }}</th>
          <th v-for="score in scores" :key="score.id" scope="col" class="p-2">
            <RouterLink :to="scoped(`/employer/applications/${score.application_id}`)" class="text-info hover:underline">{{ uiText('employer.ui.application-value1', undefined, { value1: (score.application_id) }) }}</RouterLink>
            <span class="block font-normal text-secondary">{{ score.author ?? uiText('employer.ui.deleted-account') }}</span>
          </th>
        </tr></thead>
        <tbody class="divide-y divide-subtle">
          <tr v-for="criterion in criteria" :key="criterion"><th scope="row" class="p-2 font-medium">{{ criterion }}</th>
            <td v-for="score in scores" :key="score.id" class="p-2">{{ score.ratings.find((rating) => rating.criterion === criterion)?.score ?? '—' }}</td>
          </tr>
        </tbody>
      </table>
      <p v-else class="text-sm text-secondary">{{ template ? uiText('employer.scorecards.assessmentsEmpty') : uiText('employer.scorecards.selectionRequired') }}</p>
    </div>
  </WorkspaceStatus>
</template>
