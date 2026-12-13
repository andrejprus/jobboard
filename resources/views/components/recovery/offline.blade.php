@props(['title', 'snapshot', 'generatedAt', 'jobs'])

<div class="recovery-panel">
    <h1 class="recovery-title">{{ $title }}</h1>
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
