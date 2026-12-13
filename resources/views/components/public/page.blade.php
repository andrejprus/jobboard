@props(['content', 'lang', 'labels', 'androidRelease' => null])

@php
    $linkTo = static fn (string $path): string => $lang === [] ? $path : $path.(str_contains($path, '?') ? '&' : '?').http_build_query($lang);
    $pagination = $content['pagination'] ?? null;
    $lastPage = $pagination?->lastPage() ?? $content['lastPage'] ?? 1;
@endphp
<main id="public-page-content" class="ui-container space-y-6 py-8" data-size="page" data-padded="true">
    <x-public.header :content="$content" :link-to="$linkTo" :android-release="$androidRelease" />
    <x-public.body :content="$content" />
    @isset($content['about'])
        <div class="flex flex-wrap gap-3">
            @guest
                <x-portal.registration-actions
                    :lang="$lang"
                    :candidate="$content['about']['home.candidateAction']"
                    :employer="$content['about']['home.employerAction']"
                />
            @endguest
            <x-action icon="lock" data-variant="secondary" :href="route('web.public.policy', ['policy' => 'privacy', ...$lang], false)">{{ $content['about']['navigation.public.privacy'] }}</x-action>
            <x-action icon="mail" data-variant="secondary" :href="route('web.public.contact', $lang, false)">{{ $content['about']['navigation.public.contact'] }}</x-action>
        </div>
    @endisset
    @if (!empty($content['postedAt']) || !empty($content['validThrough']))
        <x-public.job-dates :posted-at="$content['postedAt'] ?? null" :valid-through="$content['validThrough'] ?? null" />
    @endif
    @if (!empty($content['apply']))
        <x-action icon="send" :href="$content['apply']['url']" :rel="$content['apply']['external'] ? 'noopener noreferrer' : null">
            {{ __($content['apply']['external'] ? 'seo.jobs.apply_external' : 'seo.jobs.apply') }}
        </x-action>
    @endif
    @if (!empty($content['searchPath']))
        <x-action icon="search" :href="url()->query($content['searchPath'], $lang)">{{ __('seo.pages.jobs_title') }}</x-action>
    @endif
    @isset($content['landingInsights'])
        <x-public.landing-insights :insights="$content['landingInsights']" :link-to="$linkTo" :lang="$lang" />
    @endisset
    @if (!empty($content['relatedJobs']) || !empty($content['links']))
        <x-public.related-links :jobs="$content['relatedJobs'] ?? []" :links="$content['links'] ?? []" :link-to="$linkTo" />
    @endif
    @if (!empty($content['letters']))
        <x-public.location-index :letters="$content['letters']" :flag="$content['directoryFlag']" :labels="$labels" :link-to="$linkTo" />
    @endif
    @if (count($content['jobs'] ?? []) > 0)
        <x-public.jobs :jobs="$content['jobs']" :link-to="$linkTo" />
    @endif
    @if (!empty($content['partnerLinks']))
        <x-public.partner-jobs :partners="$content['partners']" :labels="$labels" :link-to="$linkTo" />
    @endif
    @if (!empty($content['uzt']))
        <x-public.uzt-jobs :entries="$content['uzt']" :labels="$labels" />
    @endif
    <x-public.directory
        :companies="$content['companies'] ?? []"
        :categories="$content['categories'] ?? []"
        :professions="$content['popularProfessions'] ?? []"
        :nodes="empty($content['letters']) ? ($content['nodes'] ?? []) : []"
        :link-to="$linkTo"
    />
    @if ($lastPage > 1)
        <x-public.pagination
            :path="$content['path']"
            :current-page="$pagination?->currentPage() ?? $content['page'] ?? 1"
            :last-page="$lastPage"
            :query="[...$lang, ...($content['pagination_query'] ?? [])]"
        />
    @endif
    <x-public.navigation :link-to="$linkTo" />
</main>
