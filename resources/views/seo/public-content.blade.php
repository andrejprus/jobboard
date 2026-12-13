@php
    $languageQuery = request()->query->has('lang') ? ['lang' => app()->getLocale()] : [];
    $linkTo = static fn (string $path): string => $languageQuery === [] ? $path : $path.(str_contains($path, '?') ? '&' : '?').http_build_query($languageQuery);
    $pagination = $content['pagination'] ?? null;
    $paginationQuery = [...$languageQuery, ...($content['pagination_query'] ?? [])];
    $pageUrl = static function (int $number) use ($content, $paginationQuery): string {
        $params = $number === 1 ? $paginationQuery : [...$paginationQuery, 'page' => $number];
        $query = preg_replace('/%5B[0-9]+%5D=/', '%5B%5D=', http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        return $content['path'].($query === '' ? '' : '?'.$query);
    };
    $currentPage = $pagination?->currentPage() ?? $content['page'] ?? 1;
    $lastPage = $pagination?->lastPage() ?? $content['lastPage'] ?? 1;
@endphp
<main id="public-page-content" class="ui-container space-y-6 py-8" data-size="page" data-padded="true">
    <x-breadcrumbs :items="$content['breadcrumbs'] ?? []" />
    <header class="ui-section-flow wrap-anywhere">
        <h1 class="text-page-title" @if(isset($content['language'])) lang="{{ $content['language'] }}" @endif>{{ $content['title'] }}</h1>
        @if (!empty($content['company']))
            <x-content-link purpose="record" class="justify-self-start" :href="$linkTo($content['company']['url'])">{{ $content['company']['name'] }}</x-content-link>
        @elseif (!empty($content['intro']))
            <p>{{ $content['intro'] }}</p>
        @endif
        @isset($content['android'])
            @if (!empty($androidRelease))
                <x-action icon="download" class="justify-self-start" :href="$androidRelease['url']" :download="$androidRelease['filename']">{{ $content['android']['download'] }}</x-action>
                <p class="text-sm text-secondary">{{ strtr($content['android']['format'], ['{version}' => $androidRelease['version'], '{size}' => number_format($androidRelease['bytes'] / 1048576, 2)]) }}</p>
                <p class="text-xs text-secondary wrap-anywhere" dir="ltr">{{ $content['android']['digest'] }} · {{ $androidRelease['sha256'] }}</p>
            @else
                <p>{{ $content['android']['pending'] }}</p>
            @endif
        @endisset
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
                            @if ($office['map'])
                                <x-action icon="map-pin" data-variant="secondary" class="justify-self-start" :href="$office['map']">{{ $content['employer']['map_label'] }}</x-action>
                            @endif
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
                        <li><x-action icon="download" data-variant="secondary" :href="$document['url']">{{ $document['title'] }}</x-action></li>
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
                <ul class="flex flex-wrap gap-2">
                    @foreach ($content['employer']['links'] as $href => $label)
                        <li>
                            @if (str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:'))
                                <x-content-link purpose="text" class="wrap-anywhere" :href="$href">{{ $label }}</x-content-link>
                            @else
                                <x-action icon="external-link" data-variant="secondary" :href="$href">{{ $label }}</x-action>
                            @endif
                        </li>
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
    @isset($content['about'])
        <div class="flex flex-wrap gap-3">
            @guest
                <x-action icon="briefcase" :href="route('web.workspace', ['cabinet' => 'register', 'path' => 'candidate', ...$languageQuery], false)">{{ $content['about']['home.candidateAction'] }}</x-action>
                <x-action icon="building" :href="route('web.workspace', ['cabinet' => 'register', 'path' => 'employer', ...$languageQuery], false)">{{ $content['about']['home.employerAction'] }}</x-action>
            @endguest
            <x-action icon="lock" data-variant="secondary" :href="route('web.public.policy', ['policy' => 'privacy', ...$languageQuery], false)">{{ $content['about']['navigation.public.privacy'] }}</x-action>
            <x-action icon="mail" data-variant="secondary" :href="route('web.public.contact', $languageQuery, false)">{{ $content['about']['navigation.public.contact'] }}</x-action>
        </div>
    @endisset
    @if (!empty($content['postedAt']) || !empty($content['validThrough']))
        <dl class="flex flex-wrap gap-x-6 gap-y-2">
            @foreach (['postedAt' => 'seo.jobs.posted', 'validThrough' => 'seo.jobs.deadline'] as $field => $label)
                @if (filled($content[$field] ?? null))
                    <div>
                        <dt>
                            <x-lucide-icon name="calendar" size="16" class="me-1 inline-block align-middle" />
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
                        <x-content-link purpose="record" :href="$linkTo($listing['url'])">{{ $listing['title'] }}</x-content-link>
                        @if (!empty($listing['company']))<span> · {{ $listing['company'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (!empty($content['links']))
        <ul class="space-y-2">
            @foreach ($content['links'] as $link)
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
    @if (!empty($content['letters']))
        <h2 class="text-section-heading">{{ $portalLabels['geography.cities'] }}</h2>
        <nav id="location-letters" class="location-letters" aria-label="{{ $portalLabels['geography.alphabet'] }}">
            @foreach ($content['letters'] as $letter => $items)
                <x-content-link purpose="reference" href="#location-{{ $letter }}">{{ $letter }}</x-content-link>
            @endforeach
        </nav>
        @foreach ($content['letters'] as $letter => $items)
            <section class="location-group">
                <h3 id="location-{{ $letter }}" tabindex="-1" class="location-letter">{{ $letter }} <span>{{ count($items) }}</span></h3>
                <ul class="location-index grid sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($items as $node)
                        <li>
                            <x-content-link purpose="record" :href="$linkTo($node['url'])" class="discovery-branch">
                                @if ($content['directoryFlag'])
                                    <img src="{{ $content['directoryFlag'] }}" alt="" width="20" height="15" class="ui-country-flag">
                                @endif
                                <span>{{ $node['name'] }}</span>
                                @if ($node['jobs_count'])<span class="location-jobs">{{ str_replace('{count}', (string) $node['jobs_count'], $portalLabels['jobs.search.total']) }}</span>@endif
                            </x-content-link>
                            @if (filled($node['description']))<p>{{ \App\Support\PublicPage::plain($node['description']) }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
    @if (!empty($content['jobs']) && count($content['jobs']) > 0)
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ __('seo.pages.jobs_title') }}</h2>
            <ul class="space-y-2">
                @foreach ($content['jobs'] as $listing)
                    <li>
                        <x-content-link purpose="record" class="font-semibold" :href="$linkTo(route('web.jobs.show', ['slug' => $listing->slug], absolute: false))">{{ $listing->title }}</x-content-link>
                        @if ($listing->company?->name)
                            <p>{{ $listing->company->name }}{{ $listing->city ? ' · '.$listing->city : '' }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (!empty($content['partnerLinks']))
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ $portalLabels['jobs.partners.heading'] }}</h2>
            <div class="flex flex-wrap gap-2">
                @foreach (['LV', 'SE'] as $country)
                    <x-action icon="map-pin" data-variant="secondary" :href="$linkTo(route('web.public.jobs', ['country_code' => $country], false))">{{ $portalLabels['jobs.partners.'.strtolower($country)] }}</x-action>
                @endforeach
            </div>
            @foreach ($content['partners'] as $item)
                <article class="uzt-vacancy">
                    <h3 lang="{{ $item['country'] === 'LV' ? 'lv' : 'sv' }}">{{ $item['title'] }}</h3>
                    <p>{{ implode(' · ', array_filter([$item['employer'], $item['location'], $item['category']])) }}</p>
                    @if ($item['pay_min'] !== null || $item['pay_max'] !== null)
                        <p>{{ implode(' – ', array_unique(array_filter([$item['pay_min'], $item['pay_max']], 'is_numeric'))) }} EUR</p>
                    @endif
                    <p>{{ $portalLabels['jobs.uzt.until'] }} <time datetime="{{ $item['expires_on'] }}">{{ $item['expires_on'] }}</time></p>
                    <x-action icon="external-link" :href="$item['url']">{{ $portalLabels['jobs.partners.open'] }}</x-action>
                    <x-content-link purpose="reference" :href="$item['source_url']">{{ $item['country'] === 'LV' ? 'NVA' : 'Arbetsförmedlingen · JobStream' }}</x-content-link>
                    <x-content-link purpose="reference" href="https://creativecommons.org/publicdomain/zero/1.0/">CC0</x-content-link>
                </article>
            @endforeach
        </section>
    @endif
    @if (!empty($content['uzt']))
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ $portalLabels['jobs.uzt.heading'] }}</h2>
            @foreach ($content['uzt'] as $entry)
                <article class="ui-section-flow wrap-anywhere">
                    <h3 lang="lt">{{ $entry['title'] }}</h3>
                    <p lang="lt">{{ $entry['employer'] }} · {{ $entry['municipality'] }}</p>
                    <p>{{ $portalLabels['jobs.uzt.'.($entry['pay_basis'] ?? 'unknown')] }} {{ $entry['pay'] }} {{ $entry['currency'] }}</p>
                    <p lang="lt">{{ $entry['summary'] }}</p>
                    <p>{{ $portalLabels['jobs.uzt.until'] }} <time datetime="{{ $entry['expires_on'] }}">{{ $entry['expires_on'] }}</time></p>
                    <x-action icon="external-link" :href="$entry['url']">{{ $portalLabels['jobs.uzt.apply'] }}</x-action>
                    <p class="text-sm">
                        <x-content-link purpose="reference" :href="$entry['source_url']">{{ $portalLabels['jobs.uzt.source'] }}</x-content-link>
                        <x-content-link purpose="reference" :href="$entry['license_url']">{{ $portalLabels['jobs.uzt.license'] }}</x-content-link>
                        {{ $portalLabels['jobs.uzt.edited'] }}
                    </p>
                </article>
            @endforeach
        </section>
    @endif
    @if (!empty($content['companies']) && count($content['companies']) > 0)
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ __('seo.pages.companies_title') }}</h2>
            <ul class="space-y-2">
                @foreach ($content['companies'] as $company)
                    <li><x-content-link purpose="record" :href="$linkTo(route('web.public.company', ['slug' => $company->slug], absolute: false))">{{ $company->name }}</x-content-link></li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (!empty($content['categories']) && count($content['categories']) > 0)
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ __('seo.discovery.categories') }}</h2>
            <ul class="space-y-2">
                @foreach ($content['categories'] as $node)
                    <li><x-action icon="category" data-variant="secondary" :href="$linkTo(route('web.discovery.taxonomy', ['kind' => 'categories', 'entry' => $node['id']], absolute: false))">{{ $node['name'] }}</x-action></li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (!empty($content['popularProfessions']))
        <section class="ui-section-flow">
            <h2 class="text-section-heading">{{ __('seo.discovery.popular_professions') }}</h2>
            <ul class="space-y-2">
                @foreach ($content['popularProfessions'] as $profession)
                    <li><x-action icon="briefcase" data-variant="secondary" :href="$linkTo($profession['path'])">{{ $profession['title'] }}</x-action></li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (empty($content['letters']) && !empty($content['nodes']))
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($content['nodes'] as $node)
                <li>
                    <x-action class="w-full justify-start whitespace-normal text-start wrap-anywhere" :icon="\App\Enums\Jobs\JobDiscoveryKind::from($node['kind'])->belongsToGeography() ? 'map-pin' : 'category'"
                        data-variant="secondary" :href="$linkTo($node['url'])">{{ $node['name'] }}</x-action>
                    @if (filled($node['description']))
                        <p>{{ \App\Support\PublicPage::plain($node['description']) }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($lastPage > 1)
        <div class="ui-pagination">
            @if ($currentPage > 1)
                <x-action icon="chevron-left" data-variant="secondary" rel="prev" :href="$pageUrl($currentPage - 1)">{{ __('seo.pages.previous') }}</x-action>
            @endif
            @if ($currentPage < $lastPage)
                <x-action icon="chevron-right" data-variant="secondary" rel="next" :href="$pageUrl($currentPage + 1)">{{ __('seo.pages.next') }}</x-action>
            @endif
        </div>
    @endif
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
</main>
