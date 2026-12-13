@props(['partners', 'labels', 'linkTo'])

<x-section :title="$labels['jobs.partners.heading']">
    <div class="flex flex-wrap gap-2">
        @foreach (['LV', 'SE'] as $country)
            <x-action icon="map-pin" data-variant="secondary" :href="$linkTo(route('web.public.jobs', ['country_code' => $country], false))">{{ $labels['jobs.partners.'.strtolower($country)] }}</x-action>
        @endforeach
    </div>
    @foreach ($partners as $item)
        <article class="uzt-vacancy">
            <h3 lang="{{ $item['country'] === 'LV' ? 'lv' : 'sv' }}">{{ $item['title'] }}</h3>
            <p>{{ implode(' · ', array_filter([$item['employer'], $item['location'], $item['category']])) }}</p>
            @if ($item['pay_min'] !== null || $item['pay_max'] !== null)
                <p>{{ implode(' – ', array_unique(array_filter([$item['pay_min'], $item['pay_max']], 'is_numeric'))) }} EUR</p>
            @endif
            <p>{{ $labels['jobs.uzt.until'] }} <time datetime="{{ $item['expires_on'] }}">{{ $item['expires_on'] }}</time></p>
            <x-action icon="external-link" :href="$item['url']">{{ $labels['jobs.partners.open'] }}</x-action>
            <x-content-link purpose="reference" :href="$item['source_url']">{{ $item['country'] === 'LV' ? 'NVA' : 'Arbetsförmedlingen · JobStream' }}</x-content-link>
            <x-content-link purpose="reference" href="https://creativecommons.org/publicdomain/zero/1.0/">CC0</x-content-link>
        </article>
    @endforeach
</x-section>
