<script setup>
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { loadPublicCompany } from '@/modules/companies/api';
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import { readFailure } from '@/api/errors';
import { safeWebUrl } from '@/components/forms/safeWebUrl';
import UiIcon from '@/components/icons/UiIcon.vue';
import JobList from '@/components/jobs/JobList.vue';
import JobListSkeleton from '@/components/jobs/JobListSkeleton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/components/feedback/ReportContent.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import MediaGallery from '@/components/data-display/MediaGallery.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import { formatNumber } from '@/localization/format';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';
import CompanyBrandHeader from '../components/CompanyBrandHeader.vue';
import CompanyContactPanel from '../components/CompanyContactPanel.vue';

const route = useRoute();
const router = useRouter();
const language = useLanguageStore();
const label = (key) => language.text(`company.public.${key}`);
const company = ref(null);
const pagination = ref({});
const error = ref('');
const errorState = ref('error');
const loading = ref(true);
const retry = ref(0);
const openingsPanel = ref(null);
const profile = computed(() => company.value?.profile ?? {});
const featuredOpenings = computed(() => (company.value?.jobs ?? []).slice(0, 2));
const narrativeFields = computed(() => [
    { field: 'products_services', icon: 'briefcase' },
    { field: 'mission', icon: 'companies' },
    { field: 'history', icon: 'history' },
    { field: 'culture', icon: 'team' },
    { field: 'work_conditions', icon: 'jobs' },
    { field: 'benefits', icon: 'favorites' },
    { field: 'development', icon: 'education' },
    { field: 'hiring_process', icon: 'interview' },
].filter(({ field }) => profile.value[field]));
const hasAbout = computed(() => Boolean(company.value?.description || narrativeFields.value.length || profile.value.office_photos?.length));
const website = computed(() => safeWebUrl(company.value?.website) ? company.value.website : null);
const hasContact = computed(() => Boolean(website.value || profile.value.public_address || profile.value.public_email
    || profile.value.public_phone || profile.value.careers_url || profile.value.linkedin_url || profile.value.facebook_url
    || profile.value.social_links?.length || profile.value.office_hours || profile.value.arrival_instructions
    || profile.value.accessibility_info || (profile.value.office_latitude != null && profile.value.office_longitude != null)));
const sections = computed(() => [
    { id: 'overview', icon: 'companies' },
    ...(company.value?.jobs_count > 0 ? [{ id: 'jobs', icon: 'jobs' }] : []),
    ...(hasAbout.value ? [{ id: 'about', icon: 'info' }] : []),
    ...(hasContact.value || route.query.tab === 'contact' ? [{ id: 'contact', icon: 'phone' }] : []),
].map((item) => ({ ...item, label: label(item.id) })));
const activeTab = computed(() => {
    const requested = route.query.tab ?? (route.query.page ? 'jobs' : 'overview');
    return sections.value.some(({ id }) => id === requested) ? requested : 'overview';
});
const localizedLanguages = computed(() => {
    const labels = new Intl.DisplayNames([language.current], { type: 'language' });
    return (profile.value.company_languages ?? []).map((code) => {
        try {
            return { code, label: labels.of(code) ?? code };
        } catch {
            return { code, label: code };
        }
    });
});
const overviewFacts = computed(() => [
    { key: 'company.editor.field.employee_count', value: profile.value.employee_count == null ? null : formatNumber(profile.value.employee_count, {}, language.current) },
    { key: 'company.editor.field.founded_year', value: profile.value.founded_year },
].filter(({ value }) => value != null && value !== ''));

watch([() => route.params.slug, () => route.query.page, retry, () => language.current], async ([slug, page], [previousSlug], onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    error.value = '';
    errorState.value = 'error';
    if (slug !== previousSlug) {
        company.value = null;
        pagination.value = {};
    }
    loading.value = true;
    try {
        const { data } = await loadPublicCompany(encodeURIComponent(slug), {
            params: { page }, signal: request.signal, ...(retry.value ? { fresh: true } : {}),
        });
        if (request.signal.aborted) return;
        company.value = data.data;
        pagination.value = data.meta?.jobs ?? {};
    } catch (failure) {
        if (!request.signal.aborted) {
            const issue = readFailure(failure);
            error.value = errorMessage(failure, label('loadError'));
            errorState.value = issue.state;
            if (!issue.retain) {
                company.value = null;
                pagination.value = {};
            }
        }
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
}, { immediate: true });

function selectTab(tab) {
    return router.replace({ query: { ...route.query, tab: tab === 'overview' ? undefined : tab, page: tab === 'jobs' ? route.query.page : undefined } });
}

async function openJobs() {
    if (activeTab.value !== 'jobs') await router.push({ query: { ...route.query, tab: 'jobs' } });
    await nextTick();
    openingsPanel.value?.focus();
}

function go(page) {
    router.push({ query: { ...route.query, tab: page === 1 ? 'jobs' : undefined, page: page === 1 ? undefined : String(page) } });
}
</script>

<template>
  <div class="space-y-4 py-5 sm:space-y-6 sm:py-8">
    <StateBlock v-if="loading && !company" state="loading" layout="detail" :title="label('loading')" />
    <StateBlock v-else-if="error && !company" :state="errorState" :title="errorState === 'error' ? label('unavailable') : undefined" :message="error"
      :action-label="language.text('jobs.search.retry')" @action="retry++" />
    <template v-else-if="company">
      <CompanyBrandHeader :company="company" :website="website" @open-jobs="openJobs" />
      <UiTabs :items="sections" :model-value="activeTab" :label="label('sections')" @update:model-value="selectTab">
        <template #tab="{ item }">
          <span class="inline-flex items-center gap-2"><UiIcon :name="item.icon" aria-hidden="true" />{{ item.label }}</span>
        </template>
        <template #overview>
          <section v-if="activeTab === 'overview'" class="space-y-5 py-4">
            <div v-if="company.description || overviewFacts.length || localizedLanguages.length || profile.products_services"
              class="grid min-w-0 items-start gap-4 sm:gap-6" :class="{ 'lg:grid-cols-3': company.description && (overviewFacts.length || localizedLanguages.length) }">
              <section v-if="company.description || profile.products_services" class="ui-surface min-w-0 space-y-3 p-4 sm:p-6"
                :class="{ 'lg:col-span-2': company.description && (overviewFacts.length || localizedLanguages.length) }">
                <UiHeading as="h2" size="md">{{ label('about') }}</UiHeading>
                <RichTextContent v-if="company.description" :value="company.description_document ?? company.description" class="max-w-prose wrap-anywhere text-secondary" />
                <p v-else class="max-w-prose whitespace-pre-line wrap-anywhere text-secondary">{{ profile.products_services }}</p>
              </section>
              <section v-if="overviewFacts.length || localizedLanguages.length" class="ui-surface min-w-0 space-y-4 p-4 sm:p-6">
                <UiHeading as="h2" size="md">{{ label('overview') }}</UiHeading>
                <dl class="divide-y divide-subtle text-sm">
                  <div v-for="fact in overviewFacts" :key="fact.key" class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
                    <dt class="text-secondary">{{ language.text(fact.key) }}</dt>
                    <dd class="font-semibold text-strong">{{ fact.value }}</dd>
                  </div>
                  <div v-if="localizedLanguages.length" class="space-y-2 py-2">
                    <dt class="text-secondary">{{ language.text('company.editor.companyLanguages') }}</dt>
                    <dd class="flex flex-wrap gap-x-3 gap-y-1 font-semibold text-strong">
                      <UiFlagLabel v-for="item in localizedLanguages" :key="item.code" :locale="item.code" :label="item.label" />
                    </dd>
                  </div>
                </dl>
              </section>
            </div>
            <div v-if="featuredOpenings.length" class="space-y-3">
              <UiHeading as="h2" size="md">{{ label('jobs') }}</UiHeading>
              <JobList :jobs="featuredOpenings" :columns="2" variant="compact" load-logos-when-visible />
            </div>
            <StateBlock v-else-if="!company.jobs_count" :title="label('empty')" />
          </section>
        </template>
        <template #jobs>
          <section v-if="activeTab === 'jobs'" ref="openingsPanel" class="scroll-mt-24 space-y-4 py-4" aria-labelledby="company-openings"
            tabindex="-1" :aria-busy="loading || undefined">
            <UiHeading id="company-openings" as="h2" size="md">{{ label('jobs') }}</UiHeading>
            <JobListSkeleton v-if="loading" :columns="2" :label="language.text('jobs.search.loading')" />
            <StateBlock v-else-if="error" state="partial" :message="error"
              :action-label="language.text('jobs.search.retry')" @action="retry++" />
            <JobList v-else-if="company.jobs?.length" :jobs="company.jobs" :columns="2" load-logos-when-visible />
            <p v-else class="text-sm text-secondary">{{ label('empty') }}</p>
            <UiPagination :page="pagination.current_page" :last-page="pagination.last_page" :disabled="loading"
              :label="label('pagination')" :previous-label="language.text('jobs.search.previous')" :next-label="language.text('jobs.search.next')"
              :page-label="(page) => label('page') + ' ' + page" size="md" @change="go" />
          </section>
        </template>
        <template #about>
          <section v-if="activeTab === 'about'" class="space-y-5 py-4">
            <UiHeading as="h2" size="md">{{ label('about') }}</UiHeading>
            <RichTextContent v-if="company.description" :value="company.description_document ?? company.description"
              class="max-w-prose wrap-anywhere text-body text-secondary" />
            <div v-if="narrativeFields.length" class="grid gap-4 md:grid-cols-2 sm:gap-5">
              <section v-for="item in narrativeFields" :key="item.field" class="ui-surface min-w-0 space-y-3 p-4 sm:p-5">
                <UiHeading as="h3" size="sm" class="flex items-start gap-2">
                  <UiIcon :name="item.icon" size="navigation" class="shrink-0 text-primary" />
                  {{ label(`field.${item.field}`) }}
                </UiHeading>
                <RichTextContent :value="profile[`${item.field}_document`] ?? profile[item.field]" class="max-w-prose wrap-anywhere text-secondary" />
              </section>
            </div>
            <section v-if="profile.office_photos?.length" class="space-y-3">
              <UiHeading as="h3" size="sm">{{ label('officePhotos') }}</UiHeading>
              <MediaGallery :images="profile.office_photos.map((url) => ({ url }))"
                :title="label('officePhotos')" :synthetic="company.demonstration" />
            </section>
          </section>
        </template>
        <template #contact>
          <CompanyContactPanel v-if="activeTab === 'contact'" :company="company" :website="website" />
        </template>
      </UiTabs>
      <ReportContent target-type="company" :target-id="company.id" />
    </template>
  </div>
</template>
