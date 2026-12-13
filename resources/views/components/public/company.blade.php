@props(['employer'])

@foreach ($employer['details'] as $detail)
    <x-section :title="$detail['label']">
        <p class="whitespace-pre-line wrap-anywhere">{{ $detail['value'] }}</p>
    </x-section>
@endforeach
@if (!empty($employer['offices']))
    <x-section :title="$employer['offices_title']">
        <ul @class(['grid gap-3', 'sm:grid-cols-2' => count($employer['offices']) > 1])>
            @foreach ($employer['offices'] as $office)
                <li class="ui-section-flow wrap-anywhere">
                    <strong>{{ $office['name'] }}</strong>
                    @if ($office['address'])<address class="not-italic">{{ $office['address'] }}</address>@endif
                    @if ($office['description'])<p>{{ $office['description'] }}</p>@endif
                    @if ($office['opening_hours'])<p>{{ $office['opening_hours'] }}</p>@endif
                    @if ($office['map'])
                        <x-action icon="map-pin" data-variant="secondary" class="justify-self-start" :href="$office['map']">{{ $employer['map_label'] }}</x-action>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-section>
@endif
@foreach ($employer['catalog'] ?? [] as $group)
    <x-section :title="$group['heading']">
        <ul class="flex flex-wrap gap-3">
            @foreach ($group['items'] as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    </x-section>
@endforeach
@if (!empty($employer['documents']))
    <x-section :title="$employer['documents_title']">
        <ul class="space-y-2">
            @foreach ($employer['documents'] as $document)
                <li><x-action icon="download" data-variant="secondary" :href="$document['url']">{{ $document['title'] }}</x-action></li>
            @endforeach
        </ul>
    </x-section>
@endif
@if ($employer['address'] || $employer['links'])
    <x-section :title="$employer['title']">
        @if ($employer['address'])
            <address class="not-italic">{{ $employer['address'] }}</address>
        @endif
        <ul class="flex flex-wrap gap-2">
            @foreach ($employer['links'] as $href => $label)
                <li>
                    @if (str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:'))
                        <x-content-link purpose="text" class="wrap-anywhere" :href="$href">{{ $label }}</x-content-link>
                    @else
                        <x-action icon="external-link" data-variant="secondary" :href="$href">{{ $label }}</x-action>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-section>
@endif
