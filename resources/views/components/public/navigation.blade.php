@props(['linkTo'])

<nav class="flex flex-wrap gap-2">
    @foreach ([
        'web.public.jobs' => ['briefcase', 'seo.pages.jobs_title'],
        'web.public.companies' => ['building', 'seo.pages.companies_title'],
        'web.discovery.taxonomy' => ['category', 'seo.discovery.categories'],
        'web.discovery.geography' => ['map-pin', 'seo.discovery.locations'],
    ] as $routeName => [$icon, $label])
        @php($path = route($routeName, absolute: false))
        @if (request()->path() !== trim($path, '/'))
            <x-action :icon="$icon" data-variant="secondary" :href="$linkTo($path)">{{ __($label) }}</x-action>
        @endif
    @endforeach
</nav>
