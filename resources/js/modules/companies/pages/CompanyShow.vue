<script setup>
import { loadPublicCompany } from '@/modules/companies/api';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { errorMessage } from '@/localization/apiErrors';
import JobList from '@/modules/jobs/components/JobList.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import ReportContent from '@/modules/reports/components/ReportContent.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatNumber } from '@/localization/format';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { useLanguageStore } from '@/stores/language';

const route = useRoute();
const router = useRouter();
const language = useLanguageStore();
const label = (key) => language.text(`company.public.${key}`);
const company = ref(null);
const pagination = ref({});
const error = ref('');
const loading = ref(true);
const retry = ref(0);
const profile = computed(() => company.value?.profile ?? {});
const aboutFields = computed(() => ['mission', 'history', 'culture', 'hiring_process'].filter((key) => profile.value[key]));
const benefitFields = computed(() => ['work_conditions', 'benefits', 'development'].filter((key) => profile.value[key]));
const hasAbout = computed(() => Boolean(company.value?.description || aboutFields.value.length || profile.value.office_photos?.length));
const website = computed(() => /^https?:\/\//i.test(company.value?.website) ? company.value.website : null);
const contacts = computed(() => [
    { label: 'website', url: website.value, external: true },
    { label: 'linkedin', url: profile.value.linkedin_url, external: true },
    { label: 'facebook', url: profile.value.facebook_url, external: true },
    { label: 'email', url: profile.value.public_email && `mailto:${profile.value.public_email}`, text: profile.value.public_email },
    { label: 'phone', url: profile.value.public_phone && `tel:${profile.value.public_phone.replace(/[^+\d]/g, '')}`, text: profile.value.public_phone },
].filter(({ url }) => url));
const socialLinks = computed(() => (profile.value.social_links ?? []).filter((url) => /^https?:\/\//i.test(url))
    .map((url) => ({ url, text: new URL(url).hostname })));
const hasContact = computed(() => Boolean(profile.value.public_address || contacts.value.length || socialLinks.value.length));
const sections = computed(() => [
    'overview', ...(pagination.value.total || loading.value || error.value ? ['jobs'] : []),
    ...(hasAbout.value ? ['about'] : []), ...(benefitFields.value.length ? ['field.benefits'] : []), ...(hasContact.value ? ['contact'] : []),
]);
const sectionId = (key) => `company-${key === 'field.benefits' ? 'benefits' : key}`;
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
    if (slug !== previousSlug) {
        company.value = null;
        pagination.value = {};
    }
    loading.value = true;
    try {
        const { data } = await loadPublicCompany(encodeURIComponent(slug), {
            params: { page }, signal: request.signal,
        });
        if (request.signal.aborted) return;
        company.value = data.data;
        pagination.value = data.meta?.jobs ?? {};
    } catch (failure) {
        if (!request.signal.aborted) error.value = errorMessage(failure, label('loadError'));
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
}, { immediate: true });

function go(page) {
    router.push({ query: { ...route.query, page: page === 1 ? undefined : String(page) } });
}
</script>

<template>
  <div class="mx-auto max-w-5xl space-y-6 px-4 py-8">
    <StateBlock v-if="loading && !company" state="loading" :title="label('loading')" />
    <StateBlock v-else-if="error && !company" state="error" :title="label('unavailable')" :message="error"
      :action-label="language.text('jobs.search.retry')" @action="retry++" />
    <template v-else-if="company">
      <header :id="sectionId('overview')" class="ui-surface scroll-mt-24 overflow-hidden">
        <img v-if="profile.cover_url" :src="profile.cover_url" alt="" class="h-48 w-full object-cover">
        <div class="space-y-3 p-6">
          <img v-if="company.logo" :src="company.logo" alt="" class="size-16 rounded-lg border border-subtle object-contain">
          <UiIcon v-else name="companies" size="primary" class="text-secondary" />
          <h1 class="wrap-anywhere text-page-title font-bold text-strong">{{ company.name }}</h1>
          <p v-if="company.verified" class="text-sm font-medium text-success">
            <UiIcon name="verification" /> {{ label('verified') }}
          </p>
          <p v-if="profile.short_description" class="wrap-anywhere text-secondary">{{ profile.short_description }}</p>
          <p v-if="profile.industry || profile.size" class="wrap-anywhere text-sm text-secondary">{{ [profile.industry, profile.size].filter(Boolean).join(' · ') }}</p>
          <dl v-if="profile.employee_count != null || profile.founded_year || localizedLanguages.length" class="grid gap-3 text-sm sm:grid-cols-3">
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
          </dl>
        </div>
      </header>
      <nav :aria-label="label('sections')" class="flex flex-wrap gap-2">
        <a v-for="key in sections" :key="key" :href="`#${sectionId(key)}`"
          class="inline-flex min-h-11 items-center rounded-md border border-subtle bg-surface px-3 text-sm font-medium text-info hover:underline">{{ label(key) }}</a>
      </nav>
      <section v-if="sections.includes('jobs')" :id="sectionId('jobs')" class="scroll-mt-24 space-y-3" :aria-busy="loading || undefined">
        <h2 class="text-section-heading font-semibold text-strong">{{ label('jobs') }}</h2>
        <StateBlock v-if="loading" state="loading" :title="language.text('jobs.search.loading')" />
        <StateBlock v-else-if="error" state="error" :title="label('loadError')" :message="error"
          :action-label="language.text('jobs.search.retry')" @action="retry++" />
        <JobList v-else-if="company.jobs?.length" :jobs="company.jobs" :columns="2" />
        <p v-else class="text-sm text-secondary">{{ label('empty') }}</p>
        <UiPagination :page="pagination.current_page" :last-page="pagination.last_page" :disabled="loading"
          :label="label('pagination')" :previous-label="language.text('jobs.search.previous')" :next-label="language.text('jobs.search.next')"
          :page-label="(page) => label('page') + ' ' + page" size="md" @change="go" />
      </section>
      <section v-if="hasAbout" :id="sectionId('about')" class="ui-surface scroll-mt-24 space-y-4 p-5">
        <h2 class="text-section-heading font-semibold text-strong">{{ label('about') }}</h2>
        <RichTextContent v-if="company.description" :value="company.description_document ?? company.description" class="wrap-anywhere text-secondary" />
        <div v-for="key in aboutFields" :key="key">
          <h3 class="font-semibold text-strong">{{ label(`field.${key}`) }}</h3>
          <RichTextContent :value="profile[`${key}_document`] ?? profile[key]" class="wrap-anywhere text-secondary" />
        </div>
        <div v-if="profile.office_photos?.length">
          <h3 class="mb-2 font-semibold text-strong">{{ label('officePhotos') }}</h3>
          <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="(photo, index) in profile.office_photos" :key="photo">
              <img :src="photo" :alt="label('officePhotos') + ' ' + (index + 1)" loading="lazy"
                class="aspect-video w-full rounded-lg border border-subtle object-cover">
            </li>
          </ul>
        </div>
      </section>
      <section v-if="benefitFields.length" :id="sectionId('field.benefits')" class="ui-surface scroll-mt-24 space-y-4 p-5">
        <h2 class="text-section-heading font-semibold text-strong">{{ label('field.benefits') }}</h2>
        <div v-for="key in benefitFields" :key="key">
          <h3 v-if="key !== 'benefits'" class="font-semibold text-strong">{{ label(`field.${key}`) }}</h3>
          <RichTextContent :value="profile[`${key}_document`] ?? profile[key]" class="wrap-anywhere text-secondary" />
        </div>
      </section>
      <section v-if="hasContact" :id="sectionId('contact')" class="ui-surface scroll-mt-24 space-y-3 p-5">
        <h2 class="text-section-heading font-semibold text-strong">{{ label('contact') }}</h2>
        <address v-if="profile.public_address" class="wrap-anywhere text-secondary not-italic">
          {{ [profile.public_address, profile.postal_code].filter(Boolean).join(', ') }}
        </address>
        <ul v-if="contacts.length || socialLinks.length" class="flex flex-wrap gap-x-5 gap-y-1">
          <li v-for="item in contacts" :key="item.label" class="min-w-0">
            <a :href="item.url" :target="item.external ? '_blank' : undefined" :rel="item.external ? 'noopener noreferrer' : undefined"
              class="wrap-anywhere inline-block min-h-11 py-2 text-info underline" :aria-label="item.text ? label(item.label) + ': ' + item.text : undefined">
              {{ item.text ?? label(item.label) }}
            </a>
          </li>
          <li v-for="item in socialLinks" :key="item.url" class="min-w-0">
            <a :href="item.url" target="_blank" rel="noopener noreferrer" class="wrap-anywhere inline-block min-h-11 py-2 text-info underline">{{ item.text }}</a>
          </li>
        </ul>
      </section>
      <ReportContent target-type="company" :target-id="company.id" />
    </template>
  </div>
</template>
