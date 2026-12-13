<x-mail-message
    :sign-off="$mailTranslator->get('notifications.account.sign_off')"
    :copyright="$mailTranslator->get('runtime.mail.copyright', ['year' => now()->year, 'application' => config('app.name')])"
>
# {{ $mailTranslator->get('notifications.account.greeting') }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

@foreach ($outroLines as $line)
{{ $line }}

@endforeach

<x-slot:subcopy>
{{ $mailTranslator->get('notifications.account.link_help', ['action' => $actionText]) }}
<x-mail.action-link :url="$actionUrl" :label="$displayableActionUrl" />
</x-slot:subcopy>
</x-mail-message>
