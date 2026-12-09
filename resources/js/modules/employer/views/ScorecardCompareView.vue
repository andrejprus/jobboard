<script setup>
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import { field, panel, secondaryButton, useWorkspaceData } from '../workspace';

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
</script>

<template>
  <PageHeader title="Compare applicant scorecards" description="Compare assessments using the same template and criteria.">
    <template #actions><RouterLink :to="scoped('/employer/candidates')" :class="secondaryButton">Back to applicants</RouterLink></template>
  </PageHeader>
  <label v-if="ids.length >= 2" class="mb-5 block max-w-xs space-y-1 text-sm"><span>Template</span>
    <select v-model="template" :class="field">
      <option value="">Choose a template</option><option v-for="item in templates ?? []" :key="item.id" :value="item.id">{{ item.name }}</option>
    </select>
  </label>
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div :class="panel" class="overflow-x-auto">
      <table v-if="scores?.length" class="w-full divide-y divide-gray-200 text-left text-sm">
        <caption class="sr-only">Scorecards by application and evaluator</caption>
        <thead><tr><th scope="col" class="p-2">Criterion</th>
          <th v-for="score in scores" :key="score.id" scope="col" class="p-2">
            <RouterLink :to="scoped(`/employer/applications/${score.application_id}`)" class="text-primary-700 hover:underline">Application #{{ score.application_id }}</RouterLink>
            <span class="block font-normal text-gray-600">{{ score.author ?? 'Deleted account' }}</span>
          </th>
        </tr></thead>
        <tbody class="divide-y divide-gray-100">
          <tr v-for="criterion in criteria" :key="criterion"><th scope="row" class="p-2 font-medium">{{ criterion }}</th>
            <td v-for="score in scores" :key="score.id" class="p-2">{{ score.ratings.find((rating) => rating.criterion === criterion)?.score ?? '—' }}</td>
          </tr>
        </tbody>
      </table>
      <p v-else class="text-sm text-gray-600">{{ template ? 'No assessments use this template.' : 'Select at least two applications and choose a template.' }}</p>
    </div>
  </WorkspaceStatus>
</template>
