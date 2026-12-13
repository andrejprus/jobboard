@props(['page'])

<main id="workspace-page-content" class="ui-container" data-size="page" data-padded="true">
    <h1>{{ $page['title'] }}</h1>
    @if ($page['description'])
        <p>{{ $page['description'] }}</p>
    @endif
    @if ($page['counts'])
        <dl>
            @foreach ($page['counts'] as $name => $count)
                <dt>{{ $name }}</dt>
                <dd>{{ $count }}</dd>
            @endforeach
        </dl>
    @endif
    <nav aria-label="{{ $page['menu'] }}">
        @foreach ($page['links'] as $link)
            <x-action icon="chevron-right" :href="$link['url']" :aria-current="$link['current'] ? 'page' : null" data-variant="secondary">{{ $link['title'] }}</x-action>
        @endforeach
    </nav>
</main>
