<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import { pagePath } from '../../../router/pagePath.ts';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { loadAdminDashboard, loadDashboardFilters } from '@/modules/admin/api';
import { defineAsyncComponent, computed, onMounted, reactive, ref, watch } from 'vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiStatCard from '@/components/charts/UiStatCard.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { formatDate, formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import { useAdminQuery } from '../composables/useAdminQuery';
import MetricBreakdown from '@/components/dashboard/MetricBreakdown.vue';
import { useCopy } from '../../../localization/cabinets/admin';

const UiChart = defineAsyncComponent(() => import('@/components/charts/UiChart.vue'));

const copy = useCopy();
const props = defineProps({ page: { type: String, default: 'dashboard' } });
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const { text } = useGeographyLabels();
const filter = reactive({ period: 'all', locale: '', category: '', company: '' });
const location = ref({ country: null, region: null, city: null });
const locationFilters = computed(() => ({
    country_code: location.value.country,
    region_id: location.value.region,
    city_id: location.value.city,
}));
const { data: filterData, loading: filtersLoading, error: filtersError, load: loadFilters } =
    useAdminQuery((signal) => loadDashboardFilters({ signal }));
const categories = computed(() => (filterData.value?.categories ?? []).map(({ id, name }) => ({ value: id, label: name })));
const periods = { all: 'all-time', today: 'today', week: 'this-week', month: 'this-month', year: 'this-year' };
const periodOptions = computed(() => Object.entries(periods).map(([value, key]) => ({ value, label: t('admin.ui.' + key) })));
const { data, loading, error, load } = useAdminQuery((signal) => loadAdminDashboard({
    params: Object.fromEntries(Object.entries({ ...filter, ...locationFilters.value }).filter(([, value]) => value != null && value !== '')),
    signal,
}));

const registrationTrend = computed(() => (data.value?.registration_trend ?? []).map(({ label, value }) => ({
    label: formatDate(label, { month: 'short' }, language.current) || label,
    value,
})));

const headline = computed(() => [
    { key: 'users', label: t('navigation.admin.users'), to: pagePath('admin.users'), ability: 'admin.users' },
    { key: 'companies', label: t('navigation.admin.companies'), to: pagePath('admin.companies'), ability: 'admin.companies' },
    { key: 'jobs_active', label: t('admin.dashboard.activeJobs'), to: pagePath('admin.jobs'), ability: 'admin.jobs' },
    { key: 'applications', label: t('navigation.admin.applications'), to: pagePath('admin.applications'), ability: 'admin.jobs' },
    { key: 'reports_open', label: t('admin.dashboard.openComplaints'), to: pagePath('admin.moderation'), ability: 'admin.moderation' },
    ...(data.value?.technical ? [{ key: 'error_requests', label: t('admin.ui.api-errors'), to: pagePath('admin.monitoring'), ability: 'admin.technical' }] : []),
]);

const groups = computed(() => {
    const s = data.value.metrics;
    return [
        { title: t('admin.dashboard.accounts'), rows: [
            { label: t('navigation.admin.candidates'), value: s.candidates }, { label: t('admin.dashboard.employers'), value: s.employers },
            { label: t('common.ui.active'), value: s.users_active }, { label: t('admin.dashboard.blocked'), value: s.users_blocked },
        ] },
        { title: t('jobs.lifecycle.title'), rows: [
            { label: t('common.ui.closed'), value: s.jobs_closed }, { label: t('offers.status.expired'), value: s.jobs_expired },
            { label: t('jobs.lifecycle.archived'), value: s.jobs_archived },
            { label: t('offers.status.draft'), value: s.jobs_draft }, { label: t('jobs.lifecycle.paused'), value: s.jobs_paused },
        ] },
        { title: t('admin.dashboard.recruitment'), rows: [
            { label: t('admin.dashboard.submittedResumes'), value: s.submitted_resumes }, { label: t('admin.dashboard.confirmedHires'), value: s.hires },
            ...(s.managed_resumes == null ? [] : [{ label: t('admin.dashboard.managedResumes'), value: s.managed_resumes }]),
            ...(s.average_days_to_close == null ? [] : [{ label: t('admin.dashboard.averageDaysToClose'), value: s.average_days_to_close }]),
        ] },
        { title: t('admin.dashboard.occupations'), rows: data.value.occupations },
        { title: t('admin.dashboard.demandedSkills'), rows: data.value.skills },
        { title: t('geography.countries'), rows: data.value.countries, countries: true },
        { title: t('geography.cities'), rows: data.value.cities },
        { title: t('admin.dashboard.profileLanguages'), rows: data.value.languages },
    ];
});

onMounted(() => {
    if (auth.can('admin.overview')) {
        load();
        loadFilters();
    }
});

watch(() => language.current, () => {
    if (auth.can('admin.overview')) loadFilters();
});

const uiText = t;
const healthLabels = {
    ok: 'admin.health.ok', error: 'admin.health.error',
    unavailable: 'admin.health.unavailable', read_only: 'admin.health.readOnly',
};
const health = (status) => Object.hasOwn(healthLabels, status) ? t(healthLabels[status]) : status;
</script>

<template>
  <section class="space-y-5">
    <PageHeader
      :title="props.page === 'dashboard' ? t('dashboard.admin.title') : t('navigation.admin.analytics', copy.pages[props.page].title)"
      :description="props.page === 'dashboard' ? t('dashboard.admin.description') : copy.pages[props.page].description" />
    <StateBlock v-if="!auth.can('admin.overview')" :title="uiText('admin.ui.dashboard-access-is-restricted')" :message="uiText('admin.dashboard.permissionRequired')" />
    <template v-else>
      <UiForm validation-route="audience.admin.dashboard" class="ui-surface grid items-start gap-3 p-4 sm:grid-cols-3 2xl:grid-cols-7" :aria-label="uiText('admin.ui.statistics-filters')" @submit="load">
        <FormField name="period" icon="calendar" :label="uiText('admin.ui.period')">
          <FormSearchActions>
            <FormSelect v-model="filter.period" :options="periodOptions" />
            <template #actions>
              <UiButton icon="filters" type="submit" :loading="loading" :loading-label="uiText('components.loading')">{{ uiText('common.ui.apply-filters') }}</UiButton>
            </template>
          </FormSearchActions>
        </FormField>
        <FormField name="locale" icon="languages" :label="uiText('candidate.settings.language')">
          <FormInput v-model.trim="filter.locale" maxlength="12" dir="ltr" spellcheck="false"><template #prefix><UiCountryFlag :locale="filter.locale" /></template></FormInput>
        </FormField>
        <FormField name="category" icon="category" :label="uiText('common.ui.category')" :loading="filtersLoading" :disabled="!!filtersError">
          <OccupationPicker category-only :category="filter.category" :options="categories"
            :placeholder="uiText('admin.ui.all-categories-2')" @apply="filter.category = Number($event.categories[0]) || ''" />
        </FormField>
        <FormField name="company" icon="companies" :label="uiText('navigation.employer.section.company')" :loading="filtersLoading" :disabled="!!filtersError">
          <FormSelect v-model="filter.company" :placeholder="uiText('admin.ui.all-companies')" :options="filterData?.companies ?? []" />
        </FormField>
        <UiAlert v-if="filtersError" variant="danger" :message="filtersError" class="sm:col-span-3 2xl:col-span-7" announce>
          <template #actions><UiButton icon="refresh" variant="secondary" size="sm" @click="loadFilters">{{ uiText('common.retry') }}</UiButton></template>
        </UiAlert>
        <div class="sm:col-span-3 2xl:col-span-7">
          <FormLocationSelect v-model="location" :label="text('location')" />
        </div>
      </UiForm>

      <StateBlock v-if="error" state="error" :message="error" :action-label="uiText('common.retry')" @action="load" />
      <StateBlock v-else-if="loading && !data" state="loading" layout="dashboard" />
      <template v-else-if="data">
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6" :aria-busy="loading">
          <div v-for="item in headline" :key="item.key" class="relative">
            <UiStatCard :label="item.label" :value="data.metrics[item.key] ?? data.technical?.[item.key]" />
            <UiLink v-if="auth.can(item.ability)" :to="item.to" purpose="record" variant="plain" class="absolute inset-0 rounded-lg" :aria-label="item.label" />
          </div>
        </div>

        <div class="grid gap-4 xl:layout-admin-dashboard">
          <UiChart :title="uiText('admin.ui.registrations-by-month')" :data="registrationTrend" bar-class="fill-info" />
          <div class="space-y-4">
            <MetricBreakdown :title="uiText('admin.ui.new-registrations')" :rows="[
              { label: t('admin.ui.today'), value: data.registrations.today }, { label: t('admin.ui.this-week'), value: data.registrations.week },
              { label: t('admin.ui.this-month'), value: data.registrations.month }, { label: t('admin.ui.this-year'), value: data.registrations.year },
            ]" />
            <UiCard variant="surface" class="p-4">
              <UiHeading as="h2" class="text-card-title text-strong">{{ uiText('admin.ui.verification-queue') }}</UiHeading>
              <p class="mt-1 text-2xl font-semibold tabular-nums text-strong">{{ formatNumber(data.metrics.companies_pending, undefined, language.current) }}</p>
              <UiButton v-if="auth.can('admin.companies')" :to="{ name: 'admin.verification' }" icon="verification" variant="secondary" size="sm" class="mt-2">{{ uiText('admin.ui.review-companies') }}</UiButton>
            </UiCard>
          </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-4">
          <MetricBreakdown v-for="group in groups" :key="group.title" :title="group.title" :rows="group.rows">
            <template v-if="group.countries" #label="{ row }">
              <span class="flex items-center gap-2">
                <UiCountryFlag :code="row.label" />{{ displayName(language.current, 'region', row.label) }}
              </span>
            </template>
          </MetricBreakdown>
        </div>

        <UiCard variant="surface" v-if="data.technical" class="flex flex-wrap gap-6 p-4 text-sm">
          <UiHeading as="h2" class="font-semibold text-strong">{{ uiText('admin.ui.system-health') }}</UiHeading>
          <p>{{ uiText('admin.ui.database') }} <strong class="ms-1">{{ health(data.technical.database.status) }}</strong></p>
          <p>{{ uiText('admin.ui.storage') }} <strong class="ms-1">{{ health(data.technical.storage.status) }}</strong></p>
          <p>{{ uiText('admin.ui.api-requests') }} <strong class="ms-1 tabular-nums">{{ formatNumber(data.technical.api_requests, undefined, language.current) }}</strong></p>
        </UiCard>
      </template>
    </template>
  </section>
</template>
