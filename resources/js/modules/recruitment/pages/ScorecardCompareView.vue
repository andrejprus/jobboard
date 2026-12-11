<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { FormField, FormSelect } from '@/components/forms';
import PageHeader from '@/components/layouts/PageHeader.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { panel, secondaryButton, useWorkspaceData } from '../../../composables/employerWorkspace';

const route = useRoute();
const template = ref('');
const ids = computed(() => typeof route.query.application_ids === 'string'
    ? route.query.application_ids.split(',').filter((id) => /^[1-9]\d*$/.test(id)) : []);
const { data: templates, scoped } = useWorkspaceData(apiRoutes.audienceEmployerScorecardsTemplates());
const { data: scores, loading, error, errorState, load } = useWorkspaceData(
    () => template.value && ids.value.length >= 2 ? apiRoutes.audienceEmployerScorecardsCompare() : null,
    { filters: () => ({ template_id: template.value, application_ids: ids.value }) },
);
const criteria = computed(() => templates.value?.find((item) => item.id === template.value)?.criteria ?? []);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <PageHeader :title="uiText('employer.ui.compare-applicant-scorecards')" :description="uiText('employer.scorecards.compareIntro')">
    <template #actions><UiButton icon="forward" variant="secondary" :to="scoped(pagePath('employer.candidates'))" :class="secondaryButton">{{ uiText('employer.ui.back-to-applicants') }}</UiButton></template>
  </PageHeader>
  <FormField icon="layout" v-if="ids.length >= 2" class="mb-5 max-w-xs" :label="uiText('employer.ui.template')">
    <FormSelect v-model="template" :options="templates ?? []" :placeholder="uiText('employer.ui.choose-a-template')" />
  </FormField>
  <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <div :class="panel" class="overflow-x-auto">
      <table v-if="scores?.length" class="w-full divide-y divide-subtle text-left text-sm">
        <caption class="sr-only">{{ uiText('employer.scorecards.evaluatorGrouping') }}</caption>
        <thead><tr><th scope="col" class="p-2">{{ uiText('employer.ui.criterion') }}</th>
          <th v-for="score in scores" :key="score.id" scope="col" class="p-2">
            <UiLink :to="scoped(pagePath('employer.applications.show', { id: score.application_id }))" purpose="record" class="inline-flex items-center gap-2">
              <UiAvatar v-if="score.candidate?.name" :name="score.candidate.name" :src="score.candidate.avatar_url" :size="32" decorative />
              <span class="min-w-0 wrap-anywhere">{{ score.candidate?.name ?? uiText('employer.ui.application-value1', undefined, { value1: (score.application_id) }) }}</span>
            </UiLink>
            <span class="mt-1 flex items-center gap-2 font-normal text-secondary">
              <UiAvatar v-if="score.author" :name="score.author" :src="score.author_avatar_url" :size="24" decorative />
              <span class="min-w-0 wrap-anywhere">{{ score.author ?? uiText('employer.ui.deleted-account') }}</span>
            </span>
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
