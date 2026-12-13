@props(['copyright', 'signOff'])

<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{ $slot }}

{{ $signOff }}<br>
{{ config('app.name') }}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{{ $subcopy }}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer>
{{ $copyright }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
