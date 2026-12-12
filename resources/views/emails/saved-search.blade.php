<x-mail::message>
# {{ $labels['subject'] }}

{{ $labels['body'] }}

<x-mail::button :url="$matches">
{{ $labels['action'] }}
</x-mail::button>

[{{ $labels['settings'] }}]({{ $preferences }})
</x-mail::message>
