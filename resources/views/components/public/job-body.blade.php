@if ($summary !== '')
    @include('components.public.paragraph', ['text' => $summary])
@endif
@if ($formatted !== null)
    {{ $formatted }}
@elseif ($body !== '')
    <p class="whitespace-pre-line">{{ $body }}</p>
@endif
