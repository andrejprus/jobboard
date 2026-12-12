<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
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
import CompanyCatalogPanel from '../components/public/CompanyCatalogPanel.vue';
import CompanyCertificationsPanel from '../components/public/CompanyCertificationsPanel.vue';
import CompanyDocumentsPanel from '../components/public/CompanyDocumentsPanel.vue';
import CompanyLocationsPanel from '../components/public/CompanyLocationsPanel.vue';
import CompanyPublicTree from '../components/public/CompanyPublicTree.vue';
import CompanyWorkPolicies from '../components/public/CompanyWorkPolicies.vue';
import CompanyPublicTeam from '../components/public/CompanyPublicTeam.vue';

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
const hasIntroduction = computed(() => Boolean(company.value?.description || profile.value.products_services));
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
const localizedLanguages = computed(() => {
    const labels = new Intl.DisplayNames([language.current], { type: 'language' });
    const rows = new Map((published.value.working_languages ?? []).map((row) => [row.code, row]));
    for (const code of profile.value.company_languages ?? []) {
        if (rows.has(code)) continue;
        try {
            rows.set(code, { code, label: labels.of(code) ?? code });
        } catch {
            rows.set(code, { code, label: code });
        }
    }
    return [...rows.values()].sort((first, second) => Number(Boolean(second.is_primary)) - Number(Boolean(first.is_primary)));
});
const overviewFacts = computed(() => [
    { key: 'company.editor.field.employee_count', value: profile.value.employee_count == null ? null : formatNumber(profile.value.employee_count, {}, language.current) },
    { key: 'company.editor.field.founded_year', value: profile.value.founded_year },
    { key: 'company.directory.field.company_type', value: profile.value.company_type && language.text('enums.company_type.' + profile.value.company_type + '.label') },
    { key: 'company.directory.field.ownership_type_id', value: profile.value.ownership_type },
].filter(({ value }) => value != null && value !== ''));
const hasOverviewDetails = computed(() => Boolean(overviewFacts.value.length || localizedLanguages.value.length || published.value.work_modes?.length));
const galleryNotes = computed(() => gallery.value.filter((image) => image.caption || image.description));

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
  <div class="grid min-w-0 gap-4 py-5 sm:gap-6 sm:py-8">
    <StateBlock v-if="loading && !company" state="loading" layout="detail" :title="label('loading')" />
    <StateBlock v-else-if="error && !company" :state="errorState" :title="errorState === 'error' ? label('unavailable') : undefined" :message="error"
      :action-label="language.text('jobs.search.retry')" @action="retry++" />
    <template v-else-if="company">
      <CompanyBrandHeader :company="company" :website="website" @open-jobs="openJobs" />
      <UiTabs :items="sections" :model-value="activeTab" :label="label('sections')" @update:model-value="selectTab">
        <template #overview>
          <section v-if="activeTab === 'overview'" class="grid min-w-0 gap-5 py-4">
            <div v-if="hasIntroduction || hasOverviewDetails"
              class="grid min-w-0 items-start gap-4 sm:gap-6" :class="{ 'lg:grid-cols-3': hasIntroduction && hasOverviewDetails }">
              <UiCard variant="surface" v-if="hasIntroduction" class="ui-section-flow p-4 sm:p-6"
                :class="{ 'lg:col-span-2': hasOverviewDetails }">
                <UiHeading as="h2" size="md">{{ label('about') }}</UiHeading>
                <RichTextContent v-if="company.description" :value="company.description_document ?? company.description" class="wrap-anywhere text-secondary" />
                <p v-else class="whitespace-pre-line wrap-anywhere text-secondary">{{ profile.products_services }}</p>
              </UiCard>
              <UiCard variant="surface" v-if="hasOverviewDetails" class="ui-section-flow p-4 sm:p-6">
                <UiHeading as="h2" size="md">{{ label('overview') }}</UiHeading>
                <dl class="divide-y divide-subtle text-sm">
                  <div v-for="fact in overviewFacts" :key="fact.key" class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
                    <dt class="text-secondary"><UiIcon :name="fieldIcon(fact.key)" class="me-1" decorative /> {{ language.text(fact.key) }}</dt>
                    <dd class="font-semibold text-strong">{{ fact.value }}</dd>
                  </div>
                  <UiDescriptionItem v-if="published.work_modes?.length" class="space-y-2 py-2" icon="jobs" :label="label('workEnvironment')" term-class="text-secondary" value-class="font-semibold">
                      {{ published.work_modes.map((mode) => language.text('enums.work_mode.' + mode + '.label')).join(' · ') }}
                  </UiDescriptionItem>
                  <UiDescriptionItem v-if="localizedLanguages.length" class="space-y-2 py-2" icon="languages" :label="language.text('company.editor.companyLanguages')" term-class="text-secondary" value-class="flex flex-wrap gap-x-3 gap-y-1 font-semibold text-strong">
                      <div v-for="item in localizedLanguages" :key="item.code" class="space-y-1">
                        <UiFlagLabel :locale="item.code" :label="item.label" />
                        <p v-if="item.usage_context" class="text-sm text-secondary">
                          {{ language.text('enums.company_language_usage.' + item.usage_context + '.label') }}
                        </p>
                        <p v-if="item.description" class="text-sm text-secondary wrap-anywhere">{{ item.description }}</p>
                      </div>
                  </UiDescriptionItem>
                </dl>
              </UiCard>
            </div>
            <CompanyWorkPolicies :sections="published" />
            <CompanyCertificationsPanel v-if="published.certifications?.length" :certifications="published.certifications" />
            <CompanyCatalogPanel v-if="catalog.business_models?.length" :heading="language.text('company.directory.field.business_model_ids')"
              :entries="catalog.business_models" icon="companies" />
            <section v-if="company.job_directions?.length" class="ui-section-flow" aria-labelledby="job-directions">
              <UiHeading as="h2" id="job-directions" size="md">{{ label('jobDirections') }}</UiHeading>
              <ul class="flex flex-wrap gap-2">
                <li v-for="direction in company.job_directions" :key="direction.id" class="max-w-full">
                  <UiButton icon="jobs" variant="secondary" class="max-w-full whitespace-normal text-start"
                    :to="{ name: 'jobs', query: { company_id: String(company.id), category_id: String(direction.id) } }">
                    <span class="wrap-anywhere">{{ direction.name }} ({{ formatNumber(direction.jobs_count, {}, language.current) }})</span>
                  </UiButton>
                </li>
              </ul>
            </section>
            <div v-if="featuredOpenings.length" class="ui-section-flow">
              <UiHeading as="h2" size="md">{{ label('jobs') }}</UiHeading>
              <JobList :jobs="featuredOpenings" :columns="featuredOpenings.length > 1 ? 2 : undefined" variant="compact" load-logos-when-visible />
            </div>
            <StateBlock v-else-if="!company.jobs_count" :title="label('empty')" />
          </section>
        </template>
        <template #jobs>
          <section v-if="activeTab === 'jobs'" ref="openingsPanel" class="ui-section-flow scroll-mt-24 py-4" aria-labelledby="company-openings"
            tabindex="-1" :aria-busy="loading || undefined">
            <UiHeading id="company-openings" as="h2" size="md">{{ label('jobs') }}</UiHeading>
            <JobListSkeleton v-if="loading" :columns="2" :label="language.text('jobs.search.loading')" />
            <StateBlock v-else-if="error" state="partial" :message="error"
              :action-label="language.text('jobs.search.retry')" @action="retry++" />
            <JobList v-else-if="company.jobs?.length" :jobs="company.jobs" :columns="company.jobs.length > 1 ? 2 : undefined" load-logos-when-visible />
            <p v-else class="text-sm text-secondary">{{ label('empty') }}</p>
            <UiPagination :page="pagination.current_page" :last-page="pagination.last_page" :disabled="loading"
              :label="label('pagination')" :previous-label="language.text('jobs.search.previous')" :next-label="language.text('jobs.search.next')"
              :page-label="(page) => label('page') + ' ' + page" size="md" @change="go" />
          </section>
        </template>
        <template #about>
          <section v-if="activeTab === 'about'" class="grid min-w-0 gap-5 py-4">
            <div class="ui-section-flow">
              <UiHeading as="h2" size="md">{{ label('about') }}</UiHeading>
              <RichTextContent v-if="company.description" :value="company.description_document ?? company.description"
                class="wrap-anywhere text-body text-secondary" />
            </div>
            <div v-if="narrativeFields.length" class="grid gap-4 sm:gap-5 md:grid-cols-2 md:[&>:last-child:nth-child(odd)]:col-span-full">
              <UiCard variant="surface" v-for="item in narrativeFields" :key="item.field" class="ui-section-flow content-start p-4 sm:p-5">
                <UiHeading as="h3" size="sm" class="flex items-start gap-2">
                  <UiIcon :name="item.icon" size="navigation" class="shrink-0 text-primary" />
                  {{ label(`field.${item.field}`) }}
                </UiHeading>
                <RichTextContent :value="profile[`${item.field}_document`] ?? profile[item.field]" class="wrap-anywhere text-secondary" />
              </UiCard>
            </div>
            <section v-if="officeGallery.length" class="ui-section-flow">
              <UiHeading as="h3" size="sm">{{ label('officePhotos') }}</UiHeading>
              <MediaGallery :images="officeGallery"
                :title="label('officePhotos')" :synthetic="company.demonstration" />
            </section>
          </section>
        </template>
        <template #benefits>
          <div v-if="activeTab === 'benefits'" class="grid min-w-0 gap-5 py-4">
            <CompanyCatalogPanel v-if="catalog.benefits?.length" :heading="label('benefits')"
              :description="profile.benefits" :entries="catalog.benefits" icon="favorites" />
            <CompanyCatalogPanel v-if="catalog.workplace_facilities?.length" :heading="language.text('company.directory.field.facility_ids')"
              :entries="catalog.workplace_facilities" icon="companies" />
            <p v-if="profile.career_development_description" class="whitespace-pre-line text-secondary wrap-anywhere">
              {{ profile.career_development_description }}
            </p>
          </div>
        </template>
        <template #locations>
          <CompanyLocationsPanel v-if="activeTab === 'locations'" :locations="published.locations" />
        </template>
        <template #culture>
          <div v-if="activeTab === 'culture'" class="grid min-w-0 gap-6 py-4">
            <CompanyCatalogPanel v-if="catalog.culture_attributes?.length" :heading="label('culture')"
              :entries="catalog.culture_attributes" icon="team" />
            <div v-if="cultureNarratives.length" class="grid gap-4 sm:grid-cols-2 sm:[&>:last-child:nth-child(odd)]:col-span-full">
              <UiCard variant="surface" v-for="field in cultureNarratives" :key="field" class="ui-section-flow content-start p-4 sm:p-5">
                <UiHeading as="h3" size="sm">{{ field === 'culture' ? label('field.culture') : language.text('company.manager.field.' + field) }}</UiHeading>
                <RichTextContent :value="profile[field]" class="wrap-anywhere text-secondary" />
              </UiCard>
            </div>
            <CompanyPublicTeam v-if="published.team?.length" :members="published.team" />
            <CompanyPublicTree v-if="published.departments?.length" :heading="label('departmentStructure')" :items="published.departments" />
            <CompanyPublicTree v-if="published.hiring_stages?.length" :heading="label('recruitment')" :items="published.hiring_stages" icon="interview" />
          </div>
        </template>
        <template #technologies>
          <CompanyCatalogPanel v-if="activeTab === 'technologies'" class="py-4" :heading="label('technologies')"
            :entries="catalog.technologies" icon="skills" />
        </template>
        <template #gallery>
          <section v-if="activeTab === 'gallery'" class="ui-section-flow py-4">
            <UiHeading as="h2" size="md">{{ label('gallery') }}</UiHeading>
            <MediaGallery :images="gallery" :title="label('gallery')" :synthetic="company.demonstration" />
            <ul v-if="galleryNotes.length" class="grid gap-3 sm:grid-cols-2 sm:[&>:last-child:nth-child(odd)]:col-span-full">
              <UiCard variant="surface" as="li" v-for="image in galleryNotes" :key="image.url" class="ui-section-flow content-start p-4">
                <UiHeading v-if="image.title" as="h3" size="sm">{{ image.title }}</UiHeading>
                <p class="whitespace-pre-line text-secondary wrap-anywhere">{{ image.caption || image.description }}</p>
              </UiCard>
            </ul>
          </section>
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
  </div>
</template>
