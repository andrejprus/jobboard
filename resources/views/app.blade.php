@php($pageLocale = $recovery['locale'] ?? app()->getLocale())
<x-layouts.app
    :locale="$pageLocale"
    :guest="isset($publicEntry) && auth()->guest()"
    :recovery="$recovery ?? null"
    :android-release="$androidRelease ?? null"
    :directory-bootstrap="$directoryBootstrap ?? null"
>
    <x-slot:head>
        <x-app.metadata
            :title="$pageTitle ?? config('app.name')"
            :description="$pageDescription ?? null"
            :canonical-url="$canonicalUrl ?? null"
            :seo-metadata="$seoMetadata ?? null"
            :job-posting="$jobPosting ?? null"
            :alternate-locales="$alternateLocales ?? []"
            :robots="$robotsDirective ?? (!empty($noIndex) ? 'noindex, follow' : null)"
        />
        <x-app.client-config
            :email-verification-complete="$emailVerificationComplete ?? false"
            :public-languages="$publicLanguages ?? null"
            :hosted-preview-accounts="$hostedPreviewAccounts ?? null"
        />
        @vite([
            'resources/scss/app.scss',
            ...empty($staticPublicPage) ? ['resources/js/app.js'] : [],
            ...isset($publicEntry) ? ['resources/js/components/layouts/PublicLayout.vue', $publicEntry] : [],
        ])
    </x-slot:head>

    @isset($portalLabels)
        <x-portal.header
            :labels="$portalLabels" :lang="$portalLang" :locale="$pageLocale"
            :languages="$publicLanguages['languages'] ?? []" :filters="$publicContent['pagination_query'] ?? []"
        />
    @endisset
    @isset($portalPage)
        <x-portal.page :page="$portalPage" :labels="$portalLabels" :lang="$portalLang" :history="$historyLabels" />
    @endisset
    @isset($workspacePage)
        <x-portal.workspace :page="$workspacePage" />
    @endisset
    @isset($publicContent)
        <x-public.page
            :content="$publicContent" :labels="$portalLabels ?? []" :lang="$portalLang ?? []"
            :android-release="$androidRelease ?? null"
        />
    @endisset
    @isset($portalLabels)
        <x-portal.footer :labels="$portalLabels" :lang="$portalLang" :history-title="$historyLabels['title']" />
    @endisset
    <x-app.startup :loading="!isset($publicContent) && !isset($portalPage) && !isset($workspacePage) && !isset($recovery)" />
</x-layouts.app>
