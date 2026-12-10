<script setup>
import { loadPublicCompany } from '@/modules/companies/api';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import { readFailure } from '@/api/errors';
import JobList from '@/components/jobs/JobList.vue';
import JobListSkeleton from '@/components/jobs/JobListSkeleton.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/components/feedback/ReportContent.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { responsiveMedia } from '@/components/data-display/imageVariants';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import { formatNumber } from '@/localization/format';
import { PublicEnumGroup } from '@/generated/enums';
import { enumLabel } from '@/components/forms/enumOptions';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';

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
const profile = computed(() => company.value?.profile ?? {});
const location = computed(() => [...new Set([profile.value.location?.city, profile.value.location?.region, profile.value.location?.country].filter(Boolean))].join(', '));
const size = computed(() => {
    const stored = profile.value.company_size;
    return stored
        ? enumLabel(PublicEnumGroup.CompanySize, stored, language.text)
        : profile.value.size;
});
const aboutFields = computed(() => ['mission', 'history', 'culture', 'hiring_process'].filter((key) => profile.value[key]));
const benefitFields = computed(() => ['work_conditions', 'benefits', 'development'].filter((key) => profile.value[key]));
const hasAbout = computed(() => Boolean(company.value?.description || aboutFields.value.length || benefitFields.value.length || profile.value.office_photos?.length));
const website = computed(() => /^https?:\/\//i.test(company.value?.website) ? company.value.website : null);
const contacts = computed(() => [
    { labelKey: 'website', url: website.value, external: true },
    { labelKey: 'linkedin', url: profile.value.linkedin_url, external: true },
    { labelKey: 'facebook', url: profile.value.facebook_url, external: true },
    { labelKey: 'email', url: profile.value.public_email && `mailto:${profile.value.public_email}`, text: profile.value.public_email },
    { labelKey: 'phone', url: profile.value.public_phone && `tel:${profile.value.public_phone.replace(/[^+\d]/g, '')}`, text: profile.value.public_phone },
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
            return labels.of(code) ?? code;
        } catch {
            return code;
        }
    });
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

function go(page) {
    router.push({ query: { ...route.query, tab: page === 1 ? 'jobs' : undefined, page: page === 1 ? undefined : String(page) } });
}
</script>

<template>
  <div class="space-y-6 py-8">
    <StateBlock v-if="loading && !company" state="loading" layout="detail" :title="label('loading')" />
    <StateBlock v-else-if="error && !company" :state="errorState" :title="errorState === 'error' ? label('unavailable') : undefined" :message="error"
      :action-label="language.text('jobs.search.retry')" @action="retry++" />
    <template v-else-if="company">
      <header class="ui-surface overflow-hidden">
        <img v-if="profile.cover_url" v-bind="responsiveMedia(profile.cover_url, [480, 768, 1024, 1440])"
          sizes="(min-width: 90rem) 80rem, 100vw" width="1024" height="576" decoding="async"
          alt="" class="aspect-video max-h-64 w-full object-cover">
        <div class="space-y-5 p-5 sm:p-6">
          <div class="flex flex-wrap items-start gap-4">
            <UiAvatar :src="company.logo ?? ''" :name="company.name" size="lg" decorative />
            <div class="min-w-0 flex-1 space-y-2">
              <UiHeading as="h1" size="lg" class="wrap-anywhere">{{ company.name }}</UiHeading>
              <UiStatusBadge v-if="company.verified" status="verified" :label="label('verified')" icon="verification" />
              <p v-if="location" class="flex items-start gap-2 text-sm text-secondary wrap-anywhere"><UiIcon name="location" />{{ location }}</p>
            </div>
          </div>
        </div>
      </header>
      <UiTabs :items="sections" :model-value="activeTab" :label="label('sections')" @update:model-value="selectTab">
        <template #overview>
          <section class="space-y-4 py-4">
            <UiHeading as="h2" size="md">{{ label('overview') }}</UiHeading>
            <p v-if="profile.short_description" class="max-w-prose wrap-anywhere text-secondary">{{ profile.short_description }}</p>
            <dl class="grid gap-4 text-sm sm:grid-cols-3">
              <div v-if="profile.industry" class="wrap-anywhere">
                <dt class="text-secondary">{{ language.text('company.editor.field.industry') }}</dt>
                <dd class="font-semibold text-strong">{{ profile.industry }}</dd>
              </div>
              <div v-if="size" class="wrap-anywhere">
                <dt class="text-secondary">{{ language.text('company.editor.field.size') }}</dt>
                <dd class="font-semibold text-strong">{{ size }}</dd>
              </div>
              <div v-if="profile.employee_count != null">
                <dt class="text-secondary">{{ language.text('company.editor.field.employee_count') }}</dt>
                <dd class="font-semibold text-strong">{{ formatNumber(profile.employee_count) }}</dd>
              </div>
              <div v-if="profile.founded_year">
                <dt class="text-secondary">{{ language.text('company.editor.field.founded_year') }}</dt>
                <dd class="font-semibold text-strong">{{ profile.founded_year }}</dd>
              </div>
              <div v-if="localizedLanguages.length" class="wrap-anywhere">
                <dt class="text-secondary">{{ language.text('company.editor.companyLanguages') }}</dt>
                <dd class="font-semibold text-strong">{{ localizedLanguages.join(' · ') }}</dd>
              </div>
              <div>
                <dt class="text-secondary">{{ label('jobs') }}</dt>
                <dd class="font-semibold text-strong">{{ formatNumber(company.jobs_count, {}, language.current) }}</dd>
              </div>
            </dl>
          </section>
        </template>
        <template #jobs>
          <section class="space-y-4 py-4" :aria-busy="loading || undefined">
            <UiHeading as="h2" size="md">{{ label('jobs') }}</UiHeading>
            <JobListSkeleton v-if="loading" :columns="2" :label="language.text('jobs.search.loading')" />
            <StateBlock v-else-if="error" state="partial" :message="error"
              :action-label="language.text('jobs.search.retry')" @action="retry++" />
            <JobList v-else-if="company.jobs?.length" :jobs="company.jobs" :columns="2" />
            <p v-else class="text-sm text-secondary">{{ label('empty') }}</p>
            <UiPagination :page="pagination.current_page" :last-page="pagination.last_page" :disabled="loading"
              :label="label('pagination')" :previous-label="language.text('jobs.search.previous')" :next-label="language.text('jobs.search.next')"
              :page-label="(page) => label('page') + ' ' + page" size="md" @change="go" />
          </section>
        </template>
        <template #about>
          <section class="space-y-5 py-4">
            <UiHeading as="h2" size="md">{{ label('about') }}</UiHeading>
            <RichTextContent v-if="company.description" :value="company.description_document ?? company.description" class="wrap-anywhere text-secondary" />
            <div v-for="key in aboutFields" :key="key">
              <h3 class="font-semibold text-strong">{{ label(`field.${key}`) }}</h3>
              <RichTextContent :value="profile[`${key}_document`] ?? profile[key]" class="wrap-anywhere text-secondary" />
            </div>
            <div v-if="profile.office_photos?.length">
              <h3 class="mb-2 font-semibold text-strong">{{ label('officePhotos') }}</h3>
              <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="(photo, index) in profile.office_photos" :key="photo">
                  <img v-bind="responsiveMedia(photo, [480, 768])" sizes="(min-width: 64rem) 28vw, (min-width: 40rem) 45vw, 100vw"
                    width="480" height="270" :alt="label('officePhotos') + ' ' + (index + 1)" loading="lazy" decoding="async"
                    class="aspect-video w-full rounded-lg border border-subtle object-cover">
                </li>
              </ul>
            </div>
            <div v-for="key in benefitFields" :key="key">
              <h3 class="font-semibold text-strong">{{ label(`field.${key}`) }}</h3>
              <RichTextContent :value="profile[`${key}_document`] ?? profile[key]" class="wrap-anywhere text-secondary" />
            </div>
          </section>
        </template>
        <template #contact>
          <section class="space-y-3 py-4">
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
