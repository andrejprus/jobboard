<!doctype html>
<html data-theme="light" lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Services\Localization\ManagedLanguage::direction(app()->getLocale()) }}">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/png" sizes="64x64" href="/favicon.png" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $pageTitle ?? config('app.name') }}</title>
    @if (!empty($pageDescription))
    <meta name="description" content="{{ $pageDescription }}" />
    @endif
    @if (!empty($canonicalUrl))
    <link rel="canonical" href="{{ $canonicalUrl }}" />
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
    @vite(['resources/css/app.css', 'resources/scss/app.scss', 'resources/js/app.js'])
  </head>
  <body>
    <div id="app"></div>
  </body>
</html>
