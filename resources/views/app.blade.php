<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/vite.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $pageTitle ?? config('app.name') }}</title>
    @if (!empty($pageDescription))
    <meta name="description" content="{{ $pageDescription }}" />
    @endif
    @if (!empty($canonicalUrl))
    <link rel="canonical" href="{{ $canonicalUrl }}" />
    @endif
    @if (!empty($noIndex))
    <meta name="robots" content="noindex, follow" />
    @endif
    @vite(['resources/css/tailwind.css', 'resources/scss/app.scss', 'resources/js/app.js'])
  </head>
  <body>
    <div id="app"></div>
  </body>
</html>
