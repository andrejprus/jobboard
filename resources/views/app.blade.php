@php($pageLocale = $httpError['locale'] ?? app()->getLocale())
<!doctype html>
<html data-theme="light" lang="{{ str_replace('_', '-', $pageLocale) }}" dir="{{ \App\Services\Localization\ManagedLanguage::direction($pageLocale) }}">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/png" sizes="64x64" href="/favicon.png" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content" />
    <title>{{ $pageTitle ?? config('app.name') }}</title>
    @if (!empty($pageDescription))
    <meta name="description" content="{{ $pageDescription }}" />
    @endif
    @if (!empty($canonicalUrl))
    <link rel="canonical" href="{{ $canonicalUrl }}" />
    @endif
    @if (!empty($jobPosting))
    <script type="application/ld+json">@json($jobPosting)</script>
    @endif
    @foreach (($alternateLocales ?? []) as $locale => $url)
    <link rel="alternate" hreflang="{{ $locale }}" href="{{ $url }}" />
    @endforeach
    @if (!empty($noIndex))
    <meta name="robots" content="noindex, follow" />
    @endif
    @if (!empty($emailVerificationComplete))
    <meta name="email-verification" content="complete" />
    @endif
    @isset($publicLanguages)
    <script id="public-languages" type="application/json">@json($publicLanguages)</script>
    @endisset
    @vite(['resources/css/app.css', 'resources/scss/app.scss', 'resources/js/app.js',
        ...isset($publicEntry) ? ['resources/js/components/layouts/PublicLayout.vue', $publicEntry] : []])
  </head>
  <body>
    <div id="app" @if (isset($publicEntry) && auth()->guest()) data-public-guest @endif>
      @isset($httpError)
      <main id="http-error" data-status="{{ $httpError['status'] }}" class="ui-container py-12" data-size="page" data-padded="true">
        <h1 class="text-page-title">{{ $httpError['status'] }}</h1>
        <p>{{ $httpError['message'] }}</p>
        <a href="/">{{ __('runtime.error_page.home', locale: $pageLocale) }}</a>
      </main>
      @else
      <main class="ui-container py-8" data-size="page" data-padded="true">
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
        <div id="app-startup-error" role="alert" hidden>
          <p class="text-strong">{{ __('runtime.startup.failed') }}</p>
          <a class="ui-button mt-3" href="">{{ __('runtime.startup.retry') }}</a>
        </div>
      </main>
      @endisset
    </div>
  </body>
</html>
