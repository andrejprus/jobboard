<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import { useLanguageStore } from '@/stores/language';
import { primaryButton, useWorkspaceData } from '@/composables/employerWorkspace';
import EmployerOperationLinks from '../components/EmployerOperationLinks.vue';
import EmployerHiringOverview from '../components/EmployerHiringOverview.vue';
import EmployerLatestApplications from '../components/EmployerLatestApplications.vue';
import EmployerTeamActivity from '../components/EmployerTeamActivity.vue';
import EmployerHiringInsights from '../components/EmployerHiringInsights.vue';

const language = useLanguageStore();
const { data, loading, error, errorState, load, scoped } = useWorkspaceData(apiRoutes.audienceEmployerDashboard(), { locale: () => language.current });
const { text: t } = language;
</script>

<template>
  <PageHeader :title="t('dashboard.employer.title')"
    :description="data?.company ? t('dashboard.employer.description', undefined, { company: data.company.name }) : ''">
    <template v-if="data?.can_manage_jobs" #actions>
      <UiButton :to="scoped(pagePath('employer.jobs.new'))">
        <UiIcon name="add" size="button" />{{ t('navigation.postJob') }}
      </UiButton>
    </template>
  </PageHeader>

  <WorkspaceStatus layout="dashboard" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <StateBlock v-if="data && !data.company" :title="t('employer.ui.create-a-company-workspace')" :message="t('employer.dashboard.companySetupHint')">
      <template #action><UiButton icon="companies" :to="scoped(pagePath('employer.company'))" :class="primaryButton">{{ t('employer.ui.set-up-company') }}</UiButton></template>
    </StateBlock>

    <UiRegion v-else-if="data?.company" class="space-y-6">
      <EmployerOperationLinks v-if="data.operations" :operations="data.operations" :scoped="scoped" />

      <EmployerHiringOverview :data="data" :scoped="scoped" />

      <UiRegion v-if="data.hiring" class="grid items-start gap-4 xl:grid-cols-2">
        <EmployerLatestApplications :applications="data.latest_applications" :scoped="scoped" />

        <EmployerTeamActivity :activity="data.activity" :scoped="scoped" />
      </UiRegion>

      <EmployerHiringInsights v-if="data.insights" :insights="data.insights" :can-view-jobs="Boolean(data.vacancies)" :scoped="scoped" />

    </UiRegion>
  </WorkspaceStatus>
</template>
