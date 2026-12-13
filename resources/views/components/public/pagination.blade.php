@props(['path', 'currentPage', 'lastPage', 'query'])

@php
    $pageUrl = static function (int $number) use ($path, $query): string {
        $params = $number === 1 ? $query : [...$query, 'page' => $number];
        $suffix = preg_replace('/%5B[0-9]+%5D=/', '%5B%5D=', http_build_query($params, '', '&', PHP_QUERY_RFC3986));

        return $path.($suffix === '' ? '' : '?'.$suffix);
    };
@endphp
<div class="ui-pagination">
    @if ($currentPage > 1)
        <x-action icon="chevron-left" data-variant="secondary" rel="prev" :href="$pageUrl($currentPage - 1)">{{ __('seo.pages.previous') }}</x-action>
    @endif
    @if ($currentPage < $lastPage)
        <x-action icon="chevron-right" data-variant="secondary" rel="next" :href="$pageUrl($currentPage + 1)">{{ __('seo.pages.next') }}</x-action>
    @endif
</div>
