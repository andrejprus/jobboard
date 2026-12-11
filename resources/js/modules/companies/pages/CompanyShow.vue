<script setup>
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { loadPublicCompany } from '@/modules/companies/api';
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import { readFailure } from '@/api/errors';
import { safePhoneUri } from '@/components/forms/phoneValue';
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
const aboutFields = computed(() => ['mission', 'history', 'culture', 'hiring_process'].filter((key) => profile.value[key]));
const benefitFields = computed(() => ['work_conditions', 'benefits', 'development'].filter((key) => profile.value[key]));
const hasAbout = computed(() => Boolean(company.value?.description || aboutFields.value.length || benefitFields.value.length || profile.value.office_photos?.length));
const website = computed(() => /^https?:\/\//i.test(company.value?.website) ? company.value.website : null);
const contacts = computed(() => [
    { labelKey: 'website', url: website.value, external: true },
    { labelKey: 'linkedin', url: profile.value.linkedin_url, external: true },
    { labelKey: 'facebook', url: profile.value.facebook_url, external: true },
    { labelKey: 'email', url: profile.value.public_email && `mailto:${profile.value.public_email}`, text: profile.value.public_email },
    { labelKey: 'phone', url: safePhoneUri(profile.value.public_phone), text: profile.value.public_phone },
].filter(({ url }) => url));
const socialLinks = computed(() => [...new Set(profile.value.social_links ?? [])]
    .filter((url) => typeof url === 'string' && /^https?:\/\//i.test(url) && URL.canParse(url))
    .map((url) => ({ url, text: new URL(url).hostname })));
const hasContact = computed(() => Boolean(profile.value.public_address || contacts.value.length || socialLinks.value.length));
const sections = computed(() => [
    'overview', ...(company.value?.jobs_count > 0 ? ['jobs'] : []),
    ...(hasAbout.value ? ['about'] : []), ...(hasContact.value ? ['contact'] : []),
].map((id) => ({ id, label: label(id) })));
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
        <template #overview>
          <section v-if="activeTab === 'overview'" class="space-y-5 py-4">
            <div v-if="overviewFacts.length || localizedLanguages.length" class="space-y-3">
              <UiHeading as="h2" size="md">{{ label('overview') }}</UiHeading>
              <dl class="grid gap-4 border-b border-subtle pb-4 text-sm sm:grid-cols-3">
                <div v-for="fact in overviewFacts" :key="fact.key" class="min-w-0 wrap-anywhere">
                  <dt class="text-secondary">{{ language.text(fact.key) }}</dt>
                  <dd class="font-semibold text-strong">{{ fact.value }}</dd>
                </div>
                <div v-if="localizedLanguages.length">
                  <dt class="text-secondary">{{ language.text('company.editor.companyLanguages') }}</dt>
                  <dd class="flex flex-wrap gap-x-3 gap-y-1 font-semibold text-strong">
                    <UiFlagLabel v-for="item in localizedLanguages" :key="item.code" :locale="item.code" :label="item.label" />
                  </dd>
                </div>
              </dl>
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
            <RichTextContent v-if="company.description" :value="company.description_document ?? company.description" class="max-w-prose wrap-anywhere text-secondary" />
            <div v-for="key in aboutFields" :key="key" class="max-w-prose space-y-2 border-t border-subtle pt-4">
              <UiHeading as="h3" size="sm">{{ label(`field.${key}`) }}</UiHeading>
              <RichTextContent :value="profile[`${key}_document`] ?? profile[key]" class="wrap-anywhere text-secondary" />
            </div>
            <div v-if="profile.office_photos?.length">
              <UiHeading as="h3" size="sm" class="mb-2">{{ label('officePhotos') }}</UiHeading>
              <MediaGallery :images="profile.office_photos.map((url) => ({ url }))"
                :title="label('officePhotos')" :synthetic="company.demonstration" />
            </div>
            <div v-for="key in benefitFields" :key="key" class="max-w-prose space-y-2 border-t border-subtle pt-4">
              <UiHeading as="h3" size="sm">{{ label(`field.${key}`) }}</UiHeading>
              <RichTextContent :value="profile[`${key}_document`] ?? profile[key]" class="wrap-anywhere text-secondary" />
            </div>
          </section>
        </template>
        <template #contact>
          <section v-if="activeTab === 'contact'" class="space-y-3 py-4">
            <UiHeading as="h2" size="md">{{ label('contact') }}</UiHeading>
            <address v-if="profile.public_address" class="wrap-anywhere text-secondary not-italic">
              {{ [profile.public_address, profile.postal_code].filter(Boolean).join(', ') }}
            </address>
            <ul v-if="contacts.length || socialLinks.length" class="flex flex-wrap gap-x-5 gap-y-1">
              <li v-for="item in contacts" :key="item.labelKey" class="min-w-0">
                <a :href="item.url" :target="item.external ? '_blank' : undefined" :rel="item.external ? 'noopener noreferrer' : undefined"
                  class="wrap-anywhere inline-block min-h-11 py-2 text-info underline" :aria-label="item.text ? label(item.labelKey) + ': ' + item.text : undefined">
                  {{ item.text ?? label(item.labelKey) }}
                </a>
              </li>
              <li v-for="item in socialLinks" :key="item.url" class="min-w-0">
                <a :href="item.url" target="_blank" rel="noopener noreferrer" class="wrap-anywhere inline-block min-h-11 py-2 text-info underline">{{ item.text }}</a>
              </li>
            </ul>
          </section>
        </template>
      </UiTabs>
      <ReportContent target-type="company" :target-id="company.id" />
    </template>
  </div>
</template>
