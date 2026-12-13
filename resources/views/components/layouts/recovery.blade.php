@props(['locale', 'robots', 'title', 'retry', 'status' => null])

<!doctype html>
<html lang="{{ $locale }}" dir="{{ \App\Services\Localization\ManagedLanguage::direction($locale) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="{{ $robots }}">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="/pwa/medeo.css">
    <link rel="stylesheet" href="/pwa/offline.css">
    @if ($retry)
        <script defer src="/pwa/offline.js"></script>
    @endif
</head>
<body class="recovery-document">
    <main @isset($status)id="http-error" data-status="{{ $status }}" @endisset class="recovery-shell">
        <x-content-link purpose="brand" class="recovery-brand" :href="route('web.public.home', absolute: false)">{{ config('app.name') }}</x-content-link>
        {{ $slot }}
    </main>
</body>
</html>
