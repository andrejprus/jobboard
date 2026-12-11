@php
    $languageQuery = request()->query->has('lang') ? ['lang' => app()->getLocale()] : [];
    $linkTo = static fn (string $path): string => $languageQuery === [] ? $path : $path.(str_contains($path, '?') ? '&' : '?').http_build_query($languageQuery);
    $pagination = $content['pagination'] ?? null;
    $paginationQuery = [...$languageQuery, ...($content['pagination_query'] ?? [])];
    $currentPage = $pagination?->currentPage() ?? $content['page'] ?? 1;
    $lastPage = $pagination?->lastPage() ?? $content['lastPage'] ?? 1;
@endphp
<main id="public-page-content" class="ui-container space-y-6 py-8" data-size="page" data-padded="true">
    @if (!empty($content['breadcrumbs']))
        <nav aria-label="{{ __('seo.pages.breadcrumbs') }}">
            <ol class="flex flex-wrap gap-3">
                @foreach ($content['breadcrumbs'] as $crumb)
                    <li>
                        @if ($loop->last)
                            <span aria-current="page">{{ $crumb['title'] }}</span>
                        @else
                            <a class="text-primary underline" href="{{ $crumb['url'] }}">{{ $crumb['title'] }}</a>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>
    @endif
    <header class="ui-section-flow wrap-anywhere">
        <h1 class="text-page-title" @if(isset($content['language'])) lang="{{ $content['language'] }}" @endif>{{ $content['title'] }}</h1>
        @if (!empty($content['company']))
            <a class="justify-self-start text-primary underline" href="{{ $linkTo($content['company']['url']) }}">{{ $content['company']['name'] }}</a>
        @elseif (!empty($content['intro']))
            <p>{{ $content['intro'] }}</p>
        @endif
    </header>
    @if (!empty($content['closed']))
        <p>{{ __('seo.pages.job_closed') }}</p>
    @endif
    @if (!empty($content['salary']))
        <p><strong>{{ __('seo.jobs.salary') }}</strong> {{ $content['salary'] }}</p>
    @endif
    @if (!empty($content['locations']))
        <div class="ui-section-flow">
            @if (!empty($content['remote']))
                <h2 class="text-section-heading">{{ __('seo.jobs.remote_countries') }}</h2>
            @endif
            <ul class="space-y-2">
                @foreach ($content['locations'] as $location)
                    <li>{{ $location }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if (!empty($content['bodyHtml']))
        <div class="rich-text min-w-0" @if(isset($content['language'])) lang="{{ $content['language'] }}" @endif>{!! $content['bodyHtml'] !!}</div>
    @elseif (!empty($content['body']))
        <div class="min-w-0 whitespace-pre-line wrap-anywhere" @if(isset($content['language'])) lang="{{ $content['language'] }}" @endif>{{ $content['body'] }}</div>
    @endif
    @isset($content['employer'])
        @foreach ($content['employer']['details'] as $detail)
            <section class="ui-section-flow">
                <h2 class="text-section-heading">{{ $detail['label'] }}</h2>
                <p class="whitespace-pre-line wrap-anywhere">{{ $detail['value'] }}</p>
            </section>
        @endforeach
        @if (!empty($content['employer']['offices']))
            <section class="ui-section-flow">
                <h2 class="text-section-heading">{{ $content['employer']['offices_title'] }}</h2>
                <ul @class(['grid gap-3', 'sm:grid-cols-2' => count($content['employer']['offices']) > 1])>
                    @foreach ($content['employer']['offices'] as $office)
                        <li class="ui-section-flow wrap-anywhere">
                            <strong>{{ $office['name'] }}</strong>
                            @if ($office['address'])<address class="not-italic">{{ $office['address'] }}</address>@endif
                            @if ($office['description'])<p>{{ $office['description'] }}</p>@endif
                            @if ($office['opening_hours'])<p>{{ $office['opening_hours'] }}</p>@endif
                            @if ($office['map'])<a class="text-primary underline" href="{{ $office['map'] }}">{{ $content['employer']['map_label'] }}</a>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        @foreach ($content['employer']['catalog'] ?? [] as $group)
            <section class="ui-section-flow">
                <h2 class="text-section-heading">{{ $group['heading'] }}</h2>
                <ul class="flex flex-wrap gap-3">
                    @foreach ($group['items'] as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        @if (!empty($content['employer']['documents']))
            <section class="ui-section-flow">
                <h2 class="text-section-heading">{{ $content['employer']['documents_title'] }}</h2>
                <ul class="space-y-2">
                    @foreach ($content['employer']['documents'] as $document)
                        <li><a class="text-primary underline wrap-anywhere" href="{{ $document['url'] }}">{{ $document['title'] }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($content['employer']['address'] || $content['employer']['links'])
            <section class="ui-section-flow">
                <h2 class="text-section-heading">{{ $content['employer']['title'] }}</h2>
                @if ($content['employer']['address'])
                    <address class="not-italic">{{ $content['employer']['address'] }}</address>
                @endif
                <ul class="flex flex-wrap gap-4">
                    @foreach ($content['employer']['links'] as $href => $label)
                        <li><a class="text-primary underline wrap-anywhere" href="{{ $href }}">{{ $label }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endisset
    @foreach (($content['sections'] ?? []) as $section)
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ $section['label'] }}</h2>
            <ul class="list-disc space-y-1 ps-5">
                @foreach ($section['items'] as $item)
                    <li class="whitespace-pre-line wrap-anywhere">{{ $item }}</li>
                @endforeach
            </ul>
        </section>
    @endforeach
    @if (!empty($content['postedAt']) || !empty($content['validThrough']))
        <dl class="flex flex-wrap gap-x-6 gap-y-2">
            @foreach (['postedAt' => 'seo.jobs.posted', 'validThrough' => 'seo.jobs.deadline'] as $field => $label)
                @if (filled($content[$field] ?? null))
                    <div>
                        <dt>
                            <x-tabler-icon name="calendar" size="16" class="me-1 inline-block align-middle" />
                            {{ __($label) }}
                        </dt>
                        <dd><time datetime="{{ $content[$field] }}">{{ \Carbon\CarbonImmutable::parse($content[$field])->locale(app()->getLocale())->isoFormat('LL') }}</time></dd></div>
                @endif
            @endforeach
        </dl>
    @endif
    @if (!empty($content['apply']))
        <x-action icon="send" :href="$content['apply']['url']" :rel="$content['apply']['external'] ? 'noopener noreferrer' : null">
            {{ __($content['apply']['external'] ? 'seo.jobs.apply_external' : 'seo.jobs.apply') }}
        </x-action>
    @endif
    @if (!empty($content['searchPath']))
        <x-action icon="search" :href="url()->query($content['searchPath'], $languageQuery)">{{ __('seo.pages.jobs_title') }}</x-action>
    @endif
    @isset($content['landingInsights'])
        @include('seo.landing-insights', ['insights' => $content['landingInsights']])
    @endisset
    @if (!empty($content['relatedJobs']))
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ __('seo.jobs.related') }}</h2>
            <ul class="space-y-2">
                @foreach ($content['relatedJobs'] as $listing)
                    <li>
                        <a class="text-primary underline" href="{{ $linkTo($listing['url']) }}">{{ $listing['title'] }}</a>
                        @if (!empty($listing['company']))<span> · {{ $listing['company'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (!empty($content['links']))
        <ul class="space-y-2">
            @foreach ($content['links'] as $link)
                <li><a class="text-primary underline" href="{{ $linkTo($link['path']) }}">{{ $link['title'] }}</a></li>
            @endforeach
        </ul>
    @endif
    @if (!empty($content['jobs']) && count($content['jobs']) > 0)
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ __('seo.pages.jobs_title') }}</h2>
            <ul class="space-y-2">
                @foreach ($content['jobs'] as $listing)
                    <li>
                        <a class="font-semibold text-primary underline" href="{{ $linkTo(route('web.jobs.show', ['slug' => $listing->slug], absolute: false)) }}">{{ $listing->title }}</a>
                        @if ($listing->company?->name)
                            <p>{{ $listing->company->name }}{{ $listing->city ? ' · '.$listing->city : '' }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (!empty($content['companies']) && count($content['companies']) > 0)
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ __('seo.pages.companies_title') }}</h2>
            <ul class="space-y-2">
                @foreach ($content['companies'] as $company)
                    <li><a class="text-primary underline" href="{{ $linkTo(route('web.public.company', ['slug' => $company->slug], absolute: false)) }}">{{ $company->name }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (!empty($content['categories']) && count($content['categories']) > 0)
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ __('seo.discovery.categories') }}</h2>
            <ul class="space-y-2">
                @foreach ($content['categories'] as $node)
                    <li><a class="text-primary underline" href="{{ $linkTo(route('web.discovery.taxonomy', ['kind' => 'categories', 'entry' => $node['id']], absolute: false)) }}">{{ $node['name'] }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (!empty($content['nodes']))
        <ul class="space-y-2">
            @foreach ($content['nodes'] as $node)
                <li>
                    <a class="text-primary underline" href="{{ $linkTo($node['url']) }}">{{ $node['name'] }}</a>
                    @if (filled($node['description']))
                        <p>{{ \App\Support\PublicPage::plain($node['description']) }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($lastPage > 1)
        <div class="flex flex-wrap gap-4">
            @if ($currentPage > 1)
                <a class="text-primary underline" rel="prev" href="{{ $currentPage === 2
                    ? $content['path'].($paginationQuery === [] ? '' : '?'.http_build_query($paginationQuery))
                    : url()->query($content['path'], [...$paginationQuery, 'page' => $currentPage - 1]) }}">{{ __('seo.pages.previous') }}</a>
            @endif
            @if ($currentPage < $lastPage)
                <a class="text-primary underline" rel="next" href="{{ url()->query($content['path'], [...$paginationQuery, 'page' => $currentPage + 1]) }}">{{ __('seo.pages.next') }}</a>
            @endif
        </div>
    @endif
    <nav class="flex flex-wrap gap-4">
        @foreach (['web.public.jobs' => 'seo.pages.jobs_title', 'web.public.companies' => 'seo.pages.companies_title', 'web.discovery.taxonomy' => 'seo.discovery.categories', 'web.discovery.geography' => 'seo.discovery.locations'] as $routeName => $label)
            @php($path = route($routeName, absolute: false))
            @if (request()->path() !== trim($path, '/'))
                <a class="text-primary underline" href="{{ $linkTo($path) }}">{{ __($label) }}</a>
            @endif
        @endforeach
    </nav>
</main>
