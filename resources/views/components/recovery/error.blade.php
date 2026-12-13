@props(['details'])

<div class="recovery-panel">
    <span class="recovery-code">{{ $details['status'] }}</span>
    <h1 class="recovery-title">{{ $details['title'] }}</h1>
    <p class="recovery-message">{{ $details['message'] }}</p>
    <div class="recovery-actions">
        @if ($details['retry'])
            <x-action variant="recovery" icon="refresh" class="recovery-primary" data-pwa-retry hidden>{{ __('runtime.startup.retry', locale: $details['locale']) }}</x-action>
        @endif
        <x-action variant="recovery" :icon="$details['signIn'] ? 'login' : 'briefcase'" :class="$details['retry'] ? '' : 'recovery-primary'" :href="$details['signIn'] ? route('web.workspace', ['cabinet' => 'login'], absolute: false) : route('web.public.jobs', absolute: false)">
            {{ __($details['signIn'] ? 'runtime.error_page.sign_in' : 'runtime.error_page.jobs', locale: $details['locale']) }}
        </x-action>
        <x-action variant="recovery" icon="help-circle" :href="route('web.info', ['info' => 'help'], absolute: false)">{{ __('runtime.error_page.help', locale: $details['locale']) }}</x-action>
    </div>
</div>
