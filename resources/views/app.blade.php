@php($pageLocale = $recovery['locale'] ?? app()->getLocale())
<!doctype html>
<html data-theme="light" lang="{{ str_replace('_', '-', $pageLocale) }}" dir="{{ \App\Services\Localization\ManagedLanguage::direction($pageLocale) }}">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/png" sizes="64x64" href="/favicon.png" />
    <link rel="manifest" href="{{ route('web.pwa.manifest', absolute: false) }}" />
    <link rel="apple-touch-icon" sizes="180x180" href="/pwa/apple-touch-icon.png" />
    <meta name="pwa-connection-url" content="{{ route('web.pwa.offline', absolute: false) }}" />
    @if (!empty($androidRelease))
    <meta name="android-release" content="{{ $androidRelease['url'] }}" data-version="{{ $androidRelease['version'] }}" data-bytes="{{ $androidRelease['bytes'] }}" data-sha256="{{ $androidRelease['sha256'] }}">
    @endif
    <meta name="theme-color" content="#2563eb" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content" />
    {{-- Client navigation tracks the page-specific metadata between the title and site identity. --}}
    <title>{{ $pageTitle ?? config('app.name') }}</title>
    @if (!empty($pageDescription))
    <meta name="description" content="{{ $pageDescription }}" />
    @endif
    @if (!empty($canonicalUrl))
    <link rel="canonical" href="{{ $canonicalUrl }}" />
    <meta property="og:type" content="{{ $seoMetadata->socialType }}" />
    <meta property="og:title" content="{{ $seoMetadata->socialTitle }}" />
    <meta property="og:description" content="{{ $seoMetadata->socialDescription }}" />
    <meta property="og:url" content="{{ $canonicalUrl }}" />
    <meta property="og:site_name" content="{{ config('app.name') }}" />
    <meta property="og:locale" content="{{ $seoMetadata->socialLocale }}" />
    <meta property="og:image" content="{{ $seoMetadata->socialImage }}" />
    @if ($seoMetadata->socialCard || str_ends_with($seoMetadata->socialImage, \App\Services\Seo\SeoService::SHARE_IMAGE))
    <meta property="og:image:width" content="1200" />
    <meta property="og:image:height" content="630" />
    @endif
    @if ($seoMetadata->socialCard)
    <meta property="og:image:alt" content="{{ $seoMetadata->socialCard->alt }}" />
    @endif
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="{{ $seoMetadata->twitterTitle }}" />
    <meta name="twitter:description" content="{{ $seoMetadata->twitterDescription }}" />
    <meta name="twitter:image" content="{{ $seoMetadata->twitterImage }}" />
    @if ($seoMetadata->socialCard && $seoMetadata->twitterImage === $seoMetadata->socialImage)
    <meta name="twitter:image:alt" content="{{ $seoMetadata->socialCard->alt }}" />
    @endif
    @endif
    @if (!empty($jobPosting) && $seoMetadata->structuredDataEnabled)
    <script type="application/ld+json">@json($jobPosting)</script>
    @endif
    @if (!empty($seoMetadata->schema))
    <script type="application/ld+json">@json($seoMetadata->schema)</script>
    @endif
    @foreach (($alternateLocales ?? []) as $locale => $url)
    <link rel="alternate" hreflang="{{ $locale }}" href="{{ $url }}" />
    @endforeach
    @if (!empty($robotsDirective) || !empty($noIndex))
    <meta name="robots" content="{{ $robotsDirective ?? 'noindex, follow' }}" />
    @endif
    <meta id="site-identity" name="application-name" content="{{ config('app.name') }}" />
    @if (!empty($emailVerificationComplete))
    <meta name="email-verification" content="complete" />
    @endif
    @isset($publicLanguages)
    <script id="public-languages" type="application/json">@json($publicLanguages)</script>
    @endisset
    @if (app()->environment(['local', 'testing']))
    <script id="development-sign-in" type="application/json">@json(config('identity.development_sign_in'))</script>
    @elseif (!empty($hostedPreviewAccounts))
    <script id="preview-sign-in" type="application/json">@json($hostedPreviewAccounts)</script>
    @endif
    @vite(['resources/scss/app.scss',
        ...empty($staticPublicPage) ? ['resources/js/app.js'] : [],
        ...isset($publicEntry) ? ['resources/js/components/layouts/PublicLayout.vue', $publicEntry] : []])
    @isset($recovery)
    <link rel="stylesheet" href="/pwa/medeo.css">
    <link rel="stylesheet" href="/pwa/offline.css" />
    @endisset
    <link id="platform-theme-stylesheet" rel="stylesheet" href="{{ route('web.theme.stylesheet', absolute: false) }}" />
  </head>
  <body>
    <div id="app" @if (isset($publicEntry) && auth()->guest()) data-public-guest @endif @if (($recovery['status'] ?? null) === 403) data-forbidden-page @endif>
      @if (isset($recovery))
      <main id="http-error" data-status="{{ $recovery['status'] }}" class="recovery-shell">
        @include('errors.recovery-panel', $recovery)
      </main>
      @endif
      @isset($portalLabels)
      <header class="ui-container flex flex-wrap items-center gap-3 py-4" data-size="page" data-padded="true">
        <x-action icon="home" :href="route('web.public.home', $portalLang, false)">{{ config('app.name') }}</x-action>
        <x-action icon="briefcase" data-variant="secondary" :href="route('web.public.jobs', $portalLang, false)">{{ $portalLabels['navigation.public.jobs'] }}</x-action>
        @guest
            <x-action icon="login" data-variant="secondary" :href="route('web.workspace', ['cabinet' => 'login', ...$portalLang], false)">{{ $portalLabels['navigation.login'] }}</x-action>
        @endguest
        @if (count($publicLanguages['languages'] ?? []) > 1 && request()->routeIs('web.discovery.*', 'web.public.*', 'web.jobs.*', 'web.info'))
        <noscript>
          <details>
            <summary class="ui-button" data-variant="secondary">
              <x-lucide-icon name="languages" />{{ $portalLabels['navigation.language.label'] }} · {{ strtoupper($pageLocale) }}
            </summary>
            <div class="mt-2 flex flex-wrap gap-2">
              @foreach ($publicLanguages['languages'] as $option)
                <x-action icon="languages" :lang="$option['code']" data-variant="secondary"
                    :href="url()->query(route(request()->route()->getName(), request()->route()->parameters(), false), [...($publicContent['pagination_query'] ?? []), ...request()->only('page'), 'lang' => $option['code']])">{{ $option['native_name'] ?? $option['name'] }}</x-action>
              @endforeach
            </div>
          </details>
        </noscript>
        @endif
      </header>
      @endisset
      @isset($portalPage)
      @include('seo.portal')
      @endisset
      @isset($workspacePage)
      @include('seo.workspace')
      @endisset
      @isset($publicContent)
      @include('seo.public-content', ['content' => $publicContent])
      @endisset
      @isset($portalLabels)
      <footer class="ui-container flex flex-wrap gap-2 py-4 text-sm" data-size="page" data-padded="true">
        <x-action icon="help-circle" data-variant="secondary" :href="route('web.info', ['info' => 'help', ...$portalLang], false)">{{ $portalLabels['navigation.footer.helpCenter'] }}</x-action>
        <x-action icon="download" data-variant="secondary" :href="route('web.public.mobile-app', $portalLang, false)">{{ $portalLabels['navigation.footer.mobile'] }}</x-action>
        <x-action icon="history" lang="lt" data-variant="secondary" :href="route('web.info', ['info' => 'changelog', ...$portalLang], false)">{{ $historyLabels['title'] }}</x-action>
      </footer>
      @endisset
      <div class="ui-container" data-size="page" data-padded="true">
        @unless(isset($publicContent) || isset($portalPage) || isset($workspacePage) || isset($recovery))
        <div id="app-startup-loading" class="space-y-4" data-test="startup-skeleton">
          <p class="text-sm text-secondary" role="status">{{ __('runtime.startup.loading') }}</p>
          <div class="space-y-4" aria-hidden="true">
            <span class="ui-skeleton" data-shape="heading" data-width="45%"></span>
            <div class="grid gap-4 sm:grid-cols-2">
              <div class="ui-surface space-y-3 p-5"><span class="ui-skeleton" data-width="70%"></span><span class="ui-skeleton" data-width="45%"></span></div>
              <div class="ui-surface space-y-3 p-5"><span class="ui-skeleton" data-width="70%"></span><span class="ui-skeleton" data-width="45%"></span></div>
            </div>
          </div>
        </div>
        @endunless
        <div id="app-startup-error" role="alert" hidden>
          <p class="text-strong">{{ __('runtime.startup.failed') }}</p>
          <x-action class="mt-3" href="" icon="refresh">{{ __('runtime.startup.retry') }}</x-action>
        </div>
      </div>
    </div>
    @isset($directoryBootstrap)
    <script type="application/json" id="public-directory" data-path="{{ request()->getPathInfo() }}" data-locale="{{ app()->getLocale() }}">@json($directoryBootstrap)</script>
    @endisset
  </body>
</html>
