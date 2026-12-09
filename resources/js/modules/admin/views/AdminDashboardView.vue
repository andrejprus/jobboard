<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { RouterLink } from 'vue-router';
import LocationSelector from '@/components/forms/LocationSelector.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatCard from '@/components/ui/StatCard.vue';
import BarChart from '@/components/charts/BarChart.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { useAdminQuery } from '../useAdminQuery';
import MetricBreakdown from '../components/MetricBreakdown.vue';
import { adminApi } from '../api';
import { copy } from '../copy';

const props = defineProps({ page: { type: String, default: 'dashboard' } });
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const { text } = useGeographyLabels();
const filter = reactive({ period: 'all', locale: '', category: '', company: '' });
const location = ref({ country: null, region: null, city: null });
const locationFilters = computed(() => ({
    country_code: location.value.country,
    region_id: location.value.region,
    city_id: location.value.city,
}));
const options = useAdminQuery((signal) => adminApi.get('/dashboard-filters', { signal }));
const { data, loading, error, load } = useAdminQuery((signal) => adminApi.get('/dashboard', {
    params: Object.fromEntries(Object.entries({ ...filter, ...locationFilters.value }).filter(([, value]) => value != null && value !== '')),
    signal,
}));

const headline = computed(() => [
    { key: 'users', label: 'Users', to: '/admin/users', ability: 'admin.users' },
    { key: 'companies', label: 'Companies', to: '/admin/companies', ability: 'admin.companies' },
    { key: 'jobs_active', label: 'Active jobs', to: '/admin/jobs', ability: 'admin.jobs' },
    { key: 'applications', label: 'Applications', to: '/admin/applications', ability: 'admin.jobs' },
    { key: 'reports_open', label: 'Open complaints', to: '/admin/moderation', ability: 'admin.moderation' },
    ...(data.value?.technical ? [{ key: 'error_requests', label: 'API errors', to: '/admin/monitoring', ability: 'admin.technical' }] : []),
]);

const groups = computed(() => {
    const s = data.value.metrics;
    return [
        { title: 'Accounts', rows: [
            { label: 'Candidates', value: s.candidates }, { label: 'Employers', value: s.employers },
            { label: 'Active', value: s.users_active }, { label: 'Blocked', value: s.users_blocked },
        ] },
        { title: 'Vacancy lifecycle', rows: [
            { label: 'Closed', value: s.jobs_closed }, { label: 'Expired', value: s.jobs_expired },
            { label: 'Archived', value: s.jobs_archived },
            { label: 'Draft', value: s.jobs_draft }, { label: 'Paused', value: s.jobs_paused },
        ] },
        { title: 'Recruitment', rows: [
            { label: 'Submitted resumes', value: s.submitted_resumes }, { label: 'Confirmed hires', value: s.hires },
            ...(s.managed_resumes == null ? [] : [{ label: 'Managed resumes', value: s.managed_resumes }]),
            ...(s.average_days_to_close == null ? [] : [{ label: 'Average days to close', value: s.average_days_to_close }]),
        ] },
        { title: 'Occupations', rows: data.value.occupations },
        { title: 'Demanded skills', rows: data.value.skills },
        { title: 'Locations · countries', rows: data.value.countries },
        { title: 'Locations · cities', rows: data.value.cities },
        { title: 'Profile languages', rows: data.value.languages },
    ];
});

onMounted(() => {
    if (auth.can('admin.overview')) {
        load();
        options.load();
    }
});
</script>

<template>
  <section class="mx-auto max-w-screen-2xl space-y-5">
    <PageHeader
      :title="props.page === 'dashboard' ? t('dashboard.admin.title') : t('navigation.admin.analytics', copy.pages[props.page].title)"
      :description="props.page === 'dashboard' ? t('dashboard.admin.description') : copy.pages[props.page].description" />
    <StateBlock v-if="!auth.can('admin.overview')" title="Dashboard access is restricted" message="This account does not have platform statistics permissions." />
    <template v-else>
      <form class="grid items-end gap-3 rounded-xl border border-subtle bg-surface p-4 sm:grid-cols-3 2xl:grid-cols-7" aria-label="Statistics filters" @submit.prevent="load">
        <label class="text-sm font-medium text-secondary">Period
          <select v-model="filter.period" class="mt-1 block w-full rounded-md border-control text-sm">
            <option value="all">All time</option><option value="today">Today</option><option value="week">This week</option><option value="month">This month</option><option value="year">This year</option>
          </select>
        </label>
        <label class="text-sm font-medium text-secondary">Language
          <input v-model.trim="filter.locale" maxlength="12" class="mt-1 block w-full rounded-md border-control text-sm" />
        </label>
        <label class="text-sm font-medium text-secondary">Category
          <select v-model="filter.category" class="mt-1 block w-full rounded-md border-control text-sm">
            <option value="">All categories</option><option v-for="option in options.data.value?.categories" :key="option.id" :value="option.id">{{ option.name }}</option>
          </select>
        </label>
        <label class="text-sm font-medium text-secondary">Company
          <select v-model="filter.company" class="mt-1 block w-full rounded-md border-control text-sm">
            <option value="">All companies</option><option v-for="option in options.data.value?.companies" :key="option.id" :value="option.id">{{ option.name }}</option>
          </select>
        </label>
        <div class="sm:col-span-3 2xl:col-span-7">
          <LocationSelector v-model="location" :label="text('location')" />
        </div>
        <button type="submit" class="rounded-md bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-action-hover" :disabled="loading">Apply filters</button>
      </form>

      <StateBlock v-if="error" state="error" :message="error" action-label="Retry" @action="load" />
      <StateBlock v-else-if="loading && !data" state="loading" />
      <template v-else-if="data">
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6" :aria-busy="loading">
          <div v-for="item in headline" :key="item.key" class="relative">
            <StatCard :label="item.label" :value="data.metrics[item.key] ?? data.technical?.[item.key]" />
            <RouterLink v-if="auth.can(item.ability)" :to="item.to" class="absolute inset-0 rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-sky-600" :aria-label="item.label" />
          </div>
        </div>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]">
          <BarChart title="Registrations by month" :data="data.registration_trend" bar-class="fill-sky-600" />
          <div class="space-y-4">
            <MetricBreakdown title="New registrations" :rows="[
              { label: 'Today', value: data.registrations.today }, { label: 'This week', value: data.registrations.week },
              { label: 'This month', value: data.registrations.month }, { label: 'This year', value: data.registrations.year },
            ]" />
            <section class="rounded-xl border border-subtle bg-surface p-4">
              <h2 class="text-sm font-semibold text-strong">Verification queue</h2>
              <p class="mt-1 text-2xl font-semibold tabular-nums text-strong">{{ data.metrics.companies_pending }}</p>
              <RouterLink v-if="auth.can('admin.companies')" to="/admin/verification" class="text-sm font-medium text-sky-700 hover:underline">Review companies</RouterLink>
            </section>
          </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-4">
          <MetricBreakdown v-for="group in groups" :key="group.title" :title="group.title" :rows="group.rows" />
        </div>

        <section v-if="data.technical" class="flex flex-wrap gap-6 rounded-xl border border-subtle bg-surface p-4 text-sm">
          <h2 class="font-semibold text-strong">System health</h2>
          <p>Database <strong class="ml-1 capitalize">{{ data.technical.database.status }}</strong></p>
          <p>Storage <strong class="ml-1 capitalize">{{ data.technical.storage.status }}</strong></p>
          <p>API requests <strong class="ml-1 tabular-nums">{{ data.technical.api_requests }}</strong></p>
        </section>
      </template>
    </template>
  </section>
</template>
