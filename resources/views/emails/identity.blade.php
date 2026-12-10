<x-mail::message>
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
{{ $mailTranslator->get('notifications.account.sign_off') }}<br>
{{ config('app.name') }}

<x-slot:subcopy>
{{ $mailTranslator->get('notifications.account.link_help', ['action' => $actionText]) }}
<span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
