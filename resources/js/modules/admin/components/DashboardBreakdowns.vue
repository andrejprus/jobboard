<script setup lang="ts">
import { computed } from 'vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import MetricBreakdown from '@/components/dashboard/MetricBreakdown.vue';
import type { IconName } from '@/components/icons/registry';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import { useLanguageStore } from '@/stores/language';
import type { AdminDashboardResponse, CountedLabel } from '@/types/openapi.generated';

const props = defineProps<{ data: AdminDashboardResponse['data'] }>();
const language = useLanguageStore();
const { text: t } = language;

type Metric = CountedLabel & { icon?: IconName };
type Breakdown = { key: string; icon: IconName; title: string; rows: Metric[] };
const groups = computed<Breakdown[]>(() => {
    const { metrics, languages, occupations, skills, countries, cities } = props.data;
    const recruitment: Metric[] = [
        { icon: 'send', label: t('admin.dashboard.submittedResumes'), value: metrics.submitted_resumes },
        { icon: 'verification', label: t('admin.dashboard.confirmedHires'), value: metrics.hires },
    ];
    if (metrics.managed_resumes != null) {
        recruitment.push({ icon: 'documents', label: t('admin.dashboard.managedResumes'), value: metrics.managed_resumes });
    }
    if (metrics.average_days_to_close != null) {
        recruitment.push({ icon: 'time', label: t('admin.dashboard.averageDaysToClose'), value: metrics.average_days_to_close });
    }
    return [
        { key: 'accounts', icon: 'candidates', title: t('admin.dashboard.accounts'), rows: [
            { icon: 'candidate', label: t('navigation.admin.candidates'), value: metrics.candidates },
            { icon: 'companies', label: t('admin.dashboard.employers'), value: metrics.employers },
            { icon: 'status-active', label: t('common.ui.active'), value: metrics.users_active },
            { icon: 'status-blocked', label: t('admin.dashboard.blocked'), value: metrics.users_blocked },
        ] },
        { key: 'vacancies', icon: 'jobs', title: t('jobs.lifecycle.title'), rows: [
            { icon: 'status-closed', label: t('common.ui.closed'), value: metrics.jobs_closed },
            { icon: 'status-expired', label: t('offers.status.expired'), value: metrics.jobs_expired },
            { icon: 'status-archived', label: t('jobs.lifecycle.archived'), value: metrics.jobs_archived },
            { icon: 'status-draft', label: t('offers.status.draft'), value: metrics.jobs_draft },
            { icon: 'status-paused', label: t('jobs.lifecycle.paused'), value: metrics.jobs_paused },
        ] },
        { key: 'recruitment', icon: 'resume', title: t('admin.dashboard.recruitment'), rows: recruitment },
        { key: 'languages', icon: 'languages', title: t('admin.dashboard.profileLanguages'), rows: languages },
        { key: 'occupations', icon: 'category', title: t('admin.dashboard.occupations'), rows: occupations },
        { key: 'skills', icon: 'skills', title: t('admin.dashboard.demandedSkills'), rows: skills },
        { key: 'countries', icon: 'website', title: t('geography.countries'), rows: countries },
        { key: 'cities', icon: 'location', title: t('geography.cities'), rows: cities },
    ];
});
</script>

<template>
    <UiRegion class="dashboard-breakdowns">
        <MetricBreakdown v-for="group in groups" :key="group.key" :icon="group.icon" :title="group.title" :rows="group.rows">
            <template v-if="group.key === 'countries' || group.key === 'languages'" #label="{ row }">
                <UiCountryFlag v-if="group.key === 'countries'" :code="row.label" />
                <UiCountryFlag v-else :locale="row.label" />
                {{ displayName(language.current, group.key === 'countries' ? 'region' : 'language', row.label) }}
            </template>
        </MetricBreakdown>
    </UiRegion>
</template>
