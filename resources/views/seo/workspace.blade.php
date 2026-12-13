<main id="workspace-page-content" class="ui-container" data-size="page" data-padded="true">
    <h1>{{ $workspacePage['title'] }}</h1>
    @if ($workspacePage['description'])
        <p>{{ $workspacePage['description'] }}</p>
    @endif
    @if ($workspacePage['counts'])
        <dl>
            @foreach ($workspacePage['counts'] as $name => $count)
                <dt>{{ $name }}</dt>
                <dd>{{ $count }}</dd>
            @endforeach
        </dl>
    @endif
    <nav aria-label="{{ $workspacePage['menu'] }}">
        @foreach ($workspacePage['links'] as $link)
            <x-action icon="chevron-right" :href="$link['url']" :aria-current="$link['current'] ? 'page' : null" data-variant="secondary">{{ $link['title'] }}</x-action>
        @endforeach
    </nav>
</main>
