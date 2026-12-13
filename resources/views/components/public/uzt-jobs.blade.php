@props(['entries', 'labels'])

<x-section :title="$labels['jobs.uzt.heading']">
    @foreach ($entries as $entry)
        <article class="ui-section-flow wrap-anywhere">
            <h3 lang="lt">{{ $entry['title'] }}</h3>
            <p lang="lt">{{ $entry['employer'] }} · {{ $entry['municipality'] }}</p>
            <p>{{ $labels['jobs.uzt.'.($entry['pay_basis'] ?? 'unknown')] }} {{ $entry['pay'] }} {{ $entry['currency'] }}</p>
            <p lang="lt">{{ $entry['summary'] }}</p>
            <p>{{ $labels['jobs.uzt.until'] }} <time datetime="{{ $entry['expires_on'] }}">{{ $entry['expires_on'] }}</time></p>
            <x-action icon="external-link" :href="$entry['url']">{{ $labels['jobs.uzt.apply'] }}</x-action>
            <p class="text-sm">
                <x-content-link purpose="reference" :href="$entry['source_url']">{{ $labels['jobs.uzt.source'] }}</x-content-link>
                <x-content-link purpose="reference" :href="$entry['license_url']">{{ $labels['jobs.uzt.license'] }}</x-content-link>
                {{ $labels['jobs.uzt.edited'] }}
            </p>
        </article>
    @endforeach
</x-section>
