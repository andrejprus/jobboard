@props(['labels', 'lang', 'locale', 'languages', 'filters'])

<header class="ui-container flex flex-wrap items-center gap-3 py-4" data-size="page" data-padded="true">
  <x-action icon="home" :href="route('web.public.home', $lang, false)">{{ config('app.name') }}</x-action>
  <x-action icon="briefcase" data-variant="secondary" :href="route('web.public.jobs', $lang, false)">{{ $labels['navigation.public.jobs'] }}</x-action>
  @guest
    <x-action icon="login" data-variant="secondary" :href="route('web.workspace', ['cabinet' => 'login', ...$lang], false)">{{ $labels['navigation.login'] }}</x-action>
  @endguest
  @if (count($languages) > 1 && request()->routeIs('web.discovery.*', 'web.public.*', 'web.jobs.*', 'web.info'))
    @php($currentUrl = route(request()->route()->getName(), request()->route()->parameters(), false))
    @php($query = [...$filters, ...request()->only('page')])
    <noscript>
      <details>
        <summary class="ui-button" data-variant="secondary">
          <x-lucide-icon name="languages" />{{ $labels['navigation.language.label'] }} · {{ strtoupper($locale) }}
        </summary>
        <div class="mt-2 flex flex-wrap gap-2">
          @foreach ($languages as $option)
            <x-action icon="languages" :lang="$option['code']" data-variant="secondary"
                :href="url()->query($currentUrl, [...$query, 'lang' => $option['code']])">{{ $option['native_name'] ?? $option['name'] }}</x-action>
          @endforeach
        </div>
      </details>
    </noscript>
  @endif
</header>
