<!doctype html>
<html lang="{{ $locale }}" dir="{{ \App\Services\Localization\ManagedLanguage::direction($locale) }}">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex" />
    <title>{{ $status }} · {{ $message }}</title>
  </head>
  <body>
    <main>
      <h1>{{ $status }}</h1>
      <p>{{ $message }}</p>
      <a href="/">{{ __('runtime.error_page.home', locale: $locale) }}</a>
    </main>
  </body>
</html>
