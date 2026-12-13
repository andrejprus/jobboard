@props(['companies', 'categories', 'professions', 'nodes', 'linkTo'])

@if (count($companies) > 0)
    <x-section :title="__('seo.pages.companies_title')">
        <ul class="space-y-2">
            @foreach ($companies as $company)
                <li><x-content-link purpose="record" :href="$linkTo(route('web.public.company', ['slug' => $company->slug], absolute: false))">{{ $company->name }}</x-content-link></li>
            @endforeach
        </ul>
    </x-section>
@endif
@if (count($categories) > 0)
    <x-section :title="__('seo.discovery.categories')">
        <ul class="space-y-2">
            @foreach ($categories as $node)
                <li><x-action icon="category" data-variant="secondary" :href="$linkTo(route('web.discovery.taxonomy', ['kind' => 'categories', 'entry' => $node['id']], absolute: false))">{{ $node['name'] }}</x-action></li>
            @endforeach
        </ul>
    </x-section>
@endif
@if (!empty($professions))
    <x-section :title="__('seo.discovery.popular_professions')">
        <ul class="space-y-2">
            @foreach ($professions as $profession)
                <li><x-action icon="briefcase" data-variant="secondary" :href="$linkTo($profession['path'])">{{ $profession['title'] }}</x-action></li>
            @endforeach
        </ul>
    </x-section>
@endif
@if (!empty($nodes))
    <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($nodes as $node)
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
