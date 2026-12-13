<script setup>
defineProps(['initialPublication', 'publicSettings', 'pageTitle', 'pageDescription', 'canonicalUrl', 'seoMetadata', 'knownImageSize', 'jobPosting', 'alternateLocales', 'robotsDirective', 'noIndex', 'recovery', 'publicEntry', 'publicLanguages', 'emailVerificationComplete', 'hostedPreviewAccounts', 'staticPublicPage', 'directoryBootstrap', 'androidRelease', 'portalLabels', 'portalHeader', 'portalLang', 'publicContent', 'registrationRoles', 'registrationReturn', 'portalPage', 'historyLabels', 'workspacePage']);
</script>

<template>
  <html data-theme="light" :data-ui-density="publicSettings?.ui_density" :data-ui-motion="publicSettings?.ui_motion"
    :data-ui-card-radius="publicSettings?.ui_card_radius" :lang="languageTag(recovery?.locale ?? appLocale())" :dir="direction(recovery?.locale ?? appLocale())">
    <head>
      <meta charset="UTF-8" />
      <meta name="color-scheme" content="only light" />
      <link rel="icon" type="image/png" sizes="64x64" href="/favicon.png" />
      <link rel="manifest" :href="route('web.pwa.manifest')" />
      <link rel="apple-touch-icon" sizes="180x180" href="/pwa/apple-touch-icon.png" />
      <meta name="pwa-connection-url" :content="route('web.pwa.offline')" />
      <meta v-if="androidRelease" name="android-release" :content="androidRelease.url" :data-version="androidRelease.version" :data-bytes="androidRelease.bytes" :data-sha256="androidRelease.sha256" />
      <meta name="theme-color" content="#2563eb" />
      <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content" />
      <AppMetadata :title="pageTitle ?? appName()" :description="pageDescription" :canonical-url="canonicalUrl"
        :seo-metadata="seoMetadata" :known-image-size="knownImageSize" :job-posting="jobPosting" :alternate-locales="alternateLocales"
        :robots="robotsDirective ?? (noIndex ? 'noindex, follow' : null)" />
      <AppClientConfig :settings="publicSettings" :publication="initialPublication" :email-verification-complete="emailVerificationComplete"
        :public-languages="publicLanguages" :hosted-preview-accounts="hostedPreviewAccounts" />
      {{ assets(['resources/scss/app.scss', ...(staticPublicPage ? [] : ['resources/js/app.js']),
        ...(publicEntry ? ['resources/js/components/layouts/PublicLayout.vue', publicEntry] : [])]) }}
      <template v-if="recovery">
        <link rel="stylesheet" href="/pwa/medeo.css">
        <link rel="stylesheet" href="/pwa/offline.css">
      </template>
      <link id="platform-theme-stylesheet" rel="stylesheet" :href="route('web.theme.stylesheet')" />
    </head>
    <body>
      <div id="app" :data-public-guest="publicEntry && guest()" :data-forbidden-page="recovery?.status === 403">
        <main v-if="recovery" id="http-error" :data-status="recovery.status" class="recovery-shell">
          <RecoveryError :details="recovery" />
        </main>
        <PortalHeader v-if="portalLabels" :navigation="portalHeader" :labels="portalLabels" :lang="portalLang" :locale="appLocale()"
          :languages="publicLanguages?.languages ?? []" :filters="publicContent?.pagination_query ?? {}" />
        <PortalRegistrationOverview v-if="registrationRoles" :roles="registrationRoles" :labels="portalLabels"
          :lang="portalLang" :target="{...portalLang, ...registrationReturn}" />
        <PortalSupport v-else-if="portalPage?.path === 'help' || portalPage?.path === 'report-content'" :page="portalPage" :lang="portalLang" :labels="portalLabels" />
        <PortalPage v-else-if="portalPage" :page="portalPage" :labels="portalLabels" :lang="portalLang" :history="historyLabels" />
        <PortalWorkspace v-if="workspacePage" :page="workspacePage" />
        <PublicPolicy v-if="publicContent?.policy" :content="publicContent" :lang="portalLang ?? {}" />
        <PortalSupport v-else-if="publicContent?.contact" :page="publicContent" :labels="publicContent.contact" :lang="portalLang" />
        <PublicPage v-else-if="publicContent" :content="publicContent" :labels="portalLabels ?? {}"
            :lang="portalLang ?? {}" :android-release="androidRelease" />
        <PortalFooter v-if="portalLabels" :labels="portalLabels" :lang="portalLang" :history-title="historyLabels.title" />
        <AppStartup :loading="!publicContent && !portalPage && !workspacePage && !recovery" />
      </div>
      <component is="script" v-if="directoryBootstrap != null" type="application/json" id="public-directory"
        :data-path="requestPath()" :data-locale="appLocale()">{{ json(directoryBootstrap) }}</component>
    </body>
  </html>
</template>
