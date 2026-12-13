@props(['content', 'linkTo', 'androidRelease' => null])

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
