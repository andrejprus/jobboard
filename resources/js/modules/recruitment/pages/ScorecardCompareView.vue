<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { FormField, FormSelect } from '@/components/forms';
import PageHeader from '@/components/layouts/PageHeader.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { panel, secondaryButton, useWorkspaceData } from '../../../composables/employerWorkspace';
import UiMatrix from '@/components/tables/UiMatrix.vue';
import ScorecardEvaluator from '../components/ScorecardEvaluator.vue';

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
    <FormSelect searchable v-model="template" :options="templates ?? []" :placeholder="uiText('employer.ui.choose-a-template')" />
  </FormField>
  <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiRegion :class="panel" class="overflow-x-auto">
      <UiMatrix v-if="scores?.length" :columns="scores" :rows="criteria"
          :caption="uiText('employer.scorecards.evaluatorGrouping')" :row-heading="uiText('employer.ui.criterion')">
        <template #heading="{ column: score }"><ScorecardEvaluator :score="score" :scoped="scoped" /></template>
        <template #default="{ row: criterion, column: score }">
          {{ score.ratings.find((rating) => rating.criterion === criterion)?.score ?? '—' }}
        </template>
      </UiMatrix>
      <UiText inherit v-else class="text-sm text-secondary">{{ template ? uiText('employer.scorecards.assessmentsEmpty') : uiText('employer.scorecards.selectionRequired') }}</UiText>
    </UiRegion>
  </WorkspaceStatus>
</template>
