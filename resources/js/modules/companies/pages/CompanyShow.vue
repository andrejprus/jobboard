<script setup>
import { useBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { loadPublicCompany } from '@/modules/companies/api';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import { readFailure } from '@/api/errors';
import { safeWebUrl } from '@/components/forms/safeWebUrl';
import JobList from '@/components/jobs/JobList.vue';
import JobListSkeleton from '@/components/jobs/JobListSkeleton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/components/feedback/ReportContent.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';
import CompanyBrandHeader from '../components/CompanyBrandHeader.vue';
import CompanyContactPanel from '../components/CompanyContactPanel.vue';
import CompanyCatalogPanel from '../components/public/CompanyCatalogPanel.vue';
import CompanyDocumentsPanel from '../components/public/CompanyDocumentsPanel.vue';
import CompanyLocationsPanel from '../components/public/CompanyLocationsPanel.vue';
import CompanyPublicTree from '../components/public/CompanyPublicTree.vue';
import CompanyPublicTeam from '../components/public/CompanyPublicTeam.vue';
import CompanyOverviewPanel from '../components/CompanyOverviewPanel.vue';
import CompanyAboutPanel from '../components/CompanyAboutPanel.vue';
import CompanyGalleryPanel from '../components/CompanyGalleryPanel.vue';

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
useBreadcrumbs(items => ({
    items: [...items.slice(0, -1), {
        label: company.value?.name ?? (error.value ? label('unavailable') : label('loading')),
        icon: error.value && !company.value ? 'error' : 'companies',
    }],
}));
const openingsPanel = useTemplateRef('openingsPanel');
const profile = computed(() => company.value?.profile ?? {});
const published = computed(() => company.value?.sections ?? {});
const catalog = computed(() => published.value.catalog ?? {});
const cultureNarratives = computed(() => ['vision', 'values', 'culture', 'team_description', 'management_style_description',
    'employee_development_description', 'work_life_balance_description', 'inclusion_description', 'communication_description']
    .filter((name) => profile.value[name]));
const hasCulture = computed(() => Boolean(cultureNarratives.value.length || catalog.value.culture_attributes?.length
    || published.value.departments?.length || published.value.hiring_stages?.length || published.value.team?.length));
const gallery = computed(() => {
    const images = (profile.value.gallery ?? []).map((image) => ({
        ...image,
        alt: image.alt_text || image.title || undefined,
    }));
    const listed = new Set(images.map(({ url }) => url));
    return [...images, ...(profile.value.office_photos ?? []).filter((url) => !listed.has(url)).map((url) => ({ url }))];
});
const officeGallery = computed(() => gallery.value.filter(({ type }) => !type || type === 'office'));
const hasDedicatedGallery = computed(() => gallery.value.length > 0
    && (published.value.locations?.length || gallery.value.some(({ type }) => type && type !== 'office')));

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

const hasAbout = computed(() => Boolean(company.value?.description || narrativeFields.value.length || officeGallery.value.length));
const website = computed(() => safeWebUrl(company.value?.website) ? company.value.website : null);
const hasContact = computed(() => Boolean(website.value || profile.value.public_address || profile.value.public_email
    || profile.value.public_phone || profile.value.careers_url || profile.value.linkedin_url || profile.value.facebook_url
    || profile.value.social_links?.length || published.value.contacts?.length || published.value.social_links?.length || profile.value.office_hours || profile.value.arrival_instructions
    || profile.value.accessibility_info || (profile.value.office_latitude != null && profile.value.office_longitude != null)));
const sections = computed(() => [
    { id: 'overview', icon: 'companies' },
    ...(company.value?.jobs_count > 0 ? [{ id: 'jobs', icon: 'jobs' }] : []),
    ...(hasAbout.value ? [{ id: 'about', icon: 'info' }] : []),
    ...(catalog.value.benefits?.length || catalog.value.workplace_facilities?.length ? [{ id: 'benefits', icon: 'favorites' }] : []),
    ...(published.value.locations?.length ? [{ id: 'locations', icon: 'location' }] : []),
    ...(hasCulture.value ? [{ id: 'culture', icon: 'team' }] : []),
    ...(catalog.value.technologies?.length ? [{ id: 'technologies', icon: 'skills' }] : []),
    ...(hasDedicatedGallery.value ? [{ id: 'gallery', icon: 'photo' }] : []),
    ...(published.value.documents?.length ? [{ id: 'documents', icon: 'documents' }] : []),
    ...(hasContact.value || route.query.tab === 'contact' ? [{ id: 'contact', icon: 'phone' }] : []),
].map((item) => ({ ...item, label: label(item.id) })));
const activeTab = computed(() => {
    const requested = route.query.tab ?? (route.query.page ? 'jobs' : 'overview');
    return sections.value.some(({ id }) => id === requested) ? requested : 'overview';
});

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
  <UiRegion class="grid min-w-0 gap-4 pb-5 sm:gap-6 sm:pb-8">
    <StateBlock v-if="loading && !company" state="loading" layout="detail" :title="label('loading')" />
    <StateBlock v-else-if="error && !company" :state="errorState" :title="errorState === 'error' ? label('unavailable') : undefined" :message="error"
      :action-label="language.text('jobs.search.retry')" @action="retry++" />
    <template v-else-if="company">
      <CompanyBrandHeader :company="company" :website="website" @open-jobs="openJobs" />
      <UiTabs :items="sections" :model-value="activeTab" :label="label('sections')" @update:model-value="selectTab">
        <template #overview>
          <CompanyOverviewPanel v-if="activeTab === 'overview'" :company="company" />
        </template>
        <template #jobs>
          <UiRegion as="section" layout="flow" v-if="activeTab === 'jobs'" ref="openingsPanel" class="scroll-mt-24 py-4" aria-labelledby="company-openings"
            tabindex="-1" :aria-busy="loading || undefined">
            <UiHeading id="company-openings" as="h2" size="md">{{ label('jobs') }}</UiHeading>
            <JobListSkeleton v-if="loading" :columns="2" :label="language.text('jobs.search.loading')" />
            <StateBlock v-else-if="error" state="partial" :message="error"
              :action-label="language.text('jobs.search.retry')" @action="retry++" />
            <JobList v-else-if="company.jobs?.length" :jobs="company.jobs" :columns="company.jobs.length > 1 ? 2 : undefined" load-logos-when-visible />
            <UiText inherit v-else class="text-sm text-secondary">{{ label('empty') }}</UiText>
            <UiPagination :page="pagination.current_page" :last-page="pagination.last_page" :disabled="loading"
              :label="label('pagination')" :previous-label="language.text('jobs.search.previous')" :next-label="language.text('jobs.search.next')"
              :page-label="(page) => label('page') + ' ' + page" size="md" @change="go" />
          </UiRegion>
        </template>
        <template #about>
          <CompanyAboutPanel v-if="activeTab === 'about'" :company="company" :narrative-fields="narrativeFields" :office-gallery="officeGallery" />
        </template>
        <template #benefits>
          <UiRegion v-if="activeTab === 'benefits'" class="grid min-w-0 gap-5 py-4">
            <CompanyCatalogPanel v-if="catalog.benefits?.length" :heading="label('benefits')"
              :description="profile.benefits" :entries="catalog.benefits" icon="favorites" />
            <CompanyCatalogPanel v-if="catalog.workplace_facilities?.length" :heading="language.text('company.directory.field.facility_ids')"
              :entries="catalog.workplace_facilities" icon="companies" />
            <UiText inherit v-if="profile.career_development_description" class="whitespace-pre-line text-secondary wrap-anywhere">
              {{ profile.career_development_description }}
            </UiText>
          </UiRegion>
        </template>
        <template #locations>
          <CompanyLocationsPanel v-if="activeTab === 'locations'" :locations="published.locations" />
        </template>
        <template #culture>
          <UiRegion v-if="activeTab === 'culture'" class="grid min-w-0 gap-6 py-4">
            <CompanyCatalogPanel v-if="catalog.culture_attributes?.length" :heading="label('culture')"
              :entries="catalog.culture_attributes" icon="team" />
            <UiRegion layout="columns" v-if="cultureNarratives.length" class="sm:[&>:last-child:nth-child(odd)]:col-span-full">
              <UiCard variant="surface" v-for="field in cultureNarratives" :key="field" class="ui-section-flow content-start p-4 sm:p-5">
                <UiHeading as="h3" size="sm">{{ field === 'culture' ? label('field.culture') : language.text('company.manager.field.' + field) }}</UiHeading>
                <RichTextContent :value="profile[field]" class="wrap-anywhere text-secondary" />
              </UiCard>
            </UiRegion>
            <CompanyPublicTeam v-if="published.team?.length" :members="published.team" />
            <CompanyPublicTree v-if="published.departments?.length" :heading="label('departmentStructure')" :items="published.departments" />
            <CompanyPublicTree v-if="published.hiring_stages?.length" :heading="label('recruitment')" :items="published.hiring_stages" icon="interview" />
          </UiRegion>
        </template>
        <template #technologies>
          <CompanyCatalogPanel v-if="activeTab === 'technologies'" class="py-4" :heading="label('technologies')"
            :entries="catalog.technologies" icon="skills" />
        </template>
        <template #gallery>
          <CompanyGalleryPanel v-if="activeTab === 'gallery'" :gallery="gallery" />
        </template>
        <template #documents>
          <CompanyDocumentsPanel v-if="activeTab === 'documents'" :documents="published.documents" />
        </template>
        <template #contact>
          <CompanyContactPanel v-if="activeTab === 'contact'" :company="company" :website="website" />
        </template>
      </UiTabs>
      <ReportContent target-type="company" :target-id="company.id" />
    </template>
  </UiRegion>
</template>
