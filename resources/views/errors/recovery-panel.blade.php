<div class="recovery-panel">
    <span class="recovery-code">{{ $status }}</span>
    <h1 class="recovery-title">{{ $title }}</h1>
    <p class="recovery-message">{{ $message }}</p>
    <div class="recovery-actions">
        @if ($retry)
            <button class="recovery-action recovery-primary" type="button" data-pwa-retry hidden>{{ __('runtime.startup.retry', locale: $locale) }}</button>
        @endif
        <a class="recovery-action {{ $retry ? '' : 'recovery-primary' }}" href="{{ $signIn ? '/login' : '/jobs' }}">
            {{ __($signIn ? 'runtime.error_page.sign_in' : 'runtime.error_page.jobs', locale: $locale) }}
        </a>
        <a class="recovery-action" href="/help">{{ __('runtime.error_page.help', locale: $locale) }}</a>
    </div>
</div>
