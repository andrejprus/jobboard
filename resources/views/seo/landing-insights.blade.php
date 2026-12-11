<p>{{ trans_choice('seo.landings.active_count', $insights->activeCount) }}</p>
@foreach ([
    'companies' => __('seo.landings.related_companies'),
    'categories' => __('seo.landings.related_categories'),
    'professions' => __('seo.landings.related_professions'),
    'locations' => __('seo.landings.related_locations'),
] as $group => $heading)
    @php($links = $insights->related[$group] ?? [])
    @if ($links !== [])
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ $heading }}</h2>
            <ul class="flex flex-wrap gap-x-4 gap-y-2">
                @foreach ($links as $link)
                    <li>
                        @php($href = str_contains($link['path'], '?') ? url()->query($link['path'], $languageQuery) : $linkTo($link['path']))
                        @if ($group === 'companies')
                            <x-content-link purpose="record" :href="$href">{{ $link['title'] }}</x-content-link>
                        @else
                            <x-action :icon="$group === 'locations' ? 'map-pin' : 'category'" data-variant="secondary" :href="$href">{{ $link['title'] }}</x-action>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endforeach
@if ($insights->salaries !== [])
    <section class="space-y-2">
        <h2 class="text-section-heading">{{ __('seo.landings.salary_summary') }}</h2>
        <ul class="space-y-2">
            @foreach ($insights->salaries as $salary)
                <li>
                    <strong>{{ $salary['label'] }}</strong>
                    <span> · {{ trans_choice('seo.landings.salary_sample', $salary['count']) }}</span>
                </li>
            @endforeach
        </ul>
    </section>
@endif
