{{ $body }}
@foreach ($sections as $section)
    <p><strong>{{ $section['label'] }}</strong></p>
    <ul>
        @foreach ($section['items'] as $item)
            <li>{{ $item }}</li>
        @endforeach
    </ul>
@endforeach
@if ($remote && $locations !== [])
    <p>{{ __('seo.jobs.remote_countries') }}: {{ implode(', ', $locations) }}</p>
@endif
