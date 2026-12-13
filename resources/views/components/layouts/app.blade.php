@props(['locale', 'guest', 'recovery' => null, 'androidRelease' => null, 'directoryBootstrap' => null])

<!doctype html>
<html data-theme="light" lang="{{ str_replace('_', '-', $locale) }}" dir="{{ \App\Services\Localization\ManagedLanguage::direction($locale) }}">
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
    {{ $head }}
    @isset($recovery)
        <link rel="stylesheet" href="/pwa/medeo.css">
        <link rel="stylesheet" href="/pwa/offline.css" />
    @endisset
    <link id="platform-theme-stylesheet" rel="stylesheet" href="{{ route('web.theme.stylesheet', absolute: false) }}" />
  </head>
  <body>
    <div id="app" @if ($guest) data-public-guest @endif @if (($recovery['status'] ?? null) === 403) data-forbidden-page @endif>
        @isset($recovery)
            <main id="http-error" data-status="{{ $recovery['status'] }}" class="recovery-shell">
                <x-recovery.error :details="$recovery" />
            </main>
        @endisset
        {{ $slot }}
    </div>
    @isset($directoryBootstrap)
        <script type="application/json" id="public-directory" data-path="{{ request()->getPathInfo() }}" data-locale="{{ app()->getLocale() }}">@json($directoryBootstrap)</script>
    @endisset
  </body>
</html>
