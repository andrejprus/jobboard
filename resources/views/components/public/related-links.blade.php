@props(['jobs', 'links', 'linkTo'])

@if (!empty($jobs))
    <x-section :title="__('seo.jobs.related')">
        <ul class="space-y-2">
            @foreach ($jobs as $listing)
                <li>
                    <x-content-link purpose="record" :href="$linkTo($listing['url'])">{{ $listing['title'] }}</x-content-link>
                    @if (!empty($listing['company']))<span> · {{ $listing['company'] }}</span>@endif
                </li>
            @endforeach
        </ul>
    </x-section>
@endif
@if (!empty($links))
    <ul class="space-y-2">
        @foreach ($links as $link)
            <li>
                @if (parse_url($link['path'], PHP_URL_PATH) === route('web.public.contact', absolute: false))
                    <x-action icon="mail" data-variant="secondary" :href="$linkTo($link['path'])">{{ $link['title'] }}</x-action>
                @else
                    <x-content-link purpose="record" :href="$linkTo($link['path'])">{{ $link['title'] }}</x-content-link>
                @endif
            </li>
        @endforeach
    </ul>
@endif
