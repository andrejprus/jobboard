@props(['letters', 'flag', 'labels', 'linkTo'])

<h2 class="text-section-heading">{{ $labels['geography.cities'] }}</h2>
<nav id="location-letters" class="location-letters" aria-label="{{ $labels['geography.alphabet'] }}">
    @foreach ($letters as $letter => $items)
        <x-content-link purpose="reference" href="#location-{{ $letter }}">{{ $letter }}</x-content-link>
    @endforeach
</nav>
@foreach ($letters as $letter => $items)
    <section class="location-group">
        <h3 id="location-{{ $letter }}" tabindex="-1" class="location-letter">{{ $letter }} <span>{{ count($items) }}</span></h3>
        <ul class="location-index grid sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($items as $node)
                <li>
                    <x-content-link purpose="record" :href="$linkTo($node['url'])" class="discovery-branch">
                        @if ($flag)
                            <img src="{{ $flag }}" alt="" width="20" height="15" class="ui-country-flag">
                        @endif
                        <span>{{ $node['name'] }}</span>
                        @if ($node['jobs_count'])<span class="location-jobs">{{ str_replace('{count}', (string) $node['jobs_count'], $labels['jobs.search.total']) }}</span>@endif
                    </x-content-link>
                    @if (filled($node['description']))<p>{{ \App\Support\PublicPage::plain($node['description']) }}</p>@endif
                </li>
            @endforeach
        </ul>
    </section>
@endforeach
