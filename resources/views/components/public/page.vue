<script setup>
defineProps(['content', 'lang', 'labels', 'androidRelease']);
</script>

<template>
  <LayoutsPage :breadcrumbs="content.breadcrumbs" id="public-page-content" :data-job-search="routeIs('web.public.jobs') ? 'true' : null" class="ui-container space-y-6 py-8" data-size="page" data-padded="true">
    <PublicHeader :content="content" :lang="lang" :android-release="androidRelease" />
    <PublicHomeQuickLinks v-if="content.home" :home="content.home" :labels="labels" :lang="lang" />
    <PublicBody :content="content" />
    <PublicEurope v-if="content.europe" :groups="content.europe" :labels="labels" :lang="lang" />

    <div v-if="content.about" class="ui-wrap gap-3">
      <PortalRegistrationActions
        v-if="guest()"
        :lang="lang"
        :candidate="content.about['home.candidateAction']"
        :employer="content.about['home.employerAction']"
      />
      <UiAction icon="lock" data-variant="secondary" :href="route('web.public.policy', { policy: 'privacy', ...lang })">
        {{ content.about['navigation.public.privacy'] }}
      </UiAction>
      <UiAction icon="mail" data-variant="secondary" :href="route('web.public.contact', lang)">
        {{ content.about['navigation.public.contact'] }}
      </UiAction>
    </div>

    <PublicJobDates v-if="content.postedAt || content.validThrough" :posted-at="content.postedAt" :valid-through="content.validThrough" />
    <UiAction v-if="content.apply" icon="send" :href="content.apply.url" :rel="content.apply.external ? 'noopener noreferrer' : null">
      {{ t(content.apply.external ? 'seo.jobs.apply_external' : 'seo.jobs.apply') }}
    </UiAction>
    <UiAction v-if="content.searchPath" icon="search" :href="query(content.searchPath, lang)">{{ t('seo.pages.jobs_title') }}</UiAction>
    <PublicLandingInsights v-if="content.landingInsights" :insights="content.landingInsights" :lang="lang" />
    <PublicRelatedLinks
      v-if="count(content.relatedJobs ?? []) || count(content.links ?? [])"
      :jobs="content.relatedJobs ?? []"
      :links="content.links ?? []"
      :lang="lang"
    />
    <PublicLocationIndex
      v-if="count(content.letters ?? [])"
      :letters="content.letters"
      :flag="content.directoryFlag"
      :labels="labels"
      :lang="lang"
    />
    <PublicJobs v-if="count(content.jobs ?? [])" :jobs="content.jobs" :lang="lang" />
    <PublicPartnerJobs v-if="count(content.partners ?? [])" :partners="content.partners" :labels="labels" />
    <PublicUztJobs v-if="count(content.uzt ?? [])" :entries="content.uzt" :labels="labels" />
    <PublicHomeDirectories v-if="content.home" :home="content.home" :labels="labels" :lang="lang" />
    <PublicLocationCategories
      v-if="count(content.locationCategories ?? [])"
      :nodes="content.locationCategories" :search-path="content.searchPath" :labels="labels" :lang="lang"
    />
    <PublicDirectory
      :labels="labels"
      :companies="content.companies ?? []"
      :categories="content.categories ?? []"
      :professions="content.popularProfessions ?? []"
      :nodes="count(content.letters ?? []) ? [] : (content.nodes ?? [])"
      :lang="lang"
    />
    <PublicHomeGuides v-if="content.home" :labels="labels" :lang="lang" />
    <PublicPagination
      v-if="(finalPage(content.pagination) ?? content.lastPage ?? 1) > 1"
      :path="content.path"
      :current-page="pageNumber(content.pagination) ?? content.page ?? 1"
      :last-page="finalPage(content.pagination) ?? content.lastPage"
      :params="{ ...lang, ...(content.pagination_query ?? {}) }"
    />
    <PublicNavigation :lang="lang" />
  </LayoutsPage>
</template>
