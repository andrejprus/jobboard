<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Services\Localization\ManagedLanguage::direction(app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __($snapshot ? 'pwa.snapshot_title' : 'pwa.offline_title') . ' · ' . config('app.name') }}</title>
    <link rel="stylesheet" href="/pwa/medeo.css">
    <link rel="stylesheet" href="/pwa/offline.css">
    <script defer src="/pwa/offline.js"></script>
</head>
<body class="recovery-document">
    <main class="recovery-shell">
      <x-content-link purpose="brand" class="recovery-brand" :href="route('web.public.home', absolute: false)">{{ config('app.name') }}</x-content-link>
      <div class="recovery-panel">
        <h1 class="recovery-title">{{ __($snapshot ? 'pwa.snapshot_title' : 'pwa.offline_title') }}</h1>
        @if ($snapshot)
            <p>{{ __('pwa.snapshot_hint') }} <time datetime="{{ $generatedAt->toIso8601String() }}" data-pwa-snapshot-time>{{ $generatedAt->locale(app()->getLocale())->isoFormat('LLL') }}</time></p>
            @if ($jobs)
                <ul>
                    @foreach ($jobs as $job)
                        <li>
                            <x-content-link purpose="record" :href="route('web.jobs.show', ['slug' => $job['slug']], absolute: false)">{{ $job['title'] }}</x-content-link>
                            @if ($job['company'] || $job['location'])
                                <p>{{ implode(' · ', array_filter([$job['company'], $job['location']])) }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p>{{ __('pwa.snapshot_empty') }}</p>
            @endif
        @else
            <p class="recovery-message">{{ __('pwa.offline_hint') }}</p>
        @endif
        <div class="recovery-actions">
            <x-action variant="recovery" icon="refresh" class="recovery-primary" data-pwa-retry hidden>{{ __('pwa.retry') }}</x-action>
            <x-action variant="recovery" icon="briefcase" :href="route($snapshot ? 'web.public.jobs' : 'web.pwa.jobs', absolute: false)">{{ __($snapshot ? 'pwa.open_jobs' : 'pwa.open_snapshot') }}</x-action>
        </div>
      </div>
    </main>
</body>
</html>
