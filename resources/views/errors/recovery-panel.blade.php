<div class="recovery-panel">
    <span class="recovery-code">{{ $status }}</span>
    <h1 class="recovery-title">{{ $title }}</h1>
    <p class="recovery-message">{{ $message }}</p>
    <div class="recovery-actions">
        @if ($retry)
            <x-action variant="recovery" icon="refresh" class="recovery-primary" data-pwa-retry hidden>{{ __('runtime.startup.retry', locale: $locale) }}</x-action>
        @endif
        <x-action variant="recovery" :icon="$signIn ? 'login' : 'briefcase'" :class="$retry ? '' : 'recovery-primary'" :href="$signIn ? route('web.workspace', ['cabinet' => 'login'], absolute: false) : route('web.public.jobs', absolute: false)">
            {{ __($signIn ? 'runtime.error_page.sign_in' : 'runtime.error_page.jobs', locale: $locale) }}
        </x-action>
        <x-action variant="recovery" icon="help-circle" :href="route('web.info', ['info' => 'help'], absolute: false)">{{ __('runtime.error_page.help', locale: $locale) }}</x-action>
    </div>
</div>
